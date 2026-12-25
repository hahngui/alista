<?php
declare(strict_types=1);

namespace App\Controllers;

use App\Controllers\Concerns\ActsForProfile;
use App\Core\HttpException;
use App\Core\Request;
use App\Core\Response;
use App\Services\ReservationService;

/** Reservas individuais e a área "Vou presentear" (PRD 4.1, 8). */
final class ReservationController extends Controller
{
    use ActsForProfile;

    public function reserve(Request $request): Response
    {
        $account = $this->account($request);
        $wishId = (int) $request->param('id');
        $qty = (int) ($request->input('quantidade') ?? 1);
        try {
            $r = $this->c->get(ReservationService::class)->reserve($account, $wishId, $qty, $this->idemKey($request));
        } catch (HttpException $e) {
            if ($request->wantsJson()) {
                return $this->json(['ok' => false, 'message' => $e->getMessage()], $e->status);
            }
            if ($e->status === 404) {
                throw $e;
            }
            return $this->back('/desejos/' . $wishId . '#reservar', $e->getMessage(), 'error');
        }
        $n = count($r['reservations']);
        if ($request->wantsJson()) {
            return $this->json(['ok' => true, 'units' => $n, 'replayed' => $r['replayed']]);
        }
        // A confirmação só aparece depois do commit (PRD 8.3).
        return $this->back('/desejos/' . $wishId . '#reservar', $n > 1 ? 'Reservado: ' . $n . ' unidades são suas.' : 'Reservado. Esse presente é seu.');
    }

    public function transition(Request $request): Response
    {
        $account = $this->account($request);
        $to = match ($request->param('acao')) {
            'comprei' => 'purchased',
            'entreguei' => 'delivered',
            'reservado' => 'reserved',
            default => 'released',
        };
        $svc = $this->c->get(ReservationService::class);
        $back = self::safeReturn($request->input('volta'), '');
        try {
            $r = $svc->transitionGroup($account, (int) $request->param('id'), $to, max(1, min(99, (int) $request->input('quantos', 1))), !empty($request->input('confirmar_comprado')));
        } catch (HttpException $e) {
            if ($e->status === 404) {
                throw $e;
            }
            return $this->back($back !== '' ? $back : '/vou-presentear', $e->getMessage(), 'error');
        }
        $undo = $to === 'purchased' && !empty($request->input('desfazer'));
        $units = $r['count'] > 1 ? ' (' . $r['count'] . ' unidades)' : '';
        $msg = match ($to) {
            'purchased' => $undo ? 'Pronto, voltou para comprado' . $units . '.' : 'Anotado: você comprou' . $units . '. Só você vê isso.',
            'delivered' => 'Anotado: você entregou' . $units . '. A lista de quem recebeu não muda sozinha.',
            'reserved' => 'Voltou para reservado' . $units . '.',
            default => 'Pronto, você desistiu' . $units . '. O presente voltou a ficar disponível para a família.',
        };
        if ($back === '') {
            $back = $this->c->get(\App\Policies\WishPolicy::class)->canViewAsGiver($account, $r['wish_id']) ? '/desejos/' . $r['wish_id'] . '#reservar' : '/vou-presentear';
        } elseif (str_starts_with($back, '/vou-presentear') && $to !== 'released') {
            // U08: o presente continua localizável na aba certa (entregue vai para Entregues, desfeito volta).
            $rid = (int) $request->param('id');
            $rid = min($svc->sameGroup($account, $rid, 99) ?: [$rid]); // unidades iguais aparecem juntas, na primeira delas
            $back = ($to === 'delivered' ? '/vou-presentear?ver=entregues' : '/vou-presentear') . '#reserva-' . $rid;
            $msg .= $to === 'delivered' ? ' Ele está em Entregues.' : ($undo ? ' Ele está em Em andamento.' : '');
        }
        return $this->back($back, $msg);
    }

    public function index(Request $request): Response
    {
        $account = $this->account($request);
        $done = ($request->query['ver'] ?? '') === 'entregues';
        $rows = $this->c->get(ReservationService::class)->mine($account, $done);
        // U08: agrupa pelo perfil (id estável), não pelo nome: duas pessoas homônimas não se misturam.
        $byPerson = [];
        foreach (ReservationService::grouped($rows) as $r) {
            $byPerson[(int) $r['profile_id']] ??= ['name' => (string) $r['recipient_name'], 'rows' => []];
            $byPerson[(int) $r['profile_id']]['rows'][] = $r;
        }
        $names = array_count_values(array_column($byPerson, 'name'));
        $seen = [];
        foreach ($byPerson as &$g) {
            $seen[$g['name']] = ($seen[$g['name']] ?? 0) + 1;
            $g['label'] = $names[$g['name']] > 1 ? $g['name'] . ' (' . $seen[$g['name']] . 'ª pessoa com este nome)' : $g['name'];
        }
        unset($g);
        return $this->page('vou-presentear/index', 'vou-presentear', [
            'title' => 'Vou presentear',
            'byPerson' => $byPerson,
            'done' => $done,
            'people' => $done ? [] : $this->c->get(\App\Policies\ProfilePolicy::class)->giftableProfiles($account),
            // Coletivo encerrado sai de Em andamento e fica guardado em Entregues; com devolução pendente, continua à vista.
            'pools' => array_values(array_filter($this->c->get(\App\Services\CollectiveService::class)->mine($account), static fn (array $p): bool => self::poolOver($p) === $done)),
            'occasionChoices' => $done ? [] : $this->c->get(\App\Services\OccasionService::class)->choices($account),
            // Provocação genérica: a mensagem não diz qual presente nem leva à lista (PRD 3.1).
            'teases' => $done ? [] : array_map(fn (array $g) => $this->c->get(\App\Services\TeaseService::class)->giverOptions($g['name']), $byPerson),
            'otherTabCount' => count($this->c->get(ReservationService::class)->mine($account, !$done)),
        ]);
    }

    private static function poolOver(array $p): bool
    {
        if ($p['my_refund'] === 'pending' || ($p['my_status'] === 'coordinator' && $p['needs_resolution'])) {
            return false;
        }
        return $p['my_status'] === 'withdrawn' || in_array($p['status'], ['delivered', 'cancelled', 'closed_changed'], true);
    }

    /** Link dos avisos privados: leva ao compromisso. */
    public function show(Request $request): Response
    {
        $account = $this->account($request);
        $id = (int) $request->param('id');
        // U08: só o autor encontra o registro; entregue abre na aba Entregues.
        $status = $this->c->get(\App\Core\Database::class)->scalar('SELECT status FROM reservations WHERE id = ? AND author_account_id = ?', [$id, $account]);
        return Response::redirect(($status === 'delivered' ? '/vou-presentear?ver=entregues' : '/vou-presentear') . '#reserva-' . (min($this->c->get(ReservationService::class)->sameGroup($account, $id, 99) ?: [$id])));
    }
}

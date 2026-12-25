<?php
declare(strict_types=1);

namespace App\Controllers;

use App\Core\Database;
use App\Core\HttpException;
use App\Core\Request;
use App\Core\Response;
use App\Core\Session;
use App\Policies\ProfilePolicy;
use App\Services\CollectiveService;

/** Presentes coletivos (PRD 11). O destinatário nunca chega a estas telas: o serviço responde 404. */
final class CollectiveController extends Controller
{
    public function createForm(Request $request): Response
    {
        $account = $this->account($request);
        $db = $this->c->get(Database::class);
        $wishId = self::intOrNull($request->query['desejo'] ?? null);
        $profileId = self::intOrNull($request->query['perfil'] ?? null);
        $wish = null;
        $available = 0;
        if ($wishId !== null) {
            $wish = $db->one("SELECT id, profile_id, title, manual_price_cents, manual_currency FROM wishes WHERE id = ? AND status = 'active'", [$wishId]);
            if ($wish === null || !$this->c->get(\App\Policies\WishPolicy::class)->canReserve($account, $wishId)) {
                throw new HttpException(404, 'Desejo não encontrado.');
            }
            $profileId = (int) $wish['profile_id'];
            $available = (int) $db->scalar(
                "SELECT COUNT(*) FROM wish_units u WHERE u.wish_id = ? AND u.status = 'active' AND NOT EXISTS (SELECT 1 FROM reservations r WHERE r.active_unit_id = u.id)",
                [$wishId],
            );
        }
        if ($wish !== null && $available < 1) {
            return $this->back('/desejos/' . $wishId . '#reservar', 'Esse presente já foi escolhido, então não dá para criar um coletivo com ele.', 'error');
        }
        $policy = $this->c->get(ProfilePolicy::class);
        if ($profileId === null || $policy->isOwnPersonal($account, $profileId) || !$policy->canViewAsGiver($account, $profileId)) {
            throw new HttpException(404, 'Perfil não encontrado.');
        }
        $s = $this->c->get(Session::class);
        $errors = (array) $s->get('_errors', []);
        $old = (array) $s->get('_old', []);
        $s->forget('_errors');
        $s->forget('_old');
        $suggested = '';
        if ($wish && $wish['manual_price_cents'] !== null && $wish['manual_currency'] === 'BRL') {
            $suggested = number_format((int) $wish['manual_price_cents'] / 100, 2, ',', '.');
        } elseif ($wish) {
            $o = $db->one("SELECT price_cents FROM offers WHERE wish_id = ? AND is_primary = 1 AND currency = 'BRL' AND price_kind = 'exact'", [$wishId]);
            $suggested = $o && $o['price_cents'] !== null ? number_format((int) $o['price_cents'] / 100, 2, ',', '.') : '';
        }
        return $this->page('coletivo/novo', 'vou-presentear', [
            'title' => 'Novo presente coletivo', 'wish' => $wish, 'available' => $available, 'errors' => $errors, 'old' => $old,
            'recipient' => $db->one('SELECT id, display_name FROM profiles WHERE id = ?', [$profileId]), 'suggested' => $suggested,
        ]);
    }

    public function create(Request $request): Response
    {
        $account = $this->account($request);
        $wishId = self::intOrNull($request->input('wish_id'));
        $profileId = (int) $request->input('profile_id', 0);
        if ($wishId !== null) {
            $profileId = (int) $this->c->get(Database::class)->scalar('SELECT profile_id FROM wishes WHERE id = ?', [$wishId]);
        }
        try {
            $r = $this->c->get(CollectiveService::class)->create($account, $profileId, $wishId, $request->body);
        } catch (HttpException $e) {
            if ($e->status === 404) {
                throw $e;
            }
            return $this->back($wishId ? '/desejos/' . $wishId : '/vou-presentear', $e->getMessage(), 'error');
        }
        if (!$r['ok']) {
            $s = $this->c->get(Session::class);
            $s->set('_errors', $r['errors']);
            $s->set('_old', array_diff_key($request->body, ['_csrf' => 1]));
            return Response::redirect('/coletivos/novo?' . ($wishId ? 'desejo=' . $wishId : 'perfil=' . $profileId));
        }
        return $this->back('/vou-presentear/coletivos/' . $r['id'], 'Coletivo criado. Agora convide quem vai participar.');
    }

    public function show(Request $request): Response
    {
        $account = $this->account($request);
        $id = (int) $request->param('id');
        $svc = $this->c->get(CollectiveService::class);
        $v = $svc->view($account, $id);
        return $this->page('coletivo/ver', 'vou-presentear', [
            'title' => $v['pool']['title'],
            'eligible' => $v['role'] === 'coordinator' ? $svc->eligible($account, $id) : [],
            'shareUrl' => $v['role'] === 'coordinator' && $v['pool']['open_join'] ? rtrim((string) $this->c->get(\App\Core\Config::class)->get('app.url'), '/') . '/vou-presentear/coletivos/' . $id : null,
            'events' => $v['role'] === 'coordinator' ? $svc->events($account, $id) : [],
        ] + $v);
    }

    public function act(Request $request): Response
    {
        $account = $this->account($request);
        $id = (int) $request->param('id');
        $svc = $this->c->get(CollectiveService::class);
        $back = '/vou-presentear/coletivos/' . $id;
        try {
            $msg = match ($request->param('acao')) {
                'participar' => (function () use ($svc, $account, $id, $request) {
                    $svc->pledge($account, $id, CollectiveService::cents($request->input('valor')), self::intOrNull($request->input('cotas')));
                    return $svc->view($account, $id)['role'] === 'coordinator' ? 'Sua parte foi registrada.' : 'Contribuição registrada. Combine o pagamento com quem organiza.';
                })(),
                'recusar' => (function () use ($svc, $account, $id, &$back) { $svc->decline($account, $id); $back = '/vou-presentear'; return 'Convite recusado. Quem organiza pode chamar você de novo.'; })(),
                'desistir' => (function () use ($svc, $account, $id) { $svc->withdraw($account, $id); return 'Você saiu do coletivo. Se já pagou, combine a devolução com quem organiza.'; })(),
                'contestar' => (function () use ($svc, $account, $id, $request) { $svc->dispute($account, $id, (string) $request->input('nota', '')); return 'Quem organiza foi avisado para conferir o valor.'; })(),
                'convidar' => (function () use ($svc, $account, $id, $request) {
                    $n = $svc->invite($account, $id, array_map('intval', (array) $request->input('contas', [])));
                    return $n === 1 ? '1 convite enviado.' : $n . ' convites enviados.';
                })(),
                'meta' => (function () use ($svc, $account, $id, $request) {
                    $svc->changeGoal($account, $id, (int) CollectiveService::cents($request->input('meta')));
                    return 'Meta atualizada.';
                })(),
                'detalhes' => (function () use ($svc, $account, $id, $request) { $svc->changeDetails($account, $id, $request->body); return 'Detalhes atualizados.'; })(),
                'avancar' => (function () use ($svc, $account, $id, $request) { $svc->advance($account, $id, (string) $request->input('para')); return 'Situação atualizada.'; })(),
                'cancelar' => (function () use ($svc, $account, $id) { $svc->cancel($account, $id); return 'Coletivo cancelado. O presente voltou a ficar disponível.'; })(),
                default => throw new HttpException(404, 'Ação desconhecida.'),
            };
        } catch (HttpException $e) {
            if ($e->status === 404) {
                throw $e;
            }
            return $this->back($back, $e->getMessage(), 'error');
        }
        return $this->back($back, $msg);
    }

    public function memberAct(Request $request): Response
    {
        $account = $this->account($request);
        $id = (int) $request->param('id');
        $member = (int) $request->param('m');
        $svc = $this->c->get(CollectiveService::class);
        try {
            $cents = $request->param('acao') === 'confirmar' ? CollectiveService::cents($request->input('valor')) : 0;
            if ($cents === null) {
                throw new HttpException(422, 'Digite o valor recebido. Para desfazer um registro, use R$ 0,00.');
            }
            match ($request->param('acao')) {
                'confirmar' => $svc->confirm($account, $id, $member, $cents),
                'devolvido' => $svc->resolve($account, $id, $member, 'refunded'),
                'acordo' => $svc->resolve($account, $id, $member, 'agreed'),
                default => throw new HttpException(404, 'Ação desconhecida.'),
            };
        } catch (HttpException $e) {
            if ($e->status === 404) {
                throw $e;
            }
            return $this->back('/vou-presentear/coletivos/' . $id, $e->getMessage(), 'error');
        }
        return $this->back('/vou-presentear/coletivos/' . $id . '#participantes', $request->param('acao') === 'confirmar' && $cents === 0 ? 'Registro de recebimento desfeito.' : 'Registrado.');
    }
}

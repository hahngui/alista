<?php
declare(strict_types=1);

namespace App\Controllers;

use App\Core\Database;
use App\Core\HttpException;
use App\Core\Request;
use App\Core\Response;
use App\Core\Session;
use App\Policies\GroupPolicy;
use App\Services\GroupService;
use App\Services\OccasionService;

/** Ocasiões, calendário e lembretes (PRD 9). */
final class OccasionController extends Controller
{
    public function index(Request $request): Response
    {
        $account = $this->account($request);
        $svc = $this->c->get(OccasionService::class);
        $groups = array_values(array_filter(
            $this->c->get(GroupService::class)->groupsFor($account),
            static fn ($g) => $g['status'] === 'approved' && in_array($g['role'], ['owner', 'admin'], true),
        ));
        return $this->page('ocasioes/index', str_starts_with((string) ($request->query['volta'] ?? ''), '/inicio') ? 'inicio' : 'meu-perfil', [
            'title' => 'Datas e lembretes',
            'items' => $svc->upcoming($account),
            'settings' => $svc->settings($account),
            'adminGroups' => $groups,
        ]);
    }

    public function saveSettings(Request $request): Response
    {
        $account = $this->account($request);
        $this->c->get(OccasionService::class)->saveSettings($account, $request->body);
        $s = $this->c->get(OccasionService::class)->settings($account);
        if (($s['birthdays'] || $s['occasions']) && $s['leads'] === []) {
            return $this->back('/ocasioes#lembretes', 'Salvo, mas nenhum lembrete vai chegar: marque em "Quando avisar" pelo menos uma opção.', 'error');
        }
        return $this->back('/ocasioes#lembretes', $s['birthdays'] || $s['occasions'] ? 'Lembretes atualizados.' : 'Lembretes desligados.');
    }

    public function calendar(Request $request): Response
    {
        $account = $this->account($request);
        return new Response($this->c->get(OccasionService::class)->ics($account), 200, [
            'Content-Type' => 'text/calendar; charset=utf-8',
            'Content-Disposition' => 'attachment; filename="a-lista.ics"',
            'Cache-Control' => 'private, no-store',
        ]);
    }

    public function createForm(Request $request): Response
    {
        $account = $this->account($request);
        $groupId = (int) $request->param('id');
        if (!$this->c->get(GroupPolicy::class)->isAdmin($account, $groupId)) {
            throw new HttpException(404, 'Grupo não encontrado.');
        }
        return $this->form($groupId, null, '/familia/grupos/' . $groupId . '/ocasioes', 'Nova ocasião');
    }

    public function create(Request $request): Response
    {
        $account = $this->account($request);
        $groupId = (int) $request->param('id');
        $r = $this->c->get(OccasionService::class)->create($account, $groupId, $request->body);
        if (!$r['ok']) {
            $this->keep($r['errors'], $request);
            return Response::redirect('/familia/grupos/' . $groupId . '/ocasioes/nova');
        }
        return $this->back('/ocasioes/' . $r['id'], 'Ocasião criada. Quem participa do grupo já vê a data.');
    }

    public function show(Request $request): Response
    {
        $account = $this->account($request);
        $v = $this->c->get(OccasionService::class)->view($account, (int) $request->param('id'));
        return $this->page('ocasioes/ver', 'inicio', ['title' => $v['occasion']['name'], 'myProfileId' => (int) $this->c->get(Database::class)->scalar("SELECT id FROM profiles WHERE kind = 'personal' AND account_id = ?", [$account])] + $v);
    }

    public function editForm(Request $request): Response
    {
        $account = $this->account($request);
        $v = $this->c->get(OccasionService::class)->view($account, (int) $request->param('id'));
        if (!$v['admin']) {
            throw new HttpException(404, 'Ocasião não encontrada.');
        }
        return $this->form((int) $v['occasion']['group_id'], $v, '/ocasioes/' . (int) $v['occasion']['id'] . '/editar', 'Editar ocasião');
    }

    public function act(Request $request): Response
    {
        $account = $this->account($request);
        $id = (int) $request->param('id');
        $svc = $this->c->get(OccasionService::class);
        if ($request->param('acao') === 'cancelar') {
            $svc->cancel($account, $id);
            return $this->back('/ocasioes', 'Ocasião cancelada. Os presentes escolhidos continuam como estavam.');
        }
        $r = $svc->update($account, $id, $request->body);
        if (!$r['ok']) {
            $this->keep($r['errors'], $request);
            return Response::redirect('/ocasioes/' . $id . '/editar');
        }
        return $this->back('/ocasioes/' . $id, 'Ocasião atualizada. Os lembretes seguem a nova data.');
    }

    /** Marca privada: para qual ocasião é este presente. */
    public function tagReservation(Request $request): Response
    {
        $account = $this->account($request);
        $back = self::safeReturn($request->input('volta'), '/vou-presentear');
        try {
            $rid = (int) $request->param('id');
            $many = $this->c->get(\App\Services\ReservationService::class)->sameGroup($account, $rid, max(1, min(99, (int) $request->input('quantos', 1))));
            foreach ($many ?: [$rid] as $id) {
                $this->c->get(OccasionService::class)->tagReservation($account, $id, self::intOrNull($request->input('ocasiao')));
            }
        } catch (HttpException $e) {
            if ($e->status === 404) {
                throw $e;
            }
            return $this->back($back, $e->getMessage(), 'error');
        }
        return $this->back($back, 'Anotado. Só você vê para qual data é.');
    }

    private function form(int $groupId, ?array $v, string $action, string $title): Response
    {
        $s = $this->c->get(Session::class);
        $errors = (array) $s->get('_errors', []);
        $old = (array) $s->get('_old', []);
        $s->forget('_errors');
        $s->forget('_old');
        if ($v !== null && $old === []) {
            $o = $v['occasion'];
            $fmt = static fn ($c) => $c === null ? '' : number_format((int) $c / 100, 2, ',', '.');
            $old = ['name' => $o['name'], 'date' => date('d/m/Y', strtotime($o['event_date'])), 'yearly' => (int) $o['yearly'] === 1,
                'budget_min' => $fmt($o['budget_min_cents']), 'budget_max' => $fmt($o['budget_max_cents']), 'notes' => $o['notes'],
                'participantes' => array_map('strval', array_column($v['participants'], 'id'))];
        }
        $svc = $this->c->get(OccasionService::class);
        return $this->page('ocasioes/form', 'inicio', [
            'title' => $title, 'action' => $action, 'occasionId' => $v ? (int) $v['occasion']['id'] : null,
            'groupName' => (string) $this->c->get(Database::class)->scalar('SELECT name FROM family_groups WHERE id = ?', [$groupId]),
            'profiles' => $svc->groupProfiles($groupId), 'errors' => $errors, 'old' => $old,
        ]);
    }

    private function keep(array $errors, Request $request): void
    {
        $s = $this->c->get(Session::class);
        $s->set('_errors', $errors);
        $s->set('_old', array_diff_key($request->body, ['_csrf' => 1]));
    }
}

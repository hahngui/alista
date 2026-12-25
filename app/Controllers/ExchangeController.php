<?php
declare(strict_types=1);

namespace App\Controllers;

use App\Core\HttpException;
use App\Core\Request;
use App\Core\Response;
use App\Core\Session;
use App\Policies\GroupPolicy;
use App\Services\ExchangeService;

/** Amigo-secreto (PRD 12). */
final class ExchangeController extends Controller
{
    public function createForm(Request $request): Response
    {
        $account = $this->account($request);
        $groupId = (int) $request->param('id');
        if (!$this->c->get(GroupPolicy::class)->isMember($account, $groupId)) {
            throw new HttpException(404, 'Grupo não encontrado.');
        }
        $s = $this->c->get(Session::class);
        $errors = (array) $s->get('_errors', []);
        $old = (array) $s->get('_old', []);
        $s->forget('_errors');
        $s->forget('_old');
        return $this->page('amigo-secreto/novo', 'familia', [
            'title' => 'Novo amigo-secreto', 'groupId' => $groupId, 'errors' => $errors, 'old' => $old,
            'profiles' => $this->c->get(ExchangeService::class)->groupProfiles($groupId),
        ]);
    }

    public function create(Request $request): Response
    {
        $account = $this->account($request);
        $groupId = (int) $request->param('id');
        $r = $this->c->get(ExchangeService::class)->create($account, $groupId, $request->body, array_map('intval', (array) $request->input('perfis', [])));
        if (!$r['ok']) {
            $s = $this->c->get(Session::class);
            $s->set('_errors', $r['errors']);
            $s->set('_old', array_diff_key($request->body, ['_csrf' => 1]));
            return Response::redirect('/familia/grupos/' . $groupId . '/amigo-secreto/novo');
        }
        return $this->back('/amigo-secreto/' . $r['id'], 'Amigo-secreto criado. Os convites foram enviados.');
    }

    public function show(Request $request): Response
    {
        $account = $this->account($request);
        $v = $this->c->get(ExchangeService::class)->view($account, (int) $request->param('id'));
        return $this->page('amigo-secreto/ver', 'familia', ['title' => $v['exchange']['name'], 'myProfileId' => (int) $this->c->get(\App\Core\Database::class)->scalar("SELECT id FROM profiles WHERE kind = 'personal' AND account_id = ?", [$account])] + $v);
    }

    public function act(Request $request): Response
    {
        $account = $this->account($request);
        $id = (int) $request->param('id');
        $svc = $this->c->get(ExchangeService::class);
        $back = '/amigo-secreto/' . $id;
        try {
            switch ($request->param('acao')) {
                case 'responder':
                    $yes = $request->input('resposta') === 'sim';
                    $svc->respond($account, $id, (int) $request->input('perfil'), $yes);
                    return $this->back($back, $yes ? 'Participação confirmada.' : 'Anotado: fora deste amigo-secreto.');
                case 'regras':
                    $pairs = [];
                    foreach ((array) $request->input('exclusoes', []) as $x) {
                        if (is_string($x) && preg_match('/^(\d+)-(\d+)$/', $x, $m)) {
                            $pairs[] = [(int) $m[1], (int) $m[2]];
                        }
                    }
                    $drawn = $svc->view($account, $id)['exchange']['status'] === 'drawn';
                    $changed = $svc->setRules($account, $id, $pairs, !empty($request->input('no_reciprocal')), array_map('intval', (array) $request->input('perfis', [])));
                    return $this->back($back . '#organizar', !$changed ? 'Nada mudou.' : ($drawn ? 'Salvo. O sorteio anterior não vale mais: sorteie de novo.' : 'Participantes e restrições salvos.'));
                case 'sortear':
                    $n = $svc->draw($account, $id);
                    return $this->back($back, 'Sorteio feito com ' . $n . ' participantes. Cada pessoa vê só quem tirou.');
                case 'cancelar':
                    $group = (int) $svc->view($account, $id)['exchange']['group_id'];
                    $svc->cancel($account, $id);
                    return $this->back('/familia/grupos/' . $group . '#amigo-secreto', 'Amigo-secreto cancelado.');
            }
        } catch (HttpException $e) {
            if ($e->status === 404) {
                throw $e;
            }
            return $this->back($back, $e->getMessage(), 'error');
        }
        throw new HttpException(404, 'Ação desconhecida.');
    }
}

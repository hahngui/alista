<?php
declare(strict_types=1);

namespace App\Controllers;

use App\Core\Database;
use App\Core\HttpException;
use App\Core\Request;
use App\Core\Response;
use App\Core\Session;
use App\Policies\ProfilePolicy;
use App\Services\IdeaService;
use App\Services\MediaRejected;
use App\Services\MediaService;

/** Ideias privadas para surpreender (PRD 13.2). O destinatário nunca chega aqui: o serviço responde 404. */
final class IdeaController extends Controller
{
    public function index(Request $request): Response
    {
        $account = $this->account($request);
        return $this->page('ideias/index', 'vou-presentear', [
            'title' => 'Ideias para surpreender',
            'archived' => $archived = ($request->query['ver'] ?? '') === 'arquivadas',
            'ideas' => $this->c->get(IdeaService::class)->mine($account, $archived),
            'archivedCount' => count($this->c->get(IdeaService::class)->mine($account, true)),
            'people' => $this->c->get(ProfilePolicy::class)->giftableProfiles($account),
        ]);
    }

    public function createForm(Request $request): Response
    {
        $account = $this->account($request);
        $profileId = (int) ($request->query['perfil'] ?? 0);
        $policy = $this->c->get(ProfilePolicy::class);
        if ($policy->isOwnPersonal($account, $profileId) || !$policy->canViewAsGiver($account, $profileId)) {
            throw new HttpException(404, 'Perfil não encontrado.');
        }
        $s = $this->c->get(Session::class);
        $errors = (array) $s->get('_errors', []);
        $old = (array) $s->get('_old', []);
        $s->forget('_errors');
        $s->forget('_old');
        return $this->page('ideias/nova', 'vou-presentear', [
            'title' => 'Nova ideia',
            'recipient' => $this->c->get(Database::class)->one('SELECT id, display_name FROM profiles WHERE id = ?', [$profileId]),
            'errors' => $errors, 'old' => $old,
        ]);
    }

    public function create(Request $request): Response
    {
        $account = $this->account($request);
        $profileId = (int) $request->input('profile_id', 0);
        $r = $this->c->get(IdeaService::class)->create($account, $profileId, $request->body);
        if (!$r['ok']) {
            $s = $this->c->get(Session::class);
            $s->set('_errors', $r['errors']);
            $s->set('_old', array_diff_key($request->body, ['_csrf' => 1]));
            return Response::redirect('/vou-presentear/ideias/nova?perfil=' . $profileId);
        }
        return $this->back('/vou-presentear/ideias/' . $r['id'], 'Ideia guardada. Só você vê, até chamar alguém.');
    }

    public function show(Request $request): Response
    {
        $account = $this->account($request);
        $v = $this->c->get(IdeaService::class)->view($account, (int) $request->param('id'));
        $s = $this->c->get(Session::class);
        $errors = (array) $s->get('_errors', []);
        $typed = (array) $s->get('_old', []);
        $s->forget('_errors');
        $s->forget('_old');
        return $this->page('ideias/ver', 'vou-presentear', ['title' => $v['idea']['title'], 'myAccount' => $account, 'errors' => $errors, 'typed' => $errors ? $typed : []] + $v);
    }

    public function act(Request $request): Response
    {
        $account = $this->account($request);
        $id = (int) $request->param('id');
        $svc = $this->c->get(IdeaService::class);
        $back = '/vou-presentear/ideias/' . $id;
        // Volta ao bloco onde a pessoa estava (e o abre), em vez do topo da página.
        $anchor = match ($request->param('acao')) {
            'link', 'remover-link', 'imagem', 'remover-imagem' => '#anexos',
            'colaborar', 'remover-colaborador' => '#pessoas',
            'editar' => '#editar',
            default => '',
        };
        try {
            $msg = match ($request->param('acao')) {
                'editar' => (function () use ($svc, $account, $id, $request) {
                    $r = $svc->update($account, $id, $request->body);
                    if (!$r['ok']) {
                        $this->c->get(Session::class)->set('_errors', $r['errors']);
                        $this->c->get(Session::class)->set('_old', array_diff_key($request->body, ['_csrf' => 1]));
                        throw new HttpException(422, 'Revise os campos da ideia.');
                    }
                    return 'Ideia atualizada.';
                })(),
                'colaborar' => (function () use ($svc, $account, $id, $request) { $svc->addCollaborator($account, $id, (int) $request->input('conta', 0)); return 'Pessoa adicionada à ideia.'; })(),
                'remover-colaborador' => (function () use ($svc, $account, $id, $request) { $who = (int) $request->input('conta', 0); $svc->removeCollaborator($account, $id, $who); return $who === $account ? 'Você saiu da ideia.' : 'Pessoa removida da ideia.'; })(),
                'link' => (function () use ($svc, $account, $id, $request) { $svc->addLink($account, $id, (string) $request->input('url', ''), (string) $request->input('rotulo', '')); return 'Link guardado.'; })(),
                'remover-link' => (function () use ($svc, $account, $id, $request) { $svc->removeLink($account, $id, (int) $request->input('link', 0)); return 'Link removido.'; })(),
                'imagem' => (function () use ($svc, $account, $id) { $this->storeImage($svc, $account, $id); return 'Imagem adicionada.'; })(),
                'remover-imagem' => (function () use ($svc, $account, $id, $request) {
                    $svc->access($account, $id);
                    $m = $this->c->get(MediaService::class)->find((int) $request->input('midia', 0));
                    if ($m === null || (int) ($m['idea_id'] ?? 0) !== $id) {
                        throw new HttpException(404, 'Imagem não encontrada.');
                    }
                    $this->c->get(MediaService::class)->softDelete((int) $m['id']);
                    return 'Imagem removida.';
                })(),
                'responsavel' => (function () use ($svc, $account, $id, $request) { $svc->setBuyer($account, $id, self::intOrNull($request->input('conta'))); return 'Responsável pela compra atualizado.'; })(),
                'vincular' => (function () use ($svc, $account, $id, $request) {
                    $wish = self::intOrNull($request->input('desejo'));
                    $svc->linkWish($account, $id, $wish);
                    return $wish ? 'Ideia ligada ao desejo. Reserve as unidades por lá para evitar compra repetida.' : 'Pronto: a ideia não está ligada a nenhum desejo.';
                })(),
                'situacao' => (function () use ($svc, $account, $id, $request) {
                    $to = (string) $request->input('para', '');
                    $svc->setStatus($account, $id, $to);
                    return ['done' => 'Ideia marcada como dada.', 'archived' => 'Ideia arquivada.', 'active' => 'Ideia reaberta.'][$to] ?? 'Situação atualizada.';
                })(),
                default => throw new HttpException(404, 'Ação desconhecida.'),
            };
        } catch (HttpException $e) {
            if ($e->status === 404) {
                throw $e;
            }
            return $this->back($back . $anchor, $e->getMessage(), 'error');
        }
        if ($request->param('acao') === 'remover-colaborador' && (int) $request->input('conta', 0) === $account) {
            return $this->back('/vou-presentear/ideias', $msg);
        }
        if ($request->param('acao') === 'situacao' && $request->input('para') === 'archived') {
            return $this->back('/vou-presentear/ideias', $msg);
        }
        return $this->back($back . ($request->param('acao') === 'editar' ? '' : $anchor), $msg);
    }

    private function storeImage(IdeaService $svc, int $account, int $ideaId): void
    {
        $svc->access($account, $ideaId);
        $file = $_FILES['imagem'] ?? null;
        if (!is_array($file) || ($file['error'] ?? 1) !== UPLOAD_ERR_OK || !is_uploaded_file($file['tmp_name'])) {
            throw new HttpException(422, 'Escolha uma imagem JPEG, PNG ou WebP de até 5 MB.');
        }
        $count = (int) $this->c->get(Database::class)->scalar('SELECT COUNT(*) FROM media WHERE idea_id = ? AND deleted_at IS NULL', [$ideaId]);
        if ($count >= 6) {
            throw new HttpException(422, 'Cada ideia pode ter até seis imagens.');
        }
        try {
            $m = $this->c->get(MediaService::class)->store($account, (string) file_get_contents($file['tmp_name']));
        } catch (MediaRejected $e) {
            throw new HttpException(422, $e->getMessage());
        }
        $svc->attachMedia($account, $ideaId, (int) $m['id']);
    }
}

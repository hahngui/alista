<?php
declare(strict_types=1);

namespace App\Controllers;

use App\Core\HttpException;
use App\Core\Request;
use App\Core\Response;
use App\Services\QuestionService;

/** Perguntas anônimas (PRD 13.1). Quem responde nunca vê a autoria. */
final class QuestionController extends Controller
{
    public function index(Request $request): Response
    {
        $account = $this->account($request);
        $svc = $this->c->get(QuestionService::class);
        $sent = ($request->query['ver'] ?? '') === 'enviadas';
        return $this->page('perguntas/index', 'meu-perfil', [
            'title' => 'Perguntas',
            'sent' => $sent,
            'rows' => $sent ? $svc->sent($account) : $svc->inbox($account),
            'blocked' => $sent ? [] : $svc->blocked($account),
        ]);
    }

    public function ask(Request $request): Response
    {
        $account = $this->account($request);
        $profileId = (int) $request->input('profile_id', 0);
        $wishId = self::intOrNull($request->input('wish_id'));
        $back = self::safeReturn($request->input('volta'), $wishId ? '/desejos/' . $wishId : '/familia/perfis/' . $profileId);
        try {
            $this->c->get(QuestionService::class)->ask($account, $profileId, $wishId, (string) $request->input('pergunta', ''));
        } catch (HttpException $e) {
            if ($e->status === 404) {
                throw $e;
            }
            return $this->back($back, $e->getMessage(), 'error');
        }
        return $this->back($back, 'Pergunta enviada sem o seu nome. Avisamos quando a resposta chegar.');
    }

    public function unblock(Request $request): Response
    {
        $this->c->get(QuestionService::class)->unblockAll($this->account($request), (int) $request->input('perfil', 0));
        return $this->back('/perguntas', 'Bloqueio desfeito. Todos da família podem perguntar de novo.');
    }

    public function act(Request $request): Response
    {
        $account = $this->account($request);
        $id = (int) $request->param('id');
        $svc = $this->c->get(QuestionService::class);
        try {
            $msg = match ($request->param('acao')) {
                'responder' => (function () use ($svc, $account, $id, $request) { $svc->answer($account, $id, (string) $request->input('resposta', '')); return 'Resposta enviada.'; })(),
                'encerrar' => (function () use ($svc, $account, $id) { $svc->close($account, $id); return 'Pergunta encerrada.'; })(),
                'bloquear' => (function () use ($svc, $account, $id) { $svc->block($account, $id); return 'Quem enviou esta pergunta não pode mais perguntar para este perfil. Dá para desfazer no fim desta página.'; })(),
                'denunciar' => (function () use ($svc, $account, $id, $request) { $svc->report($account, $id, (string) $request->input('motivo', '')); return 'Denúncia registrada. Vamos analisar.'; })(),
                default => throw new HttpException(404, 'Ação desconhecida.'),
            };
        } catch (HttpException $e) {
            if ($e->status === 404) {
                throw $e;
            }
            return $this->back('/perguntas#pergunta-' . $id, $e->getMessage(), 'error');
        }
        return $this->back('/perguntas', $msg);
    }
}

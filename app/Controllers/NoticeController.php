<?php
declare(strict_types=1);

namespace App\Controllers;

use App\Core\Config;
use App\Core\HttpException;
use App\Core\Request;
use App\Core\Response;
use App\Services\CommunicationService;
use App\Services\PushService;
use App\Services\NotificationService;

/** Central de avisos, preferências e webhooks do Resend (PRD 15). */
final class NoticeController extends Controller
{
    public function index(Request $request): Response
    {
        $account = $this->account($request);
        $page = max(1, (int) ($request->query['pagina'] ?? 1));
        $rows = $this->c->get(NotificationService::class)->inbox($account, 31, ($page - 1) * 30);
        return $this->page('avisos/index', 'inicio', [
            'title' => 'Avisos', 'notices' => array_slice($rows, 0, 30), 'more' => count($rows) > 30, 'pageNo' => $page,
        ]);
    }

    /** Abre o contexto do aviso; o destino revalida a permissão (rotas autorizadas). */
    public function open(Request $request): Response
    {
        $account = $this->account($request);
        $svc = $this->c->get(NotificationService::class);
        $n = $svc->find($account, (int) $request->param('id'));
        if ($n === null) {
            throw new HttpException(404, 'Aviso não encontrado.');
        }
        $svc->markRead($account, (int) $n['id']);
        $comm = $this->c->get(CommunicationService::class);
        if (!$comm->stillAllowed($n) || $n['link'] === null) {
            return $this->back('/avisos', 'Este aviso não tem mais o que mostrar.', 'neutral');
        }
        return Response::redirect(self::safeReturn($n['link'], '/avisos'));
    }

    public function readAll(Request $request): Response
    {
        $account = $this->account($request);
        $this->c->get(NotificationService::class)->markRead($account);
        return $this->back('/avisos', 'Tudo marcado como lido.');
    }

    public function prefs(Request $request): Response
    {
        $account = $this->account($request);
        $comm = $this->c->get(CommunicationService::class);
        return $this->page('avisos/preferencias', 'meu-perfil', [
            'title' => 'Preferências de avisos', 'prefs' => $comm->prefs($account), 'settings' => $comm->settings($account),
            'devices' => $this->c->get(\App\Core\Database::class)->all('SELECT id, label, created_at FROM push_subscriptions WHERE account_id = ? ORDER BY created_at DESC', [$account]),
            'pushKey' => $this->c->get(PushService::class)->enabled() ? (string) $this->c->get(Config::class)->get('push.public_key', '') : '',
        ]);
    }

    public function savePrefs(Request $request): Response
    {
        $account = $this->account($request);
        $this->c->get(CommunicationService::class)->save($account, $request->body);
        return $this->back('/avisos/preferencias', 'Preferências salvas.');
    }

    /** Desligar pelo link do e-mail, sem login: mostra o que será desligado e pede confirmação. */
    public function unsubscribeForm(Request $request): Response
    {
        $parsed = $this->c->get(CommunicationService::class)->readUnsubscribeToken((string) $request->param('token'));
        if ($parsed === null) {
            throw new HttpException(404, 'Link inválido.');
        }
        $label = $parsed[1] === 'all' ? 'todos os e-mails opcionais' : mb_strtolower(CommunicationService::CATEGORIES[$parsed[1]][0]);
        return $this->publicPage('avisos/desligar', ['title' => 'Parar e-mails', 'token' => (string) $request->param('token'), 'label' => $label, 'done' => false]);
    }

    public function unsubscribe(Request $request): Response
    {
        $comm = $this->c->get(CommunicationService::class);
        $parsed = $comm->readUnsubscribeToken((string) $request->param('token'));
        if ($parsed === null) {
            throw new HttpException(404, 'Link inválido.');
        }
        $comm->disableCategory($parsed[0], $parsed[1]);
        $label = $parsed[1] === 'all' ? 'todos os e-mails opcionais' : mb_strtolower(CommunicationService::CATEGORIES[$parsed[1]][0]);
        return $this->publicPage('avisos/desligar', ['title' => 'Parar e-mails', 'token' => '', 'label' => $label, 'done' => true]);
    }

    /** Webhook do Resend (Svix). Sem sessão, sem CSRF; só aceita com assinatura válida. */
    public function resendWebhook(Request $request): Response
    {
        $secret = (string) $this->c->get(Config::class)->get('resend.webhook_secret', '');
        $ok = CommunicationService::verifyWebhook(
            $secret, (string) $request->header('svix-id'), (string) $request->header('svix-timestamp'), $request->rawBody, (string) $request->header('svix-signature'),
        );
        if (!$ok) {
            return Response::json(['error' => 'invalid signature'], 401);
        }
        $event = json_decode($request->rawBody, true);
        if (!is_array($event)) {
            return Response::json(['error' => 'invalid body'], 400);
        }
        $this->c->get(CommunicationService::class)->handleWebhook((string) $request->header('svix-id'), $event);
        return Response::json(['ok' => true]);
    }

    /* ------------------------------------------------------------ push por aparelho (PRD 15.2) */

    public function pushSubscribe(Request $request): Response
    {
        $account = $this->account($request);
        try {
            $this->c->get(PushService::class)->subscribe(
                $account, $this->auth()->sessionId(), (string) $request->input('endpoint', ''), (string) $request->input('p256dh', ''),
                (string) $request->input('auth', ''), ProfileController::deviceName($request->header('user-agent')),
            );
        } catch (HttpException $e) {
            return $this->json(['ok' => false, 'message' => $e->getMessage()], $e->status);
        }
        return $this->json(['ok' => true, 'message' => 'Notificações ativadas neste aparelho.']);
    }

    public function pushState(Request $request): Response
    {
        $account = $this->account($request);
        return $this->json(['active' => $this->c->get(PushService::class)->isActive($account, (string) $request->input('endpoint', ''))]);
    }

    public function pushUnsubscribe(Request $request): Response
    {
        $account = $this->account($request);
        $this->c->get(PushService::class)->unsubscribe($account, (string) $request->input('endpoint', ''));
        return $this->json(['ok' => true, 'message' => 'Notificações desativadas neste aparelho.']);
    }

    public function removeDevice(Request $request): Response
    {
        $account = $this->account($request);
        $this->c->get(PushService::class)->removeDevice($account, (int) $request->param('id'));
        return $this->back('/avisos/preferencias#aparelhos', 'Aparelho removido.');
    }
}

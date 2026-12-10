<?php
declare(strict_types=1);

namespace App\Controllers;

use App\Core\Container;
use App\Core\Request;
use App\Core\Response;
use App\Core\Session;
use App\Core\View;
use App\Services\Auth;

/** Base dos controllers: só orquestra. Regras ficam em Services; acesso em Policies; SQL em Repositories. */
abstract class Controller
{
    public function __construct(protected Container $c)
    {
    }

    /** @param array<string,mixed> $data */
    protected function view(string $template, array $data = [], int $status = 200, ?string $layout = 'app'): Response
    {
        $session = $this->c->get(Session::class);
        $data += ['csrf' => $session->csrfToken()];
        return Response::html($this->c->get(View::class)->render($template, $data, $layout), $status);
    }

    /**
     * Página autenticada no layout do app, com nome, perfil em uso e aviso (flash) já preenchidos.
     * @param array<string,mixed> $data
     */
    protected function page(string $template, string $area, array $data = [], int $status = 200): Response
    {
        $auth = $this->auth();
        $data += [
            'area' => $area,
            'user' => $auth->displayName(),
            'actingAs' => $auth->actingAsName(),
            'flash' => $this->takeFlash(),
            'unread' => ($id = $auth->accountId()) !== null ? $this->c->get(\App\Services\NotificationService::class)->unreadCount($id) : 0,
        ];
        return $this->view($template, $data, $status);
    }

    /** Página pública (entrada, convite) com aviso (flash). */
    protected function publicPage(string $template, array $data = [], int $status = 200): Response
    {
        return $this->view($template, $data + ['flash' => $this->takeFlash()], $status, 'public');
    }

    protected function auth(): Auth
    {
        return $this->c->get(Auth::class);
    }

    /** Conta autenticada ou redireciona para /entrar preservando o destino. */
    protected function account(Request $request): int
    {
        return $this->auth()->requireAccount($request);
    }

    /** Aviso exibido uma vez na próxima página (toast). tone: success | error | neutral. */
    protected function flash(string $message, string $tone = 'success'): void
    {
        $this->c->get(Session::class)->set('_flash', ['message' => $message, 'tone' => $tone]);
    }

    /** @return array{message:string,tone:string}|null */
    protected function takeFlash(): ?array
    {
        $s = $this->c->get(Session::class);
        $f = $s->get('_flash');
        $s->forget('_flash');
        return is_array($f) ? $f : null;
    }

    protected function back(string $to, ?string $message = null, string $tone = 'success'): Response
    {
        if ($message !== null) {
            $this->flash($message, $tone);
        }
        return Response::redirect($to);
    }

    protected static function intOrNull(mixed $v): ?int
    {
        $v = is_string($v) ? trim($v) : $v;
        return ($v === null || $v === '' || !is_numeric($v)) ? null : (int) $v;
    }

    /** Destino interno seguro para redirecionar (evita redirecionamento aberto). */
    protected static function safeReturn(mixed $to, string $default = '/inicio'): string
    {
        $to = is_string($to) ? $to : '';
        return (str_starts_with($to, '/') && !str_starts_with($to, '//') && !str_contains($to, '\\') && !preg_match('/[\r\n]/', $to)) ? $to : $default;
    }

    protected function json(mixed $data, int $status = 200): Response
    {
        return Response::json($data, $status);
    }
}

<?php
declare(strict_types=1);

namespace App\Controllers;

use App\Core\HttpException;
use App\Core\Request;
use App\Core\Response;
use App\Core\Session;
use App\Services\AccountService;
use App\Services\AuthCodeService;
use App\Services\BotGuard;
use App\Services\Email;

/**
 * Entrada por código (PRD 4.2 "Entrada", 18.2): e-mail, código, expiração, reenvio,
 * sessão perdida e retomada do convite. Mensagens não revelam se a conta existe (CA-02).
 */
final class AuthController extends Controller
{
    private const string LOGIN = '_login';       // {email, challenge_id}
    private const string SIGNUP = '_signup';     // {email, at}
    public const string RETURN = '_return';
    private const int SIGNUP_TTL = 900;

    private function session(): Session
    {
        return $this->c->get(Session::class);
    }

    public function form(Request $request): Response
    {
        if ($request->query !== [] && isset($request->query['volta'])) {
            $to = self::safeReturn($request->query['volta']);
            $this->session()->set(self::RETURN, $to);
            if (!str_starts_with($to, '/convite/')) {
                // Um convite aberto antes não vale para este destino: a tela não pode prometer a entrada no grupo.
                $this->session()->forget('_invite_name');
                $this->session()->forget('_invite_join');
            }
        }
        if ($this->auth()->accountId() !== null) {
            return Response::redirect($this->takeReturn());
        }
        $email = $this->session()->get(self::LOGIN)['email'] ?? null;
        $ask = $this->c->get(BotGuard::class)->mustAsk($email, $this->invited()) !== null;
        return $this->emailPage([
            'email' => $email ?? '',
            'lost' => isset($request->query['volta']),
            'deleted' => ($request->query['conta'] ?? '') === 'excluida',
        ], $ask);
    }

    /** @param array<string,mixed> $data */
    private function emailPage(array $data, bool $ask = false, int $status = 200): Response
    {
        $guard = $this->c->get(BotGuard::class);
        return $this->publicPage('auth/email', $data + [
            'title' => 'Entrar',
            'invite' => $this->session()->get('_invite_name'),
            'seal' => $guard->issue(),
            'question' => $ask ? $guard->ask() : null,
            'noindex' => true,
        ], $status);
    }

    private function invited(): bool
    {
        return $this->session()->get('_invite_name') !== null;
    }

    public function send(Request $request): Response
    {
        $email = (string) $request->input('email', '');
        $normalized = Email::normalize($email);
        if ($normalized === null) {
            $ask = $this->c->get(BotGuard::class)->mustAsk(null, $this->invited()) !== null;
            return $this->emailPage(['email' => $email, 'error' => 'Digite um e-mail válido, como nome@exemplo.com.'], $ask, 422);
        }
        $blocked = $this->c->get(BotGuard::class)->check($request, $normalized, $this->invited());
        if ($blocked !== null) {
            return $this->emailPage([
                'email' => $email,
                'questionError' => $blocked === 'soma' ? 'A resposta não confere. Tente esta outra conta.' : null,
            ], true, 422);
        }
        $result = $this->c->get(AuthCodeService::class)->request($email, $request->ip);
        $error = match ($result['status']) {
            'throttled' => 'Foram pedidos muitos códigos em pouco tempo. Tente de novo mais tarde, daqui a uma hora ou mais.',
            'send_failed' => 'Não conseguimos enviar o e-mail agora. Tente de novo em instantes.',
            default => null,
        };
        if ($error !== null) {
            return $this->emailPage(['email' => $email, 'error' => $error], false, 422);
        }
        if ($result['status'] === 'wait') {
            $current = $this->session()->get(self::LOGIN);
            if (is_array($current) && ($current['email'] ?? null) === $normalized) {
                return $this->back('/entrar/codigo', "Já enviamos um código. Você pode pedir outro em {$result['wait']} segundos.", 'neutral');
            }
            return $this->emailPage(['email' => $email, 'error' => "Aguarde {$result['wait']} segundos para pedir outro código."], false, 429);
        }
        $this->session()->set(self::LOGIN, ['email' => $normalized, 'challenge_id' => $result['challenge_id']]);
        return Response::redirect('/entrar/codigo');
    }

    public function codeForm(Request $request): Response
    {
        $login = $this->session()->get(self::LOGIN);
        if (!is_array($login)) {
            return $this->back('/entrar', 'Digite seu e-mail para receber um novo código.', 'neutral');
        }
        return $this->publicPage('auth/code', [
            'title' => 'Digite o código',
            'email' => $login['email'],
            'wait' => $this->c->get(AuthCodeService::class)->resendWait((string) $login['email']),
            'noindex' => true,
        ]);
    }

    public function verify(Request $request): Response
    {
        $login = $this->session()->get(self::LOGIN);
        if (!is_array($login)) {
            return $this->back('/entrar', 'Sua tentativa de entrada expirou. Peça um novo código.', 'neutral');
        }
        $codes = $this->c->get(AuthCodeService::class);
        $r = $codes->verify((int) $login['challenge_id'], (string) $request->input('code', ''), $request->ip);
        if ($r['status'] !== 'ok') {
            $error = match ($r['status']) {
                'incomplete' => 'O código tem 6 números. Confira no e-mail e digite todos.',
                'wrong' => 'Código incorreto. Você tem mais ' . $r['remaining'] . ($r['remaining'] === 1 ? ' tentativa.' : ' tentativas.'),
                'locked' => 'Muitas tentativas com este código. Peça um novo código.',
                'throttled' => 'Muitas tentativas nesta rede. Aguarde alguns minutos.',
                default => 'Este código expirou ou já foi usado. Peça um novo código.',
            };
            return $this->publicPage('auth/code', [
                'title' => 'Digite o código', 'email' => $login['email'], 'error' => $error,
                'wait' => $codes->resendWait((string) $login['email']), 'noindex' => true,
                'needNew' => in_array($r['status'], ['expired', 'locked'], true),
            ], 422);
        }
        $this->session()->forget(self::LOGIN);
        $accounts = $this->c->get(AccountService::class);
        $accountId = $accounts->findActiveByEmail($r['email']);
        if ($accountId === null) {
            $this->session()->set(self::SIGNUP, ['email' => $r['email'], 'at' => time()]);
            return Response::redirect('/entrar/nome');
        }
        $this->auth()->login($accountId, $request);
        return Response::redirect($this->takeReturn());
    }

    public function resend(Request $request): Response
    {
        $login = $this->session()->get(self::LOGIN);
        if (!is_array($login)) {
            return Response::redirect('/entrar');
        }
        if ($this->c->get(BotGuard::class)->emailRepeats((string) $login['email'])) {
            return $this->back('/entrar', 'Você já pediu alguns códigos. Confirme seu e-mail para receber outro.', 'neutral');
        }
        $r = $this->c->get(AuthCodeService::class)->request((string) $login['email'], $request->ip);
        if ($r['status'] === 'sent') {
            $this->session()->set(self::LOGIN, ['email' => $login['email'], 'challenge_id' => $r['challenge_id']]);
            return $this->back('/entrar/codigo', 'Enviamos um novo código. O anterior deixou de valer.');
        }
        $msg = match ($r['status']) {
            'wait' => "Aguarde {$r['wait']} segundos para pedir outro código.",
            'throttled' => 'Foram pedidos muitos códigos em pouco tempo. Tente de novo mais tarde, daqui a uma hora ou mais.',
            default => 'Não conseguimos enviar o e-mail agora. Tente de novo em instantes.',
        };
        return $this->back('/entrar/codigo', $msg, 'error');
    }

    public function nameForm(Request $request): Response
    {
        if ($this->signupEmail() === null) {
            return Response::redirect('/entrar');
        }
        return $this->publicPage('auth/name', ['title' => 'Como podemos chamar você?', 'noindex' => true]);
    }

    public function createAccount(Request $request): Response
    {
        $email = $this->signupEmail();
        if ($email === null) {
            return $this->back('/entrar', 'Confirme seu e-mail de novo para criar a conta.', 'neutral');
        }
        try {
            $id = $this->c->get(AccountService::class)->create($email, (string) $request->input('name', ''));
        } catch (HttpException $e) {
            if ($e->status !== 422) {
                throw $e;
            }
            return $this->publicPage('auth/name', ['title' => 'Como podemos chamar você?', 'name' => (string) $request->input('name', ''), 'error' => $e->getMessage(), 'noindex' => true], 422);
        }
        $this->session()->forget(self::SIGNUP);
        $this->auth()->login($id, $request);
        $this->session()->set('_welcome', true);
        return Response::redirect($this->takeReturn());
    }

    public function logout(Request $request): Response
    {
        $this->auth()->logout();
        return Response::redirect(self::safeReturn($request->input('volta'), '/'));
    }

    private function signupEmail(): ?string
    {
        $s = $this->session()->get(self::SIGNUP);
        if (!is_array($s) || time() - (int) ($s['at'] ?? 0) > self::SIGNUP_TTL) {
            $this->session()->forget(self::SIGNUP);
            return null;
        }
        return (string) $s['email'];
    }

    /** Volta para o convite pendente ou o destino guardado (PRD 4.3: retomada do contexto). */
    private function takeReturn(): string
    {
        $s = $this->session();
        $to = $s->get(self::RETURN);
        $s->forget(self::RETURN);
        return self::safeReturn($to, '/inicio');
    }
}

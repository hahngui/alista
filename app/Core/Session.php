<?php
declare(strict_types=1);

namespace App\Core;

/**
 * Sessão PHP com as regras do PRD 18.2: modo estrito, cookies Secure/HttpOnly/SameSite,
 * host restrito (__Host-), rotação após autenticação e expiração verificada no servidor
 * (inatividade e limite absoluto). O registro das sessões por conta (encerrar todos os
 * aparelhos) é da E1, na tabela sessions.
 *
 * O cookie é persistente e o coletor de lixo do PHP só apaga arquivos parados há mais que a
 * inatividade permitida: com lifetime 0 o celular jogava o cookie fora ao fechar o navegador, e o
 * padrão do php.ini (gc_maxlifetime 1440 s) apagava a sessão após 24 minutos parada. Se mesmo
 * assim a sessão PHP sumir, Auth a reconstrói pelo cookie "lembrar".
 */
final class Session
{
    private bool $started = false;

    public function __construct(private Config $config)
    {
    }

    public function start(): void
    {
        if ($this->started || PHP_SAPI === 'cli') {
            $this->started = true;
            $_SESSION ??= [];
            return;
        }
        ini_set('session.use_strict_mode', '1');
        ini_set('session.use_only_cookies', '1');
        ini_set('session.use_trans_sid', '0');
        ini_set('session.sid_length', '48');
        ini_set('session.sid_bits_per_character', '6');
        ini_set('session.cache_limiter', 'nocache');
        $idle = (int) $this->config->get('session.idle_seconds', 604800);
        ini_set('session.gc_maxlifetime', (string) $idle);
        session_name((string) $this->config->get('session.name', 'alista'));
        session_set_cookie_params([
            'lifetime' => $idle,
            'path'     => '/',
            'domain'   => '',            // sem domain: cookie preso ao host
            'secure'   => (bool) $this->config->get('session.secure', true),
            'httponly' => true,
            'samesite' => 'Lax',
        ]);
        $savePath = $this->config->path('data') . '/sessions';
        if (!is_dir($savePath)) {
            @mkdir($savePath, 0770, true);
        }
        session_save_path($savePath);
        session_start();
        $this->started = true;
        // Renova a validade do cookie a cada uso (session_start só envia o cookie quando cria a sessão).
        if (!headers_sent() && session_id() !== '' && ($_COOKIE[session_name()] ?? null) === session_id()) {
            setcookie(session_name(), session_id(), [
                'expires'  => time() + $idle,
                'path'     => '/',
                'secure'   => (bool) $this->config->get('session.secure', true),
                'httponly' => true,
                'samesite' => 'Lax',
            ]);
        }
        $this->enforceLifetime();
    }

    private function enforceLifetime(): void
    {
        $now = time();
        $idle = (int) $this->config->get('session.idle_seconds', 604800);
        $absolute = (int) $this->config->get('session.absolute_seconds', 2592000);
        $created = (int) ($_SESSION['_created'] ?? $now);
        $last = (int) ($_SESSION['_last'] ?? $now);
        if ($now - $last > $idle || $now - $created > $absolute) {
            $this->destroy();
            $this->start();
            return;
        }
        $_SESSION['_created'] = $created;
        $_SESSION['_last'] = $now;
    }

    /** Troca o identificador (chamar logo após autenticar). */
    public function regenerate(): void
    {
        if (PHP_SAPI !== 'cli' && session_status() === PHP_SESSION_ACTIVE) {
            session_regenerate_id(true);
        }
        $_SESSION['_created'] = time();
        unset($_SESSION['_csrf']);
    }

    public function get(string $key, mixed $default = null): mixed
    {
        return $_SESSION[$key] ?? $default;
    }

    public function set(string $key, mixed $value): void
    {
        $_SESSION[$key] = $value;
    }

    public function forget(string $key): void
    {
        unset($_SESSION[$key]);
    }

    public function destroy(): void
    {
        $_SESSION = [];
        if (PHP_SAPI !== 'cli' && session_status() === PHP_SESSION_ACTIVE) {
            session_destroy();
        }
        $this->started = false;
    }

    public function csrfToken(): string
    {
        if (empty($_SESSION['_csrf'])) {
            $_SESSION['_csrf'] = bin2hex(random_bytes(32));
        }
        return (string) $_SESSION['_csrf'];
    }

    public function validCsrf(?string $token): bool
    {
        return is_string($token) && !empty($_SESSION['_csrf']) && hash_equals((string) $_SESSION['_csrf'], $token);
    }
}

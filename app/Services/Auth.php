<?php
declare(strict_types=1);

namespace App\Services;

use App\Core\AuthRequiredException;
use App\Core\Config;
use App\Core\Cookies;
use App\Core\Database;
use App\Core\Request;
use App\Core\Secrets;
use App\Core\Session;
use App\Policies\ProfilePolicy;

/**
 * Conta autenticada da requisição. A sessão PHP guarda só o id e o token da linha em `sessions`;
 * cada requisição confere no banco (revogação, inatividade, limite absoluto, conta ativa),
 * então encerrar um aparelho ou excluir a conta tem efeito imediato (CA-04).
 *
 * O mesmo {id, token} também vai num cookie persistente "lembrar" (HttpOnly, renovado no uso). Se a
 * sessão PHP se perder (navegador do celular descartou o cookie de sessão, arquivo apagado), a
 * entrada volta sozinha a partir dele, sem pedir código de novo. O banco continua sendo a fonte de
 * verdade: aparelho encerrado ou conta excluída invalidam o cookie na hora.
 *
 * Interface usada pelas demais etapas: accountId(), requireAccount(), displayName(),
 * actingProfileId(), setActingProfile().
 */
final class Auth
{
    private const string KEY = '_auth';
    private const int TOUCH_EVERY = 300;
    /** Renova o cookie "lembrar" no máximo uma vez por hora. */
    private const int REMEMBER_REFRESH = 3600;

    /** @var array{id:int,session_id:int,display_name:string,email:string}|false|null */
    private array|false|null $current = null;

    public function __construct(
        private Database $db,
        private Session $session,
        private Config $config,
        private Secrets $secrets,
        private ProfilePolicy $profiles,
        private ?Cookies $cookies = null,
    ) {
    }

    /** Autentica: troca o id da sessão (rotação) e registra o aparelho. */
    public function login(int $accountId, Request $request): void
    {
        $this->session->regenerate();
        $token = random_bytes(32);
        $absolute = (int) $this->config->get('session.absolute_seconds', 2592000);
        $sid = $this->db->insert(
            'INSERT INTO sessions (account_id, token_hash, user_agent, ip_hash, expires_at, reauth_at)
             VALUES (?, ?, ?, ?, UTC_TIMESTAMP(6) + INTERVAL ' . $absolute . ' SECOND, UTC_TIMESTAMP(6))',
            [$accountId, hash('sha256', $token, true), mb_substr((string) $request->header('user-agent'), 0, 255) ?: null, $this->secrets->mac('ip', $request->ip)],
        );
        $this->db->run('UPDATE accounts SET email_verified_at = COALESCE(email_verified_at, UTC_TIMESTAMP(6)) WHERE id = ?', [$accountId]);
        $this->session->set(self::KEY, ['sid' => $sid, 'token' => bin2hex($token)]);
        $this->session->forget('acting_profile');
        $this->remember($sid, bin2hex($token));
        $this->current = null;
    }

    /** Nome do cookie "lembrar" (segue o prefixo do cookie de sessão, ex.: __Host-alista_lembrar). */
    public function rememberCookieName(): string
    {
        return (string) $this->config->get('session.name', 'alista') . '_lembrar';
    }

    private function remember(int $sid, string $tokenHex): void
    {
        $this->cookies?->set($this->rememberCookieName(), $sid . '.' . $tokenHex, (int) $this->config->get('session.idle_seconds', 604800));
        $this->session->set('_remember_at', time());
    }

    private function forgetRemembered(): void
    {
        if ($this->cookies?->get($this->rememberCookieName()) !== null) {
            $this->cookies->forget($this->rememberCookieName());
        }
        $this->session->forget('_remember_at');
    }

    /** @return array{sid:int,token:string}|null o {id, token} do cookie "lembrar", se bem formado */
    private function rememberedCredentials(): ?array
    {
        $raw = $this->cookies?->get($this->rememberCookieName());
        if ($raw === null || !preg_match('/^(\d{1,19})\.([0-9a-f]{64})$/', $raw, $m)) {
            return null;
        }
        return ['sid' => (int) $m[1], 'token' => $m[2]];
    }

    public function accountId(): ?int
    {
        $c = $this->load();
        return $c === false ? null : $c['id'];
    }

    public function sessionId(): ?int
    {
        $c = $this->load();
        return $c === false ? null : $c['session_id'];
    }

    public function displayName(): ?string
    {
        $c = $this->load();
        return $c === false ? null : $c['display_name'];
    }

    public function email(): ?string
    {
        $c = $this->load();
        return $c === false ? null : $c['email'];
    }

    public function requireAccount(Request $request): int
    {
        $id = $this->accountId();
        if ($id === null) {
            $query = $request->query === [] ? '' : '?' . http_build_query($request->query);
            throw new AuthRequiredException($request->method === 'GET' ? $request->path . $query : '/inicio');
        }
        return $id;
    }

    /** Perfil em nome de quem a pessoa atua (PRD 4.1): o pessoal ou um administrado que ela gerencia. */
    public function actingProfileId(): int
    {
        $account = $this->accountId() ?? throw new AuthRequiredException();
        $chosen = $this->session->get('acting_profile');
        if (is_int($chosen) && $this->profiles->canManage($account, $chosen)) {
            return $chosen;
        }
        $this->session->forget('acting_profile');
        return $this->personalProfileId($account);
    }

    public function setActingProfile(int $profileId): void
    {
        $account = $this->accountId() ?? throw new AuthRequiredException();
        if (!$this->profiles->canManage($account, $profileId)) {
            throw new \App\Core\HttpException(403, 'Você não organiza esse perfil.');
        }
        if ($profileId === $this->personalProfileId($account)) {
            $this->session->forget('acting_profile');
        } else {
            $this->session->set('acting_profile', $profileId);
        }
    }

    public function personalProfileId(int $accountId): int
    {
        return (int) $this->db->scalar("SELECT id FROM profiles WHERE kind = 'personal' AND account_id = ? AND status = 'active'", [$accountId]);
    }

    /** Nome do perfil em nome de quem atua, quando não é o pessoal (para o aviso no topo das telas). */
    public function actingAsName(): ?string
    {
        $account = $this->accountId();
        if ($account === null) {
            return null;
        }
        $acting = $this->actingProfileId();
        if ($acting === $this->personalProfileId($account)) {
            return null;
        }
        return (string) $this->db->scalar('SELECT display_name FROM profiles WHERE id = ?', [$acting]);
    }

    /** Sessão revalidada com código nos últimos 10 minutos (troca de e-mail, PRD 18.2). */
    public function recentlyReauthenticated(int $seconds = 600): bool
    {
        $sid = $this->sessionId();
        return $sid !== null && (bool) $this->db->scalar(
            'SELECT 1 FROM sessions WHERE id = ? AND reauth_at > UTC_TIMESTAMP(6) - INTERVAL ' . $seconds . ' SECOND',
            [$sid],
        );
    }

    public function markReauthenticated(): void
    {
        if (($sid = $this->sessionId()) !== null) {
            $this->db->run('UPDATE sessions SET reauth_at = UTC_TIMESTAMP(6) WHERE id = ?', [$sid]);
        }
    }

    public function logout(): void
    {
        if (($sid = $this->sessionId()) !== null) {
            $this->revoke($sid, 'logout');
        }
        $this->forgetRemembered();
        $this->session->destroy();
        $this->current = false;
    }

    public function revoke(int $sessionId, string $reason): void
    {
        $this->db->run('UPDATE sessions SET revoked_at = UTC_TIMESTAMP(6), revoked_reason = ? WHERE id = ? AND revoked_at IS NULL', [$reason, $sessionId]);
        // Aparelho desconectado deixa de receber push desta conta (CA-72).
        $this->db->run('DELETE FROM push_subscriptions WHERE session_id = ?', [$sessionId]);
        $this->current = null;
    }

    /** Encerra todos os aparelhos da conta, opcionalmente mantendo o atual. Devolve quantos. */
    public function revokeAll(int $accountId, bool $keepCurrent, string $reason = 'revoke_all'): int
    {
        $keep = $keepCurrent ? ($this->sessionId() ?? 0) : 0;
        $n = $this->db->run(
            'UPDATE sessions SET revoked_at = UTC_TIMESTAMP(6), revoked_reason = ? WHERE account_id = ? AND revoked_at IS NULL AND id <> ?',
            [$reason, $accountId, $keep],
        )->rowCount();
        $this->db->run('DELETE FROM push_subscriptions WHERE account_id = ? AND (session_id IS NULL OR session_id <> ?)', [$accountId, $keep]);
        // Assistentes conectados (MCP) também são "outros aparelhos".
        $this->db->run('UPDATE oauth_grants SET revoked_at = UTC_TIMESTAMP(6) WHERE account_id = ? AND revoked_at IS NULL', [$accountId]);
        $this->db->run('DELETE t FROM oauth_tokens t JOIN oauth_grants g ON g.id = t.grant_id WHERE g.account_id = ?', [$accountId]);
        $this->current = null;
        return $n;
    }

    /** @return list<array<string,mixed>> aparelhos ativos, o atual primeiro */
    public function activeSessions(int $accountId): array
    {
        $idle = (int) $this->config->get('session.idle_seconds', 604800);
        $rows = $this->db->all(
            'SELECT id, user_agent, created_at, last_seen_at FROM sessions
              WHERE account_id = ? AND revoked_at IS NULL AND expires_at > UTC_TIMESTAMP(6)
                AND last_seen_at > UTC_TIMESTAMP(6) - INTERVAL ' . $idle . ' SECOND
              ORDER BY last_seen_at DESC',
            [$accountId],
        );
        $current = $this->sessionId();
        foreach ($rows as &$r) {
            $r['current'] = (int) $r['id'] === $current;
        }
        usort($rows, static fn ($a, $b) => $b['current'] <=> $a['current']);
        return $rows;
    }

    /** Esquece o cache da requisição (após mudanças feitas por outro serviço). */
    public function refresh(): void
    {
        $this->current = null;
    }

    /** @return array<string,mixed>|null a linha de `sessions` viva e conferida pelo token (revoga se parada demais) */
    private function validRow(int $sid, string $tokenHex): ?array
    {
        $idle = (int) $this->config->get('session.idle_seconds', 604800);
        $row = $this->db->one(
            "SELECT s.id, s.token_hash, s.account_id, a.display_name, a.email,
                    TIMESTAMPDIFF(SECOND, s.last_seen_at, UTC_TIMESTAMP(6)) AS idle_for
               FROM sessions s JOIN accounts a ON a.id = s.account_id AND a.status = 'active'
              WHERE s.id = ? AND s.revoked_at IS NULL AND s.expires_at > UTC_TIMESTAMP(6)",
            [$sid],
        );
        $token = @hex2bin($tokenHex);
        if ($row === null || $token === false || !hash_equals((string) $row['token_hash'], hash('sha256', $token, true))) {
            return null;
        }
        if ((int) $row['idle_for'] > $idle) {
            $this->db->run("UPDATE sessions SET revoked_at = UTC_TIMESTAMP(6), revoked_reason = 'idle' WHERE id = ? AND revoked_at IS NULL", [(int) $row['id']]);
            return null;
        }
        return $row;
    }

    /** @return array{id:int,session_id:int,display_name:string,email:string}|false */
    private function load(): array|false
    {
        if ($this->current !== null) {
            return $this->current;
        }
        $this->session->start();
        $data = $this->session->get(self::KEY);
        $fromSession = is_array($data) && isset($data['sid'], $data['token']) && is_string($data['token']);
        $creds = $fromSession ? ['sid' => (int) $data['sid'], 'token' => $data['token']] : $this->rememberedCredentials();
        if ($creds === null) {
            return $this->current = false;
        }
        $row = $this->validRow($creds['sid'], $creds['token']);
        if ($row === null && $fromSession && ($cookie = $this->rememberedCredentials()) !== null && $cookie['sid'] !== $creds['sid']) {
            // Sessão PHP antiga, mas o cookie aponta para uma entrada mais nova e válida.
            $creds = $cookie;
            $fromSession = false;
            $row = $this->validRow($creds['sid'], $creds['token']);
        }
        if ($row === null) {
            $this->session->forget(self::KEY);
            $this->session->forget('acting_profile');
            $this->forgetRemembered();
            return $this->current = false;
        }
        if (!$fromSession) {
            // Retomada pelo cookie "lembrar": novo id de sessão PHP, mesma linha em `sessions`.
            $this->session->regenerate();
            $this->session->set(self::KEY, ['sid' => $creds['sid'], 'token' => $creds['token']]);
            $this->session->forget('acting_profile');
        }
        if ((int) $row['idle_for'] > self::TOUCH_EVERY) {
            $this->db->run('UPDATE sessions SET last_seen_at = UTC_TIMESTAMP(6) WHERE id = ?', [(int) $row['id']]);
        }
        $cookie = $this->rememberedCredentials();
        if ($cookie === null || $cookie['sid'] !== $creds['sid'] || $cookie['token'] !== $creds['token']
            || time() - (int) $this->session->get('_remember_at', 0) > self::REMEMBER_REFRESH) {
            $this->remember($creds['sid'], $creds['token']);
        }
        return $this->current = [
            'id' => (int) $row['account_id'],
            'session_id' => (int) $row['id'],
            'display_name' => (string) $row['display_name'],
            'email' => (string) $row['email'],
        ];
    }
}

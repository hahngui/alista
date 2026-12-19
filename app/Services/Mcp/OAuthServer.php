<?php
declare(strict_types=1);

namespace App\Services\Mcp;

use App\Core\Database;
use App\Core\Secrets;
use App\Services\Http\SafeHttpClient;
use Throwable;

/**
 * Servidor de autorização OAuth 2.1 para o MCP (assistentes como ChatGPT e Claude).
 *
 * - Cliente público com PKCE S256 obrigatório; código de uso único (5 min), acesso de 1 h,
 *   renovação com rotação (reusar um refresh revoga a conexão inteira).
 * - Clientes: documento de metadados (CIMD, client_id é uma URL https) ou registro dinâmico (RFC 7591).
 * - Resposta de autorização sempre com `iss` (RFC 9207), inclusive em erro.
 * - Tokens e códigos guardados só como SHA-256. Conta excluída ou conexão revogada derruba o token na hora.
 */
final class OAuthServer
{
    public const string SCOPE = 'alista';
    private const int CODE_TTL = 300;
    private const int CIMD_REFRESH = 86400;
    private const int DCR_PER_IP_HOUR = 30;

    public function __construct(
        private Database $db,
        private SafeHttpClient $http,
        private string $issuer,
        private int $accessTtl = 3600,
        private int $refreshTtl = 7776000,
    ) {
        $this->issuer = rtrim($issuer, '/');
    }

    public function issuer(): string
    {
        return $this->issuer;
    }

    /** Identificador canônico do recurso protegido (o endpoint MCP). */
    public function resource(): string
    {
        return $this->issuer . '/mcp';
    }

    public function resourceMetadataUrl(): string
    {
        return $this->issuer . '/.well-known/oauth-protected-resource/mcp';
    }

    /* ------------------------------------------------------------ metadados */

    /** RFC 9728. */
    public function resourceMetadata(): array
    {
        return [
            'resource' => $this->resource(),
            'authorization_servers' => [$this->issuer],
            'scopes_supported' => [self::SCOPE],
            'bearer_methods_supported' => ['header'],
            'resource_name' => 'A Lista',
            'resource_documentation' => $this->issuer . '/conectar-assistente',
        ];
    }

    /** RFC 8414. */
    public function serverMetadata(): array
    {
        return [
            'issuer' => $this->issuer,
            'authorization_endpoint' => $this->issuer . '/oauth/autorizar',
            'token_endpoint' => $this->issuer . '/oauth/token',
            'registration_endpoint' => $this->issuer . '/oauth/registrar',
            'revocation_endpoint' => $this->issuer . '/oauth/revogar',
            'scopes_supported' => [self::SCOPE],
            'response_types_supported' => ['code'],
            'response_modes_supported' => ['query'],
            'grant_types_supported' => ['authorization_code', 'refresh_token'],
            'code_challenge_methods_supported' => ['S256'],
            'token_endpoint_auth_methods_supported' => ['none', 'client_secret_post', 'client_secret_basic'],
            'revocation_endpoint_auth_methods_supported' => ['none', 'client_secret_post', 'client_secret_basic'],
            'authorization_response_iss_parameter_supported' => true,
            'client_id_metadata_document_supported' => true,
            'service_documentation' => $this->issuer . '/conectar-assistente',
            'ui_locales_supported' => ['pt-BR'],
        ];
    }

    /* ------------------------------------------------------------ clientes */

    /** Registro dinâmico (RFC 7591). Só aceita o necessário; o resto do pedido é ignorado. */
    public function register(array $meta, string $ipHash): array
    {
        $recent = (int) $this->db->scalar(
            'SELECT COUNT(*) FROM oauth_clients WHERE registered_ip_hash = ? AND created_at > UTC_TIMESTAMP(6) - INTERVAL 1 HOUR',
            [$ipHash],
        );
        if ($recent >= self::DCR_PER_IP_HOUR) {
            throw new OAuthError('invalid_client_metadata', 'Muitos registros a partir deste endereço. Tente mais tarde.', 429);
        }
        $uris = self::validRedirectUris($meta['redirect_uris'] ?? null);
        $grants = $meta['grant_types'] ?? ['authorization_code'];
        if (!is_array($grants) || !in_array('authorization_code', $grants, true)) {
            throw new OAuthError('invalid_client_metadata', 'grant_types precisa incluir authorization_code.');
        }
        $method = (string) ($meta['token_endpoint_auth_method'] ?? 'none');
        if (!in_array($method, ['none', 'client_secret_post', 'client_secret_basic'], true)) {
            $method = 'none';
        }
        $name = self::cleanName($meta['client_name'] ?? null) ?? self::hostOf($uris[0]) ?? 'Aplicativo';
        $clientId = 'alc_' . Secrets::token();
        $secret = $method === 'none' ? null : 'als_' . Secrets::token();
        $this->db->insert(
            "INSERT INTO oauth_clients (client_id, kind, name, redirect_uris, auth_method, secret_hash, registered_ip_hash) VALUES (?, 'dcr', ?, ?, ?, ?, ?)",
            [$clientId, $name, json_encode($uris, JSON_UNESCAPED_SLASHES), $method, $secret !== null ? Secrets::tokenHash($secret) : null, $ipHash],
        );
        $out = [
            'client_id' => $clientId,
            'client_id_issued_at' => time(),
            'client_name' => $name,
            'redirect_uris' => $uris,
            'grant_types' => ['authorization_code', 'refresh_token'],
            'response_types' => ['code'],
            'token_endpoint_auth_method' => $method,
            'scope' => self::SCOPE,
        ];
        if ($secret !== null) {
            $out['client_secret'] = $secret;
            $out['client_secret_expires_at'] = 0;
        }
        return $out;
    }

    /**
     * Cliente pelo client_id: registrado (DCR) ou documento de metadados (CIMD), lido e guardado por um dia.
     * @return array{id:int,client_id:string,kind:string,name:string,redirect_uris:list<string>,auth_method:string,secret_hash:?string}|null
     */
    public function client(string $clientId): ?array
    {
        if ($clientId === '' || strlen($clientId) > 500) {
            return null;
        }
        $row = $this->db->one('SELECT * FROM oauth_clients WHERE client_id = ?', [$clientId]);
        if (self::isCimdId($clientId)) {
            $stale = $row === null || $row['fetched_at'] === null || strtotime((string) $row['fetched_at'] . ' UTC') < time() - self::CIMD_REFRESH;
            if ($stale) {
                $fresh = $this->fetchCimd($clientId);
                if ($fresh !== null) {
                    if ($row === null) {
                        $this->db->run(
                            "INSERT INTO oauth_clients (client_id, kind, name, redirect_uris, auth_method, fetched_at) VALUES (?, 'cimd', ?, ?, 'none', UTC_TIMESTAMP(6))
                             ON DUPLICATE KEY UPDATE name = VALUES(name), redirect_uris = VALUES(redirect_uris), fetched_at = VALUES(fetched_at)",
                            [$clientId, $fresh['name'], json_encode($fresh['redirect_uris'], JSON_UNESCAPED_SLASHES)],
                        );
                    } else {
                        $this->db->run(
                            'UPDATE oauth_clients SET name = ?, redirect_uris = ?, fetched_at = UTC_TIMESTAMP(6) WHERE id = ?',
                            [$fresh['name'], json_encode($fresh['redirect_uris'], JSON_UNESCAPED_SLASHES), (int) $row['id']],
                        );
                    }
                    $row = $this->db->one('SELECT * FROM oauth_clients WHERE client_id = ?', [$clientId]);
                }
            }
        }
        if ($row === null) {
            return null;
        }
        return [
            'id' => (int) $row['id'], 'client_id' => (string) $row['client_id'], 'kind' => (string) $row['kind'], 'name' => (string) $row['name'],
            'redirect_uris' => array_values(array_filter((array) json_decode((string) $row['redirect_uris'], true), 'is_string')),
            'auth_method' => (string) $row['auth_method'], 'secret_hash' => $row['secret_hash'],
        ];
    }

    /** @return array{name:string,redirect_uris:list<string>}|null */
    private function fetchCimd(string $url): ?array
    {
        try {
            $res = $this->http->get($url, ['application/json', 'text/plain'], 65536);
            $doc = json_decode($res['body'], true);
        } catch (Throwable) {
            return null;
        }
        if (!is_array($doc) || ($doc['client_id'] ?? null) !== $url) {
            return null;
        }
        // Só tratamos o cliente como público (PKCE). O ChatGPT declara private_key_jwt como preferido, mas lista "none"
        // como aceito e segue os métodos que anunciamos; se mandar client_assertion mesmo assim, ela é ignorada.
        $method = (string) ($doc['token_endpoint_auth_method'] ?? 'none');
        $supported = is_array($doc['token_endpoint_auth_methods_supported'] ?? null) ? $doc['token_endpoint_auth_methods_supported'] : [];
        if (!in_array($method, ['none', 'private_key_jwt'], true) && !in_array('none', $supported, true)) {
            return null;
        }
        try {
            $uris = self::validRedirectUris($doc['redirect_uris'] ?? null);
        } catch (OAuthError) {
            return null;
        }
        return ['name' => self::cleanName($doc['client_name'] ?? null) ?? (self::hostOf($url) ?? 'Aplicativo'), 'redirect_uris' => $uris];
    }

    public static function isCimdId(string $clientId): bool
    {
        $p = parse_url($clientId);
        return is_array($p) && ($p['scheme'] ?? '') === 'https' && !empty($p['host']) && !empty($p['path']) && $p['path'] !== '/'
            && !isset($p['fragment']) && !isset($p['user']) && !isset($p['pass']);
    }

    /* ------------------------------------------------------------ autorização */

    /**
     * Confere o pedido de autorização. Erros de cliente ou redirect_uri NÃO podem voltar ao redirect (OAuthError com status 400);
     * os demais voltam ao app como ?error=... (chave 'redirect_error').
     * @return array{client:array,redirect_uri:string,state:?string,code_challenge:string,scope:string,resource:string,redirect_error?:array}
     */
    public function validateAuthorization(array $q): array
    {
        $clientId = (string) ($q['client_id'] ?? '');
        $client = $this->client($clientId);
        if ($client === null) {
            throw new OAuthError('invalid_client', 'Não reconhecemos o aplicativo que pediu acesso. Volte ao assistente e tente conectar de novo.');
        }
        $redirect = (string) ($q['redirect_uri'] ?? '');
        if ($redirect === '' && count($client['redirect_uris']) === 1) {
            $redirect = $client['redirect_uris'][0];
        }
        if (!self::redirectAllowed($redirect, $client['redirect_uris'])) {
            throw new OAuthError('invalid_request', 'O endereço de retorno não confere com o aplicativo. Volte ao assistente e tente conectar de novo.');
        }
        $req = [
            'client' => $client, 'redirect_uri' => $redirect, 'state' => isset($q['state']) ? (string) $q['state'] : null,
            'code_challenge' => (string) ($q['code_challenge'] ?? ''), 'scope' => self::SCOPE, 'resource' => $this->resource(),
        ];
        $err = null;
        if (($q['response_type'] ?? '') !== 'code') {
            $err = ['unsupported_response_type', 'Só response_type=code é aceito.'];
        } elseif (($q['code_challenge_method'] ?? '') !== 'S256' || !preg_match('/^[A-Za-z0-9_-]{43}$/', $req['code_challenge'])) {
            $err = ['invalid_request', 'PKCE com S256 é obrigatório.'];
        } elseif (isset($q['resource']) && !$this->resourceMatches((string) $q['resource'])) {
            $err = ['invalid_target', 'Recurso desconhecido.'];
        }
        if ($err !== null) {
            $req['redirect_error'] = ['error' => $err[0], 'error_description' => $err[1]];
        }
        return $req;
    }

    /** URL de volta ao app com o código (pessoa permitiu). */
    public function approve(int $accountId, array $req): string
    {
        $code = 'alcd_' . Secrets::token();
        $this->db->transaction(function (Database $db) use ($accountId, $req, $code): void {
            $grant = $db->insert(
                'INSERT INTO oauth_grants (account_id, client_ref, scope, resource) VALUES (?, ?, ?, ?)',
                [$accountId, (int) $req['client']['id'], $req['scope'], $req['resource']],
            );
            $db->run(
                'INSERT INTO oauth_codes (code_hash, grant_id, redirect_uri, code_challenge, expires_at) VALUES (?, ?, ?, ?, UTC_TIMESTAMP(6) + INTERVAL ' . self::CODE_TTL . ' SECOND)',
                [Secrets::tokenHash($code), $grant, $req['redirect_uri'], $req['code_challenge']],
            );
        });
        return $this->redirectWith($req, ['code' => $code]);
    }

    /** URL de volta ao app com erro (recusa ou pedido inválido). */
    public function redirectWith(array $req, array $params): string
    {
        $params += array_filter(['state' => $req['state']], static fn ($v) => $v !== null);
        $params['iss'] = $this->issuer;
        $uri = (string) $req['redirect_uri'];
        return $uri . (str_contains($uri, '?') ? '&' : '?') . http_build_query($params, '', '&', PHP_QUERY_RFC3986);
    }

    /* ------------------------------------------------------------ token */

    /** Endpoint de token. @param ?string $basic cabeçalho Authorization (Basic) */
    public function token(array $p, ?string $basic = null): array
    {
        $client = $this->authenticateClient($p, $basic);
        if (isset($p['resource']) && !$this->resourceMatches((string) $p['resource'])) {
            throw new OAuthError('invalid_target', 'Recurso desconhecido.');
        }
        return match ((string) ($p['grant_type'] ?? '')) {
            'authorization_code' => $this->exchangeCode($client, $p),
            'refresh_token' => $this->refresh($client, $p),
            default => throw new OAuthError('unsupported_grant_type', 'Use authorization_code ou refresh_token.'),
        };
    }

    private function exchangeCode(array $client, array $p): array
    {
        $code = (string) ($p['code'] ?? '');
        $verifier = (string) ($p['code_verifier'] ?? '');
        // Erros saem como valor (não exceção) para o commit valer: marcar o código usado e revogar no reuso.
        $out = $this->db->transaction(function (Database $db) use ($client, $p, $code, $verifier): array {
            $row = $db->one(
                'SELECT c.*, g.client_ref, g.revoked_at FROM oauth_codes c JOIN oauth_grants g ON g.id = c.grant_id WHERE c.code_hash = ? FOR UPDATE',
                [Secrets::tokenHash($code)],
            );
            if ($row === null || (int) $row['client_ref'] !== $client['id']) {
                return ['fail' => 'Código inválido.'];
            }
            if ($row['used_at'] !== null) {
                // Reuso de código: derruba tudo o que saiu dele (OAuth 2.1, 4.1.3).
                $this->revokeGrantRow($db, (int) $row['grant_id']);
                return ['fail' => 'Código já usado.'];
            }
            $db->run('UPDATE oauth_codes SET used_at = UTC_TIMESTAMP(6) WHERE id = ?', [(int) $row['id']]);
            if ($row['revoked_at'] !== null || strtotime((string) $row['expires_at'] . ' UTC') < time()) {
                return ['fail' => 'Código vencido.'];
            }
            if (isset($p['redirect_uri']) && (string) $p['redirect_uri'] !== (string) $row['redirect_uri']) {
                return ['fail' => 'redirect_uri diferente do usado na autorização.'];
            }
            if (!preg_match('/^[A-Za-z0-9._~-]{43,128}$/', $verifier) || !hash_equals((string) $row['code_challenge'], self::b64url(hash('sha256', $verifier, true)))) {
                return ['fail' => 'code_verifier não confere.'];
            }
            return ['ok' => $this->issue($db, (int) $row['grant_id'])];
        });
        return $out['ok'] ?? throw new OAuthError('invalid_grant', $out['fail']);
    }

    private function refresh(array $client, array $p): array
    {
        $token = (string) ($p['refresh_token'] ?? '');
        $out = $this->db->transaction(function (Database $db) use ($client, $token): array {
            $row = $db->one(
                "SELECT t.id, t.grant_id, t.used_at, t.expires_at, g.client_ref, g.revoked_at, a.status AS account_status
                   FROM oauth_tokens t JOIN oauth_grants g ON g.id = t.grant_id JOIN accounts a ON a.id = g.account_id
                  WHERE t.token_hash = ? AND t.kind = 'refresh' FOR UPDATE",
                [Secrets::tokenHash($token)],
            );
            if ($row === null || (int) $row['client_ref'] !== $client['id']) {
                return ['fail' => 'Renovação inválida.'];
            }
            if ($row['used_at'] !== null) {
                $this->revokeGrantRow($db, (int) $row['grant_id']);
                return ['fail' => 'Renovação já usada. Conecte de novo.'];
            }
            if ($row['revoked_at'] !== null || $row['account_status'] !== 'active' || strtotime((string) $row['expires_at'] . ' UTC') < time()) {
                return ['fail' => 'Conexão encerrada. Conecte de novo.'];
            }
            $db->run('UPDATE oauth_tokens SET used_at = UTC_TIMESTAMP(6) WHERE id = ?', [(int) $row['id']]);
            // Acessos antigos da mesma conexão deixam de valer.
            $db->run("DELETE FROM oauth_tokens WHERE grant_id = ? AND kind = 'access'", [(int) $row['grant_id']]);
            return ['ok' => $this->issue($db, (int) $row['grant_id'])];
        });
        return $out['ok'] ?? throw new OAuthError('invalid_grant', $out['fail']);
    }

    private function issue(Database $db, int $grantId): array
    {
        $access = 'alat_' . Secrets::token();
        $refresh = 'alrt_' . Secrets::token();
        $db->run(
            "INSERT INTO oauth_tokens (grant_id, kind, token_hash, expires_at) VALUES (?, 'access', ?, UTC_TIMESTAMP(6) + INTERVAL " . $this->accessTtl . ' SECOND)',
            [$grantId, Secrets::tokenHash($access)],
        );
        $db->run(
            "INSERT INTO oauth_tokens (grant_id, kind, token_hash, expires_at) VALUES (?, 'refresh', ?, UTC_TIMESTAMP(6) + INTERVAL " . $this->refreshTtl . ' SECOND)',
            [$grantId, Secrets::tokenHash($refresh)],
        );
        // Limpeza leve: refresh já trocados há mais de um dia e acessos vencidos desta conexão.
        $db->run("DELETE FROM oauth_tokens WHERE grant_id = ? AND ((kind = 'access' AND expires_at < UTC_TIMESTAMP(6)) OR (used_at IS NOT NULL AND used_at < UTC_TIMESTAMP(6) - INTERVAL 1 DAY))", [$grantId]);
        return [
            'access_token' => $access, 'token_type' => 'Bearer', 'expires_in' => $this->accessTtl,
            'refresh_token' => $refresh, 'scope' => self::SCOPE,
        ];
    }

    private function authenticateClient(array $p, ?string $basic): array
    {
        $id = (string) ($p['client_id'] ?? '');
        $secret = isset($p['client_secret']) ? (string) $p['client_secret'] : null;
        if ($basic !== null && str_starts_with(strtolower($basic), 'basic ')) {
            $pair = base64_decode(substr($basic, 6), true);
            if (is_string($pair) && str_contains($pair, ':')) {
                [$bid, $bsecret] = explode(':', $pair, 2);
                $id = rawurldecode($bid);
                $secret = rawurldecode($bsecret);
            }
        }
        $client = $id !== '' ? $this->client($id) : null;
        if ($client === null) {
            throw new OAuthError('invalid_client', 'Aplicativo desconhecido.', 401);
        }
        if ($client['auth_method'] !== 'none') {
            if ($secret === null || $client['secret_hash'] === null || !hash_equals((string) $client['secret_hash'], Secrets::tokenHash($secret))) {
                throw new OAuthError('invalid_client', 'Credenciais do aplicativo inválidas.', 401);
            }
        }
        return $client;
    }

    /** RFC 7009: sempre 200, mesmo para token desconhecido. */
    public function revokeToken(array $p, ?string $basic = null): void
    {
        try {
            $client = $this->authenticateClient($p, $basic);
        } catch (OAuthError) {
            return;
        }
        $row = $this->db->one(
            'SELECT t.grant_id FROM oauth_tokens t JOIN oauth_grants g ON g.id = t.grant_id WHERE t.token_hash = ? AND g.client_ref = ?',
            [Secrets::tokenHash((string) ($p['token'] ?? '')), $client['id']],
        );
        if ($row !== null) {
            $this->db->transaction(fn (Database $db) => $this->revokeGrantRow($db, (int) $row['grant_id']));
        }
    }

    /* ------------------------------------------------------------ recurso */

    /**
     * Valida o Bearer do MCP. Devolve null se ausente, vencido, revogado ou de conta inativa.
     * @return array{account_id:int,grant_id:int,scope:string,client:string}|null
     */
    public function authenticate(?string $authorization): ?array
    {
        if ($authorization === null || !preg_match('/^Bearer\s+([A-Za-z0-9_.~+\/=-]+)$/i', trim($authorization), $m)) {
            return null;
        }
        $row = $this->db->one(
            "SELECT g.id AS grant_id, g.account_id, g.scope, g.last_used_at, c.name AS client
               FROM oauth_tokens t
               JOIN oauth_grants g ON g.id = t.grant_id AND g.revoked_at IS NULL
               JOIN oauth_clients c ON c.id = g.client_ref
               JOIN accounts a ON a.id = g.account_id AND a.status = 'active'
              WHERE t.token_hash = ? AND t.kind = 'access' AND t.expires_at > UTC_TIMESTAMP(6)",
            [Secrets::tokenHash($m[1])],
        );
        if ($row === null) {
            return null;
        }
        if ($row['last_used_at'] === null || strtotime((string) $row['last_used_at'] . ' UTC') < time() - 300) {
            $this->db->run('UPDATE oauth_grants SET last_used_at = UTC_TIMESTAMP(6) WHERE id = ?', [(int) $row['grant_id']]);
        }
        return ['account_id' => (int) $row['account_id'], 'grant_id' => (int) $row['grant_id'], 'scope' => (string) $row['scope'], 'client' => (string) $row['client']];
    }

    /* ------------------------------------------------------------ conexões da pessoa */

    /** @return list<array{id:int,client:string,created_at:string,last_used_at:?string}> */
    public function grantsFor(int $accountId): array
    {
        $rows = $this->db->all(
            "SELECT g.id, c.name AS client, g.created_at, g.last_used_at FROM oauth_grants g JOIN oauth_clients c ON c.id = g.client_ref
              WHERE g.account_id = ? AND g.revoked_at IS NULL
                AND EXISTS (SELECT 1 FROM oauth_tokens t WHERE t.grant_id = g.id AND t.kind = 'refresh' AND t.used_at IS NULL AND t.expires_at > UTC_TIMESTAMP(6))
              ORDER BY COALESCE(g.last_used_at, g.created_at) DESC",
            [$accountId],
        );
        return array_map(static fn ($r) => ['id' => (int) $r['id'], 'client' => (string) $r['client'], 'created_at' => (string) $r['created_at'], 'last_used_at' => $r['last_used_at']], $rows);
    }

    public function revokeGrant(int $accountId, int $grantId): bool
    {
        $own = $this->db->scalar('SELECT 1 FROM oauth_grants WHERE id = ? AND account_id = ? AND revoked_at IS NULL', [$grantId, $accountId]);
        if ($own === null) {
            return false;
        }
        $this->db->transaction(fn (Database $db) => $this->revokeGrantRow($db, $grantId));
        return true;
    }

    public function revokeAllFor(int $accountId): int
    {
        $ids = array_map('intval', array_column($this->db->all('SELECT id FROM oauth_grants WHERE account_id = ? AND revoked_at IS NULL', [$accountId]), 'id'));
        foreach ($ids as $id) {
            $this->db->transaction(fn (Database $db) => $this->revokeGrantRow($db, $id));
        }
        return count($ids);
    }

    private function revokeGrantRow(Database $db, int $grantId): void
    {
        $db->run('UPDATE oauth_grants SET revoked_at = COALESCE(revoked_at, UTC_TIMESTAMP(6)) WHERE id = ?', [$grantId]);
        $db->run('DELETE FROM oauth_tokens WHERE grant_id = ?', [$grantId]);
    }

    /* ------------------------------------------------------------ utilidades */

    public function resourceMatches(string $resource): bool
    {
        $r = rtrim($resource, '/');
        return $r === $this->resource() || $r === $this->issuer;
    }

    /** @return list<string> */
    public static function validRedirectUris(mixed $uris): array
    {
        if (!is_array($uris) || $uris === [] || count($uris) > 10) {
            throw new OAuthError('invalid_redirect_uri', 'Informe de 1 a 10 redirect_uris.');
        }
        $out = [];
        foreach ($uris as $u) {
            if (!is_string($u) || strlen($u) > 1000 || !self::safeRedirect($u)) {
                throw new OAuthError('invalid_redirect_uri', 'redirect_uri inválida: use https, http em localhost ou esquema próprio de aplicativo.');
            }
            $out[] = $u;
        }
        return array_values(array_unique($out));
    }

    private static function safeRedirect(string $u): bool
    {
        if (preg_match('/[\s\x00-\x1f]/', $u) || str_contains($u, '#')) {
            return false;
        }
        $p = parse_url($u);
        if (!is_array($p) || empty($p['scheme'])) {
            return false;
        }
        $scheme = strtolower($p['scheme']);
        if ($scheme === 'https') {
            return !empty($p['host']) && !isset($p['user']) && !isset($p['pass']);
        }
        if ($scheme === 'http') {
            return in_array(strtolower((string) ($p['host'] ?? '')), ['localhost', '127.0.0.1', '[::1]', '::1'], true);
        }
        // Aplicativos nativos (RFC 8252): esquema próprio, nunca os perigosos para o navegador.
        return preg_match('/^[a-z][a-z0-9+.-]*$/', $scheme) === 1
            && !in_array($scheme, ['javascript', 'data', 'vbscript', 'file', 'about', 'blob', 'filesystem'], true);
    }

    /** Comparação exata; em loopback http a porta pode variar (RFC 8252, 7.3). */
    public static function redirectAllowed(string $uri, array $registered): bool
    {
        if ($uri === '') {
            return false;
        }
        if (in_array($uri, $registered, true)) {
            return true;
        }
        $p = parse_url($uri);
        if (!is_array($p) || ($p['scheme'] ?? '') !== 'http' || !in_array($p['host'] ?? '', ['localhost', '127.0.0.1', '[::1]'], true)) {
            return false;
        }
        $strip = static fn (string $u): string => (string) preg_replace('~^(http://(?:localhost|127\.0\.0\.1|\[::1\])):\d+~', '$1', $u);
        foreach ($registered as $r) {
            if ($strip($r) === $strip($uri)) {
                return true;
            }
        }
        return false;
    }

    public static function hostOf(string $url): ?string
    {
        $h = parse_url($url, PHP_URL_HOST);
        return is_string($h) && $h !== '' ? strtolower($h) : null;
    }

    private static function cleanName(mixed $name): ?string
    {
        if (!is_string($name)) {
            return null;
        }
        $n = trim((string) preg_replace('/[\x00-\x1f\x7f]+/u', ' ', $name));
        return $n === '' ? null : mb_substr($n, 0, 80);
    }

    public static function b64url(string $bin): string
    {
        return rtrim(strtr(base64_encode($bin), '+/', '-_'), '=');
    }
}

<?php
declare(strict_types=1);

namespace App\Core;

final class Request
{
    /** @var array<string,string> parâmetros de rota */
    public array $params = [];

    /**
     * @param array<string,mixed> $query
     * @param array<string,mixed> $body
     * @param array<string,string> $headers chaves em minúsculas
     * @param array<string,string> $cookies
     */
    public function __construct(
        public readonly string $method,
        public readonly string $path,
        public readonly array $query = [],
        public readonly array $body = [],
        public readonly array $headers = [],
        public readonly array $cookies = [],
        public readonly string $ip = '0.0.0.0',
        public readonly string $rawBody = '',
    ) {
    }

    public static function fromGlobals(): self
    {
        $headers = [];
        foreach ($_SERVER as $k => $v) {
            if (str_starts_with($k, 'HTTP_')) {
                $headers[strtolower(str_replace('_', '-', substr($k, 5)))] = (string) $v;
            }
        }
        // Apache com mod_php não repassa Authorization em HTTP_*; .htaccess copia para (REDIRECT_)HTTP_AUTHORIZATION.
        if (!isset($headers['authorization'])) {
            $auth = $_SERVER['REDIRECT_HTTP_AUTHORIZATION'] ?? null;
            if ($auth === null && function_exists('getallheaders')) {
                foreach ((array) getallheaders() as $k => $v) {
                    if (strtolower((string) $k) === 'authorization') {
                        $auth = $v;
                    }
                }
            }
            if (is_string($auth) && $auth !== '') {
                $headers['authorization'] = $auth;
            }
        }
        if (isset($_SERVER['CONTENT_TYPE'])) {
            $headers['content-type'] = (string) $_SERVER['CONTENT_TYPE'];
        }
        if (isset($_SERVER['CONTENT_LENGTH'])) {
            $headers['content-length'] = (string) $_SERVER['CONTENT_LENGTH'];
        }
        $path = parse_url((string) ($_SERVER['REQUEST_URI'] ?? '/'), PHP_URL_PATH) ?: '/';
        $raw = (string) file_get_contents('php://input');
        $body = $_POST;
        if ($body === [] && str_contains($headers['content-type'] ?? '', 'application/json') && $raw !== '') {
            $decoded = json_decode($raw, true);
            $body = is_array($decoded) ? $decoded : [];
        }
        return new self(
            strtoupper((string) ($_SERVER['REQUEST_METHOD'] ?? 'GET')),
            '/' . trim(rawurldecode($path), '/'),
            $_GET,
            $body,
            $headers,
            $_COOKIE,
            (string) ($_SERVER['REMOTE_ADDR'] ?? '0.0.0.0'),
            $raw,
        );
    }

    public function input(string $key, mixed $default = null): mixed
    {
        return $this->body[$key] ?? $this->query[$key] ?? $default;
    }

    public function header(string $name): ?string
    {
        return $this->headers[strtolower($name)] ?? null;
    }

    public function param(string $name): ?string
    {
        return $this->params[$name] ?? null;
    }

    public function isMutation(): bool
    {
        return !in_array($this->method, ['GET', 'HEAD', 'OPTIONS'], true);
    }

    public function wantsJson(): bool
    {
        return str_contains($this->header('accept') ?? '', 'application/json')
            || str_starts_with($this->path, '/api/')
            || in_array($this->path, ['/mcp', '/oauth/token', '/oauth/registrar', '/oauth/revogar'], true);
    }

    /** Tela deste site de onde a pessoa veio (caminho e query), ou null. Serve para voltar depois de um erro. */
    public function cameFrom(): ?string
    {
        $p = parse_url($this->header('referer') ?? '');
        if (!is_array($p) || !isset($p['host']) || !str_starts_with($p['path'] ?? '', '/') || str_starts_with($p['path'], '//')) {
            return null;
        }
        $host = $p['host'] . (isset($p['port']) ? ':' . $p['port'] : '');
        if (strcasecmp($host, $this->header('host') ?? '') !== 0 || preg_match('/[\\\\\r\n]/', $p['path'] . ($p['query'] ?? ''))) {
            return null;
        }
        return $p['path'] . (isset($p['query']) ? '?' . $p['query'] : '');
    }

    /** O envio passou do limite do servidor: nesse caso o PHP descarta o corpo inteiro, inclusive o CSRF. */
    public function bodyTooLarge(): bool
    {
        $max = ini_parse_quantity((string) ini_get('post_max_size'));
        return $this->isMutation() && $this->body === [] && $max > 0 && (int) $this->header('content-length') > $max;
    }
}

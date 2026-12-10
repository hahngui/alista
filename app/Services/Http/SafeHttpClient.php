<?php
declare(strict_types=1);

namespace App\Services\Http;

/**
 * Cliente HTTP para páginas e imagens de terceiros (PRD 18.1 e 20.1).
 * - Valida cada URL e cada redirecionamento com UrlGuard e prende a conexão ao IP validado
 *   (CURLOPT_RESOLVE), então o DNS não pode mudar entre a checagem e a conexão.
 * - Sem cookies, sem credenciais, sem JavaScript; limites de tempo, tamanho e redirecionamentos.
 */
class SafeHttpClient
{
    public const string USER_AGENT = 'Mozilla/5.0 (compatible; AListaBot/1.0; +https://alista.com.br/ajuda/importacao)';

    public function __construct(
        private UrlGuard $guard,
        private int $timeoutSeconds = 6,
        private int $maxBytes = 3_000_000,
        private int $maxRedirects = 4,
    ) {
    }

    /**
     * @param list<string> $accept tipos aceitos (prefixos), ex.: ['text/html', 'application/xhtml']
     * @return array{status:int, url:string, contentType:string, body:string}
     */
    public function get(string $url, array $accept = ['text/html', 'application/xhtml+xml'], ?int $maxBytes = null): array
    {
        $maxBytes ??= $this->maxBytes;
        $deadline = microtime(true) + $this->timeoutSeconds;
        for ($hop = 0; $hop <= $this->maxRedirects; $hop++) {
            $p = $this->guard->parse($url);
            $ip = $this->guard->resolve($p['host']);
            $remaining = $deadline - microtime(true);
            if ($remaining <= 0.2) {
                throw new FetchFailed('timeout');
            }
            [$status, $headers, $body] = $this->request($url, $p['host'], $p['port'], $ip, $remaining, $maxBytes);
            if ($status >= 300 && $status < 400 && isset($headers['location'])) {
                $url = self::absolute($url, $headers['location']);
                continue;
            }
            $type = strtolower(trim(explode(';', $headers['content-type'] ?? '')[0]));
            if ($status >= 400) {
                throw new FetchFailed(in_array($status, [401, 403, 429], true) ? 'blocked' : 'http_' . $status, $status);
            }
            $ok = false;
            foreach ($accept as $a) {
                if ($type === '' || str_starts_with($type, $a)) {
                    $ok = true;
                }
            }
            if (!$ok) {
                throw new FetchFailed('content_type');
            }
            return ['status' => $status, 'url' => $url, 'contentType' => $type, 'body' => $body];
        }
        throw new FetchFailed('too_many_redirects');
    }

    /** @return array{0:int,1:array<string,string>,2:string} */
    protected function request(string $url, string $host, int $port, string $ip, float $timeout, int $maxBytes): array
    {
        $headers = [];
        $body = '';
        $tooBig = false;
        $ch = curl_init($url);
        $resolveIp = str_contains($ip, ':') ? '[' . $ip . ']' : $ip;
        curl_setopt_array($ch, [
            CURLOPT_RESOLVE         => [$host . ':' . $port . ':' . $resolveIp],
            CURLOPT_FOLLOWLOCATION  => false,
            CURLOPT_PROTOCOLS       => CURLPROTO_HTTP | CURLPROTO_HTTPS,
            CURLOPT_TIMEOUT_MS      => (int) ($timeout * 1000),
            CURLOPT_CONNECTTIMEOUT_MS => (int) min(3000, $timeout * 1000),
            CURLOPT_USERAGENT       => self::USER_AGENT,
            CURLOPT_HTTPHEADER      => ['Accept: text/html,application/xhtml+xml,image/*;q=0.8,*/*;q=0.5', 'Accept-Language: pt-BR,pt;q=0.9,en;q=0.6'],
            CURLOPT_ENCODING        => '',
            CURLOPT_RETURNTRANSFER  => false,
            CURLOPT_HEADERFUNCTION  => static function ($ch, string $line) use (&$headers): int {
                $parts = explode(':', $line, 2);
                if (count($parts) === 2) {
                    $headers[strtolower(trim($parts[0]))] = trim($parts[1]);
                }
                return strlen($line);
            },
            CURLOPT_WRITEFUNCTION   => static function ($ch, string $chunk) use (&$body, &$tooBig, $maxBytes): int {
                if (strlen($body) + strlen($chunk) > $maxBytes) {
                    $tooBig = true;
                    return 0; // aborta: limite de tamanho descompactado
                }
                $body .= $chunk;
                return strlen($chunk);
            },
        ]);
        $ok = curl_exec($ch);
        $errno = curl_errno($ch);
        $status = (int) curl_getinfo($ch, CURLINFO_RESPONSE_CODE);
        curl_close($ch);
        if ($tooBig) {
            throw new FetchFailed('too_large');
        }
        if ($ok === false) {
            throw new FetchFailed($errno === CURLE_OPERATION_TIMEDOUT ? 'timeout' : 'network');
        }
        return [$status, $headers, $body];
    }

    public static function absolute(string $base, string $rel): string
    {
        $rel = trim($rel);
        if ($rel === '') {
            return $base;
        }
        if (preg_match('#^[a-z][a-z0-9+.-]*:#i', $rel)) {
            return $rel;
        }
        $b = parse_url($base);
        $scheme = $b['scheme'] ?? 'https';
        $hostPart = $scheme . '://' . ($b['host'] ?? '') . (isset($b['port']) ? ':' . $b['port'] : '');
        if (str_starts_with($rel, '//')) {
            return $scheme . ':' . $rel;
        }
        if (str_starts_with($rel, '/')) {
            return $hostPart . $rel;
        }
        if (str_starts_with($rel, '?')) {
            return $hostPart . ($b['path'] ?? '/') . $rel;
        }
        if (str_starts_with($rel, '#')) {
            return explode('#', $base)[0] . $rel;
        }
        $dir = preg_replace('#/[^/]*$#', '/', $b['path'] ?? '/');
        $path = $dir . $rel;
        $segments = [];
        foreach (explode('/', $path) as $seg) {
            if ($seg === '..') {
                array_pop($segments);
            } elseif ($seg !== '.') {
                $segments[] = $seg;
            }
        }
        return $hostPart . implode('/', $segments);
    }
}

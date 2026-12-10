<?php
declare(strict_types=1);

namespace App\Services\Http;

/**
 * Validação de URLs antes de qualquer acesso externo (PRD 20.1, OWASP SSRF).
 * Bloqueia esquemas não HTTP(S), credenciais embutidas, portas não autorizadas,
 * nomes locais e qualquer IP interno, loopback, link-local, reservado ou do próprio servidor.
 * Cada redirecionamento passa de novo por aqui; a conexão é presa ao IP validado.
 */
final class UrlGuard
{
    private const array ALLOWED_PORTS = [80, 443];

    /** @param list<string> $ownHosts hosts do próprio serviço (nunca acessados) */
    public function __construct(private array $ownHosts = [], private ?\Closure $resolver = null)
    {
    }

    /** Normaliza e valida a forma da URL, sem DNS. Lança BlockedUrl. */
    public function parse(string $url): array
    {
        $url = trim($url);
        if ($url === '' || strlen($url) > 2048 || preg_match('/[\x00-\x20\x7f]/', $url)) {
            throw new BlockedUrl('invalid_url');
        }
        $p = parse_url($url);
        if ($p === false || empty($p['scheme']) || empty($p['host'])) {
            throw new BlockedUrl('invalid_url');
        }
        $scheme = strtolower($p['scheme']);
        if (!in_array($scheme, ['http', 'https'], true)) {
            throw new BlockedUrl('scheme');
        }
        if (isset($p['user']) || isset($p['pass'])) {
            throw new BlockedUrl('credentials');
        }
        $port = isset($p['port']) ? (int) $p['port'] : ($scheme === 'https' ? 443 : 80);
        if (!in_array($port, self::ALLOWED_PORTS, true)) {
            throw new BlockedUrl('port');
        }
        $host = strtolower(rtrim($p['host'], '.'));
        if (str_starts_with($host, '[')) {
            $host = trim($host, '[]');
        }
        if (function_exists('idn_to_ascii') && preg_match('/[^\x20-\x7e]/', $host)) {
            $ascii = idn_to_ascii($host, IDNA_DEFAULT, INTL_IDNA_VARIANT_UTS46);
            if ($ascii === false) {
                throw new BlockedUrl('invalid_url');
            }
            $host = $ascii;
        }
        if ($host === 'localhost' || str_ends_with($host, '.localhost') || str_ends_with($host, '.local')
            || str_ends_with($host, '.internal') || str_ends_with($host, '.lan') || in_array($host, $this->ownHosts, true)) {
            throw new BlockedUrl('internal');
        }
        if (filter_var($host, FILTER_VALIDATE_IP)) {
            if (!self::isPublicIp($host)) {
                throw new BlockedUrl('internal');
            }
        } elseif (!str_contains($host, '.') || !preg_match('/^[a-z0-9.-]+$/', $host)) {
            throw new BlockedUrl('internal');
        }
        return ['scheme' => $scheme, 'host' => $host, 'port' => $port, 'url' => $url];
    }

    /**
     * Resolve o host e devolve um IP público para prender a conexão.
     * Qualquer endereço interno na resposta bloqueia (proteção contra DNS rebinding).
     */
    public function resolve(string $host): string
    {
        if (filter_var($host, FILTER_VALIDATE_IP)) {
            return $host;
        }
        $ips = $this->resolver ? ($this->resolver)($host) : self::dns($host);
        if ($ips === []) {
            throw new BlockedUrl('dns');
        }
        foreach ($ips as $ip) {
            if (!self::isPublicIp($ip)) {
                throw new BlockedUrl('internal');
            }
        }
        return $ips[0];
    }

    /** @return list<string> */
    private static function dns(string $host): array
    {
        $out = [];
        $records = @dns_get_record($host, DNS_A | DNS_AAAA) ?: [];
        foreach ($records as $r) {
            if (isset($r['ip'])) {
                $out[] = $r['ip'];
            } elseif (isset($r['ipv6'])) {
                $out[] = $r['ipv6'];
            }
        }
        if ($out === []) {
            $v4 = @gethostbynamel($host);
            $out = $v4 ?: [];
        }
        return array_values(array_unique($out));
    }

    public static function isPublicIp(string $ip): bool
    {
        if (!filter_var($ip, FILTER_VALIDATE_IP)) {
            return false;
        }
        // IPv4 mapeado em IPv6 (::ffff:10.0.0.1) vira IPv4.
        if (preg_match('/^::ffff:(\d+\.\d+\.\d+\.\d+)$/i', $ip, $m)) {
            $ip = $m[1];
        }
        if (!filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE)) {
            return false;
        }
        if (filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_IPV4)) {
            $n = ip2long($ip);
            $blocked = [
                ['0.0.0.0', 8], ['10.0.0.0', 8], ['100.64.0.0', 10], ['127.0.0.0', 8], ['169.254.0.0', 16],
                ['172.16.0.0', 12], ['192.0.0.0', 24], ['192.0.2.0', 24], ['192.168.0.0', 16], ['198.18.0.0', 15],
                ['198.51.100.0', 24], ['203.0.113.0', 24], ['224.0.0.0', 4], ['240.0.0.0', 4],
            ];
            foreach ($blocked as [$net, $bits]) {
                $mask = -1 << (32 - $bits);
                if (($n & $mask) === (ip2long($net) & $mask)) {
                    return false;
                }
            }
            return true;
        }
        $lower = strtolower($ip);
        if (str_starts_with($lower, '::')) {
            return false; // não especificado, loopback, compatível com IPv4
        }
        foreach (['fc', 'fd', 'fe8', 'fe9', 'fea', 'feb', 'ff', '64:ff9b:', '2001:db8:', '2002:'] as $prefix) {
            if (str_starts_with($lower, $prefix)) {
                return false;
            }
        }
        return true;
    }
}

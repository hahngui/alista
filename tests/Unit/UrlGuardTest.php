<?php
declare(strict_types=1);

namespace Tests\Unit;

use App\Services\Http\BlockedUrl;
use App\Services\Http\UrlGuard;
use Tests\TestCase;

/** PRD 20.1; CA-22, CA-23. */
final class UrlGuardTest extends TestCase
{
    private function guard(array $dns = []): UrlGuard
    {
        return new UrlGuard(['alista.com.br'], static fn (string $h) => $dns[$h] ?? ['93.184.216.34']);
    }

    public function testBlocksBadShapes(): void
    {
        $g = $this->guard();
        foreach ([
            'ftp://exemplo.com/a', 'file:///etc/passwd', 'javascript:alert(1)', 'http://user:pw@exemplo.com/',
            'http://exemplo.com:8080/', 'http://localhost/', 'http://127.0.0.1/', 'http://10.1.2.3/', 'http://[::1]/',
            'http://169.254.169.254/latest/meta-data', 'http://192.168.0.1/', 'http://intranet/', 'https://alista.com.br/x',
            'http://0x7f000001/', 'http://[::ffff:10.0.0.1]/', 'gopher://x.com',
        ] as $u) {
            $this->assertThrows(BlockedUrl::class, static fn () => $g->parse($u), $u);
        }
        $ok = $g->parse('https://www.loja.com.br/p/1?cor=azul');
        $this->assertSame('www.loja.com.br', $ok['host']);
    }

    public function testDnsRebindingToPrivateIsBlocked(): void
    {
        $g = $this->guard(['rebind.test' => ['93.184.216.34', '10.0.0.5'], 'meta.test' => ['169.254.169.254']]);
        $this->assertThrows(BlockedUrl::class, static fn () => $g->resolve('rebind.test'));
        $this->assertThrows(BlockedUrl::class, static fn () => $g->resolve('meta.test'));
        $this->assertSame('93.184.216.34', $g->resolve('ok.test'));
    }

    public function testPublicIpRules(): void
    {
        $this->assertTrue(UrlGuard::isPublicIp('8.8.8.8'));
        $this->assertTrue(UrlGuard::isPublicIp('2606:4700::1111'));
        foreach (['100.64.1.1', '0.0.0.0', '::', 'fd00::1', 'fe80::1', '224.0.0.1', '::ffff:127.0.0.1'] as $ip) {
            $this->assertFalse(UrlGuard::isPublicIp($ip), $ip);
        }
    }
}

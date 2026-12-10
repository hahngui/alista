<?php
declare(strict_types=1);

namespace Tests\Unit;

use App\Core\HttpException;
use App\Core\Router;
use Tests\TestCase;

final class RouterTest extends TestCase
{
    public function testMatchesParamsAndMethods(): void
    {
        $r = (new Router())->get('/', 'home')->get('/desejos/{id:\d+}', 'show')->post('/desejos', 'store');
        $this->assertSame(['home', []], $r->match('GET', '/'));
        $this->assertSame(['show', ['id' => '42']], $r->match('GET', '/desejos/42'));
        $this->assertSame(['show', ['id' => '42']], $r->match('HEAD', '/desejos/42'));
        $this->assertSame(['store', []], $r->match('POST', '/desejos'));
    }

    public function testNotFoundAndMethodNotAllowed(): void
    {
        $r = (new Router())->get('/desejos/{id:\d+}', 'show');
        $this->assertSame(404, $this->assertThrows(HttpException::class, fn () => $r->match('GET', '/desejos/abc'))->status);
        $this->assertSame(405, $this->assertThrows(HttpException::class, fn () => $r->match('DELETE', '/desejos/1'))->status);
    }
}

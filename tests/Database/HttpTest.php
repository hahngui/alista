<?php
declare(strict_types=1);

namespace Tests\Database;

use App\Core\App;
use App\Core\Request;
use Tests\DatabaseTestCase;

/** Pilha HTTP completa contra o banco de testes. */
final class HttpTest extends DatabaseTestCase
{
    private function app(): App
    {
        $app = App::boot(self::testConfig());
        $app->c->instance(\App\Core\Database::class, $this->database);
        return $app;
    }

    public function testLandingRendersWithDesignSystem(): void
    {
        $res = $this->app()->handle(new Request('GET', '/'));
        $this->assertSame(200, $res->status);
        $this->assertContains('/alista/tokens.css', $res->body);
        $this->assertContains('al-hero', $res->body);
        $this->assertSame('private, no-store', $res->headers['Cache-Control']);
        $this->assertSame('nosniff', $res->headers['X-Content-Type-Options']);
    }

    public function testHealthDoesNotExposeVersions(): void
    {
        $res = $this->app()->handle(new Request('GET', '/saude'));
        $this->assertSame(200, $res->status);
        $this->assertSame('{"status":"ok"}', $res->body);
    }

    public function testDiagnosticsRequiresToken(): void
    {
        $res = $this->app()->handle(new Request('GET', '/_diag'));
        $this->assertSame(404, $res->status);
    }

    public function testUnknownRouteIs404(): void
    {
        $res = $this->app()->handle(new Request('GET', '/nao-existe'));
        $this->assertSame(404, $res->status);
        $this->assertContains('Página não encontrada', $res->body);
    }

    public function testMutationWithoutCsrfIsRejected(): void
    {
        $app = $this->app();
        $res = $app->handle(new Request('POST', '/'));
        // A rota / só aceita GET: 405 vem antes. Uma rota POST qualquer exige CSRF:
        $this->assertSame(405, $res->status);
        $ref = new \ReflectionProperty($app, 'router');
        $ref->getValue($app)->post('/teste-csrf', static fn () => 'ok');
        $this->assertSame(419, $app->handle(new Request('POST', '/teste-csrf'))->status);
        $token = $app->c->get(\App\Core\Session::class)->csrfToken();
        $this->assertSame(200, $app->handle(new Request('POST', '/teste-csrf', body: ['_csrf' => $token]))->status);
    }

    public function testIncompatibleSchemaShowsMaintenance(): void
    {
        $this->database->run("UPDATE schema_migrations SET finished_at = NULL WHERE version = (SELECT v FROM (SELECT MAX(version) v FROM schema_migrations) x)");
        try {
            $res = $this->app()->handle(new Request('GET', '/'));
            $this->assertSame(503, $res->status);
            $this->assertContains('manutenção', $res->body);
            $this->assertSame(503, $this->app()->handle(new Request('GET', '/saude'))->status);
        } finally {
            $this->database->run('UPDATE schema_migrations SET finished_at = UTC_TIMESTAMP(6) WHERE finished_at IS NULL');
        }
    }
}

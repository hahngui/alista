<?php
declare(strict_types=1);

namespace Tests\Database;

use App\Core\App;
use App\Core\Database;
use App\Core\Request;
use App\Core\Response;
use Tests\DatabaseTestCase;
use Tests\Support\Browser;

/** Páginas de erro: dizem o que houve e sempre deixam um próximo passo. */
final class ErrorPagesTest extends DatabaseTestCase
{
    public function setUp(): void
    {
        parent::setUp();
        $_SESSION = [];
    }

    private function send(string $method, string $path, array $query = [], array $body = [], array $headers = []): Response
    {
        $app = App::boot(self::testConfig());
        $app->c->instance(Database::class, $this->database);
        return $app->handle(new Request($method, $path, $query, $body, $headers + ['host' => 'alista.test'], [], '203.0.113.9', ''));
    }

    public function testNotFoundHasHeadingAndWayOut(): void
    {
        $r = $this->send('GET', '/nao-existe', [], [], ['referer' => 'https://alista.test/ajuda?x=1']);
        $this->assertSame(404, $r->status);
        $this->assertContains('<h1', $r->body);
        $this->assertContains('href="/ajuda?x=1"', $r->body);
        $this->assertContains('Ir para o início', $r->body);
        $this->assertContains('noindex', $r->body);
        // De outro site não há para onde voltar.
        $out = $this->send('GET', '/nao-existe', [], [], ['referer' => 'https://outro.test/ajuda'])->body;
        $this->assertNotContains('Voltar para a tela', $out);
        $this->assertNotContains('outro.test', $out);
    }

    public function testExpiredFormGoesBackToTheSameScreen(): void
    {
        $r = $this->send('POST', '/avisos/preferencias', [], ['_csrf' => 'velho'], ['referer' => 'https://alista.test/avisos/preferencias?volta=%2Fminha-lista']);
        $this->assertSame(419, $r->status);
        $this->assertContains('href="/avisos/preferencias?volta=%2Fminha-lista"', $r->body);
    }

    public function testLoggedOutPostReturnsToTheScreenAfterLogin(): void
    {
        $b = new Browser($this->database);
        $r = $b->request('POST', '/avisos/lidos', [], ['host' => 'alista.test', 'referer' => 'https://alista.test/avisos']);
        $this->assertContains('/entrar', $r->headers['Location'] ?? '');
        $this->assertContains(rawurlencode('/avisos'), $r->headers['Location'] ?? '');
    }

    public function testBodyOverTheLimitSaysFileIsTooLarge(): void
    {
        $r = $this->send('POST', '/minha-lista/manual', [], [], ['content-length' => (string) (ini_parse_quantity((string) ini_get('post_max_size')) + 1)]);
        $this->assertSame(413, $r->status);
        $this->assertContains('foto menor', $r->body);
    }

    public function testListWhereTextIsExpectedIsABadRequest(): void
    {
        $this->makeAccount('Ana');
        $b = new Browser($this->database);
        $b->login('ana@exemplo.test');
        $this->assertSame(400, $b->get('/minha-lista?q[]=x')->status);
    }

    public function testServerFailureShowsReferenceAndRetry(): void
    {
        $this->makeAccount('Ana');
        $b = new Browser($this->database);
        $b->login('ana@exemplo.test');
        $this->database->run('RENAME TABLE occasions TO occasions_fora');
        try {
            $r = $b->get('/ocasioes');
        } finally {
            $this->database->run('RENAME TABLE occasions_fora TO occasions');
        }
        $this->assertSame(500, $r->status);
        $this->assertTrue(preg_match('/informe o código <strong>[0-9A-F]{6}</', $r->body) === 1);
        $this->assertContains('Tentar de novo', $r->body);
        $this->assertNotContains('occasions', $r->body);
    }

    public function testAssistantEndpointsAnswerInJson(): void
    {
        $r = $this->send('DELETE', '/oauth/token');
        $this->assertContains('application/json', $r->headers['Content-Type'] ?? '');
    }
}

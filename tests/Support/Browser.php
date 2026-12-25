<?php
declare(strict_types=1);

namespace Tests\Support;

use App\Core\App;
use App\Core\Database;
use App\Core\Request;
use App\Core\Response;
use App\Core\Session;
use App\Services\Mail\Mailer;
use App\Services\Mail\MemoryMailer;
use Tests\DatabaseTestCase;

/**
 * Navegador de teste para a pilha HTTP: guarda a sessão (global $_SESSION no CLI),
 * injeta CSRF e lê os e-mails enviados. Use com DatabaseTestCase.
 */
final class Browser
{
    public App $app;
    public MemoryMailer $mail;
    /** Configuração alternativa para as próximas requisições (por exemplo, operadores do painel). */
    public ?\App\Core\Config $config = null;
    /** @var array<string,mixed> */
    private array $session = [];
    /** @var array<string,string> pote de cookies persistentes (ex.: o "lembrar" da entrada) */
    public array $cookies = [];

    public function __construct(Database $db, ?MemoryMailer $mail = null, public string $ip = '203.0.113.10')
    {
        $this->mail = $mail ?? new MemoryMailer();
        $this->app = $this->boot($db);
    }

    private function boot(Database $db): App
    {
        $app = App::boot($this->config ?? DatabaseTestCase::testConfig());
        $app->c->instance(Database::class, $db);
        $app->c->instance(Mailer::class, $this->mail);
        return $app;
    }

    /** Cada requisição usa um App novo (como no servidor) e a sessão deste navegador. */
    public function request(string $method, string $path, array $body = [], array $headers = []): Response
    {
        $db = $this->app->c->get(Database::class);
        $this->app = $this->boot($db);
        $_SESSION = $this->session;
        $query = [];
        if (str_contains($path, '?')) {
            [$path, $qs] = explode('?', $path, 2);
            parse_str($qs, $query);
        }
        if ($method === 'POST' && $path === '/entrar' && !array_key_exists('selo', $body)) {
            $body += self::proof($this->app->c->get(\App\Services\BotGuard::class)->issue(time() - 5));
        }
        if ($method !== 'GET') {
            $body += ['_csrf' => $this->app->c->get(Session::class)->csrfToken()];
        }
        $res = $this->app->handle(new Request($method, $path, $query, $body, $headers + ['user-agent' => 'Mozilla/5.0 (iPhone) Safari/604.1'], $this->cookies, $this->ip));
        $this->session = $_SESSION;
        foreach ($res->cookies as $name => $c) {
            if ($c['maxAge'] > 0) {
                $this->cookies[$name] = $c['value'];
            } else {
                unset($this->cookies[$name]);
            }
        }
        return $res;
    }

    /** O que public/entrar.js faz no navegador. @return array{selo:string,prova:string} */
    public static function proof(string $seal): array
    {
        for ($n = 0; !\App\Services\BotGuard::proves($seal, (string) $n); $n++);
        return ['selo' => $seal, 'prova' => (string) $n];
    }

    public function get(string $path): Response
    {
        return $this->request('GET', $path);
    }

    public function post(string $path, array $body = []): Response
    {
        return $this->request('POST', $path, $body);
    }

    /** Último código de 6 dígitos enviado para o e-mail. */
    public function lastCode(string $to): string
    {
        for ($i = count($this->mail->sent) - 1; $i >= 0; $i--) {
            $m = $this->mail->sent[$i];
            if ($m['to'] === $to && preg_match('/\b(\d{6})\b/', $m['text'], $mm)) {
                return $mm[1];
            }
        }
        throw new \RuntimeException("Nenhum código enviado para $to");
    }

    /** Fluxo completo de entrada por código; cria a conta com o nome se for nova. */
    public function login(string $email, string $name = 'Pessoa Teste'): Response
    {
        $this->post('/entrar', ['email' => $email]);
        $res = $this->post('/entrar/codigo', ['code' => $this->lastCode($email)]);
        if (($res->headers['Location'] ?? '') === '/entrar/nome') {
            $res = $this->post('/entrar/nome', ['name' => $name]);
        }
        return $res;
    }

    /** Simula o celular descartando a sessão (navegador fechado, arquivo apagado): ficam só os cookies persistentes. */
    public function loseSession(): void
    {
        $this->session = [];
    }

    /** @return array<string,mixed> */
    public function sessionData(): array
    {
        return $this->session;
    }
}

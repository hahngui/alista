<?php
declare(strict_types=1);

namespace Tests\Database;

use App\Core\App;
use App\Core\Database;
use App\Core\Request;
use App\Core\Response;
use App\Services\Http\SafeHttpClient;
use App\Services\Http\UrlGuard;
use App\Services\Mcp\OAuthServer;
use Tests\DatabaseTestCase;
use Tests\Support\Browser;

/** MCP + OAuth: fluxo de conexão, protocolo nas duas eras e a regra de que o dono nunca vê reservas. */
final class McpTest extends DatabaseTestCase
{
    private const string REDIRECT = 'https://chatgpt.com/connector_platform_oauth_redirect';
    private ?SafeHttpClient $http = null;

    public function setUp(): void
    {
        parent::setUp();
        $_SESSION = [];
    }

    /* ------------------------------------------------------------ apoio */

    private function app(): App
    {
        $app = App::boot(self::testConfig());
        $app->c->instance(Database::class, $this->database);
        if ($this->http !== null) {
            $app->c->instance(SafeHttpClient::class, $this->http);
        }
        return $app;
    }

    /** Requisição sem navegador (cliente do assistente). */
    private function call(string $method, string $path, array $body = [], array $headers = [], string $raw = ''): Response
    {
        $_SESSION = [];
        return $this->app()->handle(new Request($method, $path, [], $body, $headers, [], '203.0.113.9', $raw));
    }

    private function json(Response $r): array
    {
        return (array) json_decode($r->body, true);
    }

    private static function query(string $url): array
    {
        parse_str((string) parse_url($url, PHP_URL_QUERY), $q);
        return $q;
    }

    private function register(): string
    {
        $raw = json_encode(['client_name' => 'ChatGPT', 'redirect_uris' => [self::REDIRECT], 'token_endpoint_auth_method' => 'none']);
        $res = $this->call('POST', '/oauth/registrar', (array) json_decode($raw, true), ['content-type' => 'application/json'], $raw);
        $this->assertSame(201, $res->status, $res->body);
        return (string) $this->json($res)['client_id'];
    }

    /**
     * Conecta a conta logada no navegador e devolve os tokens.
     * @return array{access_token:string,refresh_token:string,client_id:string}
     */
    private function connect(Browser $b, ?string $clientId = null): array
    {
        $clientId ??= $this->register();
        $verifier = str_repeat('v', 20) . bin2hex(random_bytes(16));
        $params = [
            'response_type' => 'code', 'client_id' => $clientId, 'redirect_uri' => self::REDIRECT, 'state' => 'xyz',
            'code_challenge' => OAuthServer::b64url(hash('sha256', $verifier, true)), 'code_challenge_method' => 'S256',
            'scope' => 'alista', 'resource' => 'https://alista.test/mcp',
        ];
        $page = $b->get('/oauth/autorizar?' . http_build_query($params));
        $this->assertSame(200, $page->status, $page->body);
        $this->assertContains('Deixar ChatGPT usar sua lista?', $page->body);
        $this->assertContains("form-action 'self' https://chatgpt.com", $page->headers['Content-Security-Policy']);
        $res = $b->post('/oauth/autorizar', $params + ['decisao' => 'permitir']);
        $this->assertSame(302, $res->status);
        $loc = $res->headers['Location'];
        $this->assertTrue(str_starts_with($loc, self::REDIRECT . '?'));
        $q = self::query($loc);
        $this->assertSame('xyz', $q['state']);
        $this->assertSame('https://alista.test', $q['iss']);

        $tok = $this->call('POST', '/oauth/token', [
            'grant_type' => 'authorization_code', 'code' => $q['code'], 'redirect_uri' => self::REDIRECT,
            'client_id' => $clientId, 'code_verifier' => $verifier, 'resource' => 'https://alista.test/mcp',
        ]);
        $this->assertSame(200, $tok->status, $tok->body);
        $t = $this->json($tok);
        $this->assertSame('Bearer', $t['token_type']);
        // Reusar o código falha e derruba a conexão.
        $again = $this->call('POST', '/oauth/token', ['grant_type' => 'authorization_code', 'code' => $q['code'], 'client_id' => $clientId, 'code_verifier' => $verifier]);
        $this->assertSame(400, $again->status);
        $this->assertSame('invalid_grant', $this->json($again)['error']);
        $this->assertSame(401, $this->mcp($t['access_token'], 'tools/list')->status);

        // Conecta de novo (código novo) para seguir o teste.
        $b->get('/oauth/autorizar?' . http_build_query($params));
        $q = self::query($b->post('/oauth/autorizar', $params + ['decisao' => 'permitir'])->headers['Location']);
        $t = $this->json($this->call('POST', '/oauth/token', ['grant_type' => 'authorization_code', 'code' => $q['code'], 'client_id' => $clientId, 'code_verifier' => $verifier, 'redirect_uri' => self::REDIRECT]));
        return $t + ['client_id' => $clientId];
    }

    /** Pedido MCP na versão 2025-06-18 (com initialize antes, como os clientes atuais). */
    private function mcp(string $token, string $method, array $params = [], string $version = '2025-06-18', array $extraHeaders = []): Response
    {
        $msg = ['jsonrpc' => '2.0', 'id' => 7, 'method' => $method] + ($params !== [] ? ['params' => $params] : []);
        $raw = json_encode($msg);
        $headers = ['content-type' => 'application/json', 'accept' => 'application/json, text/event-stream', 'authorization' => 'Bearer ' . $token];
        if ($version !== '') {
            $headers['mcp-protocol-version'] = $version;
        }
        return $this->call('POST', '/mcp', [], $extraHeaders + $headers, $raw);
    }

    private function tool(string $token, string $name, array $args = []): array
    {
        $res = $this->mcp($token, 'tools/call', ['name' => $name, 'arguments' => (object) $args]);
        $this->assertSame(200, $res->status, $res->body);
        return $this->json($res)['result'];
    }

    /** Ana e Bia no mesmo grupo; Ana tem um desejo publicado. @return array{0:int,1:int,2:int,3:int} */
    private function family(): array
    {
        $ana = $this->makeAccount('Ana');
        $bia = $this->makeAccount('Bia');
        $group = $this->makeGroup($ana, [$bia]);
        foreach ([$ana, $bia] as $a) {
            $this->database->run('INSERT INTO group_profiles (group_id, profile_id, added_by) VALUES (?, ?, ?)', [$group, $this->personalProfile($a), $a]);
        }
        $wish = $this->database->insert(
            "INSERT INTO wishes (profile_id, author_account_id, type, status, title, quantity_requested) VALUES (?, ?, 'product', 'active', 'Livro de receitas', 1)",
            [$this->personalProfile($ana), $ana],
        );
        $this->database->run('INSERT INTO wish_units (wish_id, seq) VALUES (?, 1)', [$wish]);
        $this->shareWish($wish, $group, $ana);
        return [$ana, $bia, $group, $wish];
    }

    /* ------------------------------------------------------------ testes */

    public function testMetadataAndChallenge(): void
    {
        $prm = $this->json($this->call('GET', '/.well-known/oauth-protected-resource/mcp'));
        $this->assertSame('https://alista.test/mcp', $prm['resource']);
        $this->assertSame(['https://alista.test'], $prm['authorization_servers']);
        $as = $this->json($this->call('GET', '/.well-known/oauth-authorization-server'));
        $this->assertSame('https://alista.test', $as['issuer']);
        $this->assertSame(['S256'], $as['code_challenge_methods_supported']);
        $this->assertTrue($as['authorization_response_iss_parameter_supported']);
        $this->assertTrue($as['client_id_metadata_document_supported']);

        $res = $this->mcp('', 'initialize', ['protocolVersion' => '2025-06-18']);
        $this->assertSame(401, $res->status);
        $this->assertContains('resource_metadata="https://alista.test/.well-known/oauth-protected-resource/mcp"', $res->headers['WWW-Authenticate']);
        $this->assertSame('*', $res->headers['Access-Control-Allow-Origin']);
        $this->assertTrue(!isset($res->headers['Set-Cookie']));

        $this->assertSame(405, $this->call('GET', '/mcp')->status);
        $this->assertSame(204, $this->call('OPTIONS', '/mcp')->status);
        // Origem de navegador desconhecida é recusada antes de olhar o token.
        $this->assertSame(403, $this->mcp('x', 'tools/list', [], '2025-06-18', ['origin' => 'https://malicioso.example'])->status);
    }

    public function testRegistrationRejectsBadRedirects(): void
    {
        foreach (['javascript:alert(1)', 'http://exemplo.com/cb', 'https://x.com/cb#frag'] as $bad) {
            $raw = json_encode(['client_name' => 'X', 'redirect_uris' => [$bad]]);
            $res = $this->call('POST', '/oauth/registrar', (array) json_decode($raw, true), [], $raw);
            $this->assertSame(400, $res->status, $bad);
            $this->assertSame('invalid_redirect_uri', $this->json($res)['error']);
        }
        // Loopback http e esquema de app nativo valem.
        $raw = json_encode(['client_name' => 'Local', 'redirect_uris' => ['http://127.0.0.1:33418/callback', 'cursor://anysphere/mcp/auth']]);
        $this->assertSame(201, $this->call('POST', '/oauth/registrar', (array) json_decode($raw, true), [], $raw)->status);
    }

    public function testAuthorizeRequiresLoginAndValidClient(): void
    {
        $this->makeAccount('Ana');
        $client = $this->register();
        $b = new Browser($this->database);
        $params = ['response_type' => 'code', 'client_id' => $client, 'redirect_uri' => self::REDIRECT, 'state' => 's',
            'code_challenge' => OAuthServer::b64url(hash('sha256', str_repeat('a', 43), true)), 'code_challenge_method' => 'S256'];
        $res = $b->get('/oauth/autorizar?' . http_build_query($params));
        $this->assertSame(303, $res->status);
        $this->assertTrue(str_starts_with($res->headers['Location'], '/entrar?volta=%2Foauth%2Fautorizar%3F'));

        // Depois de entrar, volta para a autorização.
        $b->get($res->headers['Location']);
        $login = $b->login('ana@exemplo.test');
        $this->assertTrue(str_starts_with($login->headers['Location'] ?? '', '/oauth/autorizar?'));

        // redirect_uri diferente do registrado: erro na tela, sem redirecionar.
        $bad = $b->get('/oauth/autorizar?' . http_build_query(['redirect_uri' => 'https://atacante.example/cb'] + $params));
        $this->assertSame(400, $bad->status);
        $this->assertTrue(!isset($bad->headers['Location']));
        // Sem PKCE: volta ao app com erro e iss.
        $nopkce = $b->get('/oauth/autorizar?' . http_build_query(['code_challenge_method' => 'plain'] + $params));
        $q = self::query($nopkce->headers['Location']);
        $this->assertSame('invalid_request', $q['error']);
        $this->assertSame('https://alista.test', $q['iss']);
        // Recusar devolve access_denied.
        $deny = $b->post('/oauth/autorizar', $params + ['decisao' => 'negar']);
        $this->assertSame('access_denied', self::query($deny->headers['Location'])['error']);
    }

    public function testLegacyAndModernProtocol(): void
    {
        $this->makeAccount('Ana');
        $b = new Browser($this->database);
        $b->login('ana@exemplo.test');
        $t = $this->connect($b)['access_token'];

        $init = $this->json($this->mcp($t, 'initialize', ['protocolVersion' => '2025-06-18', 'capabilities' => new \stdClass(), 'clientInfo' => ['name' => 't', 'version' => '1']], ''));
        $this->assertSame('2025-06-18', $init['result']['protocolVersion']);
        $this->assertSame('a-lista', $init['result']['serverInfo']['name']);
        $note = $this->call('POST', '/mcp', [], ['authorization' => 'Bearer ' . $t], json_encode(['jsonrpc' => '2.0', 'method' => 'notifications/initialized']));
        $this->assertSame(202, $note->status);
        $this->assertSame('', $note->body);
        $tools = $this->json($this->mcp($t, 'tools/list'))['result']['tools'];
        $this->assertSame(['ver_minha_lista', 'adicionar_desejo', 'ver_familia', 'ver_lista_de', 'reservar_presente', 'ver_minhas_reservas', 'atualizar_reserva'], array_column($tools, 'name'));
        $this->assertTrue($tools[0]['annotations']['readOnlyHint']);

        // 2026-07-28: sem initialize, versão no _meta e cabeçalhos conferidos.
        $meta = ['_meta' => ['io.modelcontextprotocol/protocolVersion' => '2026-07-28', 'io.modelcontextprotocol/clientCapabilities' => new \stdClass()]];
        $disc = $this->mcp($t, 'server/discover', $meta, '2026-07-28', ['mcp-method' => 'server/discover']);
        $this->assertSame(200, $disc->status, $disc->body);
        $d = $this->json($disc)['result'];
        $this->assertSame('complete', $d['resultType']);
        $this->assertTrue(in_array('2026-07-28', $d['supportedVersions'], true) && in_array('2025-06-18', $d['supportedVersions'], true));
        $this->assertSame('a-lista', $d['_meta']['io.modelcontextprotocol/serverInfo']['name']);

        $call = ['name' => 'ver_familia', 'arguments' => new \stdClass()] + $meta;
        $ok = $this->mcp($t, 'tools/call', $call, '2026-07-28', ['mcp-method' => 'tools/call', 'mcp-name' => '=?base64?' . base64_encode('ver_familia') . '?=']);
        $this->assertSame(200, $ok->status, $ok->body);
        $this->assertSame('Ana', $this->json($ok)['result']['structuredContent']['voce']['nome']);
        $mismatch = $this->mcp($t, 'tools/call', $call, '2026-07-28', ['mcp-method' => 'tools/call', 'mcp-name' => 'outra']);
        $this->assertSame(400, $mismatch->status);
        $this->assertSame(-32020, $this->json($mismatch)['error']['code']);
        $future = $this->mcp($t, 'tools/list', ['_meta' => ['io.modelcontextprotocol/protocolVersion' => '2099-01-01']], '2099-01-01', ['mcp-method' => 'tools/list']);
        $this->assertSame(400, $future->status);
        $this->assertSame(-32022, $this->json($future)['error']['code']);
        $unknown = $this->mcp($t, 'nada/aqui', $meta, '2026-07-28', ['mcp-method' => 'nada/aqui']);
        $this->assertSame(404, $unknown->status);
        $this->assertSame(-32601, $this->json($unknown)['error']['code']);
    }

    public function testOwnerNeverSeesReservationsThroughMcp(): void
    {
        [$ana, $bia, $group, $wish] = $this->family();
        $a = new Browser($this->database);
        $a->login('ana@exemplo.test');
        $ta = $this->connect($a)['access_token'];
        $b = new Browser($this->database, $a->mail, '198.51.100.20');
        $b->login('bia@exemplo.test');
        $tb = $this->connect($b)['access_token'];

        $before = $this->tool($ta, 'ver_minha_lista');
        $this->assertSame('Livro de receitas', $before['structuredContent']['desejos'][0]['titulo']);

        // Bia vê a lista de Ana como disponível e reserva.
        $list = $this->tool($tb, 'ver_lista_de', ['pessoa_id' => $this->personalProfile($ana)]);
        $this->assertSame('disponível', $list['structuredContent']['desejos'][0]['situacao']);
        $r = $this->tool($tb, 'reservar_presente', ['desejo_id' => $wish]);
        $this->assertTrue($r['structuredContent']['reservado']);
        $this->assertSame('você reservou', $this->tool($tb, 'ver_lista_de', ['pessoa_id' => $this->personalProfile($ana)])['structuredContent']['desejos'][0]['situacao']);
        $mine = $this->tool($tb, 'ver_minhas_reservas')['structuredContent']['reservas'];
        $this->assertSame('Ana', $mine[0]['para']);

        // Ana: mesma resposta de antes, e pedir a própria lista como presenteadora não revela nada.
        $after = $this->tool($ta, 'ver_minha_lista');
        $this->assertSame(json_encode($before), json_encode($after));
        $self = $this->tool($ta, 'ver_lista_de', ['pessoa_id' => $this->personalProfile($ana)]);
        $this->assertTrue(!isset($self['structuredContent']['desejos']));
        $this->assertNotContains('reserv', strtolower(json_encode($after['structuredContent']['desejos'])));
        // Autorreserva recusada.
        $own = $this->tool($ta, 'reservar_presente', ['desejo_id' => $wish]);
        $this->assertTrue($own['isError']);
        $this->assertContains('própria lista', $own['content'][0]['text']);

        // Bia marca como comprado e depois tenta liberar sem confirmar.
        $rid = $mine[0]['reserva_id'];
        $this->assertSame('comprado', $this->tool($tb, 'atualizar_reserva', ['reserva_id' => $rid, 'acao' => 'comprei'])['structuredContent']['situacao']);
        $this->assertTrue($this->tool($tb, 'atualizar_reserva', ['reserva_id' => $rid, 'acao' => 'liberar'])['isError']);
        // Ana não pode mexer na reserva de Bia.
        $this->assertTrue($this->tool($ta, 'atualizar_reserva', ['reserva_id' => $rid, 'acao' => 'liberar', 'confirmar' => true])['isError']);
    }

    public function testAddWishDraftThenPublish(): void
    {
        [$ana, , $group] = $this->family();
        $a = new Browser($this->database);
        $a->login('ana@exemplo.test');
        $t = $this->connect($a)['access_token'];

        // Sem grupos informados: publica em todos os grupos da pessoa (padrão desde 19/12/2026).
        $auto = $this->tool($t, 'adicionar_desejo', ['titulo' => 'Panela de ferro', 'preco' => 249.9, 'descricao' => 'Tamanho 24 cm'])['structuredContent'];
        $this->assertTrue($auto['publicado']);
        $this->assertSame(1, (int) $this->database->scalar('SELECT COUNT(*) FROM wish_shares WHERE wish_id = ? AND group_id = ?', [$auto['id'], $group]));

        // Lista vazia de grupos: fica como rascunho privado.
        $draft = $this->tool($t, 'adicionar_desejo', ['titulo' => 'Vaso', 'grupos' => []])['structuredContent'];
        $this->assertTrue(!$draft['publicado']);
        $this->assertSame([['id' => $group, 'nome' => 'Família Teste']], $draft['grupos_disponiveis']);
        $this->assertSame('draft', $this->database->scalar('SELECT status FROM wishes WHERE id = ?', [$draft['id']]));

        $pub = $this->tool($t, 'adicionar_desejo', ['titulo' => 'Caneca azul', 'quantidade' => 2, 'grupos' => [$group]])['structuredContent'];
        $this->assertTrue($pub['publicado']);
        $this->assertSame('active', $this->database->scalar('SELECT status FROM wishes WHERE id = ?', [$pub['id']]));
        $this->assertSame(1, (int) $this->database->scalar('SELECT COUNT(*) FROM wish_shares WHERE wish_id = ? AND group_id = ?', [$pub['id'], $group]));

        // Grupo de que a pessoa não participa: continua rascunho, com aviso.
        $other = $this->makeGroup($this->makeAccount('Caio'));
        $bad = $this->tool($t, 'adicionar_desejo', ['titulo' => 'Bola', 'grupos' => [$other]])['structuredContent'];
        $this->assertTrue(!$bad['publicado']);
        $this->assertTrue($this->tool($t, 'adicionar_desejo', [])['isError']);
    }

    /** Falha nossa vira um texto que o assistente repassa, sem detalhe técnico e sem derrubar a conexão. */
    public function testInternalFailureBecomesFriendlyToolError(): void
    {
        $this->family();
        $b = new Browser($this->database);
        $b->login('ana@exemplo.test');
        $t = $this->connect($b)['access_token'];
        $this->database->run('RENAME TABLE reservations TO reservations_fora');
        try {
            $r = $this->tool($t, 'ver_minhas_reservas');
        } finally {
            $this->database->run('RENAME TABLE reservations_fora TO reservations');
        }
        $this->assertTrue($r['isError']);
        $this->assertContains('Algo deu errado em A Lista', $r['content'][0]['text']);
        $this->assertNotContains('reservations', $r['content'][0]['text']);
    }

    public function testRefreshRotationAndRevocation(): void
    {
        $this->makeAccount('Ana');
        $b = new Browser($this->database);
        $b->login('ana@exemplo.test');
        $t = $this->connect($b);

        $new = $this->json($this->call('POST', '/oauth/token', ['grant_type' => 'refresh_token', 'refresh_token' => $t['refresh_token'], 'client_id' => $t['client_id']]));
        $this->assertTrue(isset($new['access_token']));
        $this->assertSame(401, $this->mcp($t['access_token'], 'tools/list')->status, 'acesso antigo cai na renovação');
        $this->assertSame(200, $this->mcp($new['access_token'], 'tools/list')->status);
        // Reusar o refresh antigo revoga a conexão inteira.
        $reuse = $this->call('POST', '/oauth/token', ['grant_type' => 'refresh_token', 'refresh_token' => $t['refresh_token'], 'client_id' => $t['client_id']]);
        $this->assertSame(400, $reuse->status);
        $this->assertSame(401, $this->mcp($new['access_token'], 'tools/list')->status);

        // Conecta de novo e desconecta pela tela.
        $t2 = $this->connect($b, $t['client_id']);
        $page = $b->get('/meu-perfil/assistentes');
        $this->assertContains('ChatGPT', $page->body);
        $grant = (int) $this->database->scalar('SELECT id FROM oauth_grants WHERE revoked_at IS NULL ORDER BY id DESC LIMIT 1');
        $this->assertSame(303, $b->post("/meu-perfil/assistentes/$grant/desconectar")->status);
        $this->assertSame(401, $this->mcp($t2['access_token'], 'tools/list')->status);
        $this->assertContains('Nenhum assistente conectado', $b->get('/meu-perfil/assistentes')->body);
    }

    public function testClientIdMetadataDocument(): void
    {
        $cimd = 'https://chatgpt.com/oauth/client.json';
        $this->http = new class (new UrlGuard([])) extends SafeHttpClient {
            public int $calls = 0;
            public function get(string $url, array $accept = ['text/html'], ?int $maxBytes = null): array
            {
                $this->calls++;
                return ['status' => 200, 'url' => $url, 'contentType' => 'application/json', 'body' => json_encode([
                    // Documento real do ChatGPT (19/12/2026): prefere private_key_jwt, aceita none.
                    'client_id' => $url, 'client_uri' => 'https://chatgpt.com/', 'client_name' => 'ChatGPT',
                    'redirect_uris' => ['https://chatgpt.com/connector_platform_oauth_redirect'],
                    'token_endpoint_auth_method' => 'private_key_jwt', 'token_endpoint_auth_methods_supported' => ['none', 'private_key_jwt'],
                    'grant_types' => ['authorization_code', 'refresh_token', 'urn:ietf:params:oauth:grant-type:jwt-bearer'],
                    'response_types' => ['code'], 'token_endpoint_auth_signing_alg' => 'RS256', 'jwks_uri' => 'https://chatgpt.com/oauth/jwks.json',
                ])];
            }
        };
        $this->makeAccount('Ana');
        $b = new Browser($this->database);
        $b->app->c->instance(SafeHttpClient::class, $this->http);
        $b->login('ana@exemplo.test');
        // O Browser recria o App a cada requisição; o cliente CIMD é lido uma vez e fica guardado no banco.
        $oauth = $this->app()->c->get(OAuthServer::class);
        $client = $oauth->client($cimd);
        $this->assertSame('cimd', $client['kind']);
        $this->assertSame([self::REDIRECT], $client['redirect_uris']);
        $t = $this->connect($b, $cimd);
        $this->assertSame(200, $this->mcp($t['access_token'], 'tools/list')->status);
        $this->assertSame(1, $this->http->calls);
    }
}

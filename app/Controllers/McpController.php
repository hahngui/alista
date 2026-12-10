<?php
declare(strict_types=1);

namespace App\Controllers;

use App\Core\Config;
use App\Core\Request;
use App\Core\Response;
use App\Services\Mcp\McpServer;
use App\Services\Mcp\OAuthServer;

/**
 * Endpoint MCP (POST /mcp) e metadados OAuth em /.well-known.
 * Sem sessão nem CSRF (App::SESSIONLESS_PREFIXES): a autenticação é só o Bearer do OAuth.
 */
final class McpController extends Controller
{
    /** Origens de navegador aceitas além do próprio site (clientes web conhecidos). */
    private const array ORIGINS = ['https://chatgpt.com', 'https://chat.openai.com', 'https://claude.ai', 'https://claude.com'];

    public function handle(Request $request): Response
    {
        if (!$this->originAllowed($request)) {
            return self::cors(Response::json(McpServer::error(null, -32600, 'Origem não permitida.'), 403));
        }
        $oauth = $this->c->get(OAuthServer::class);
        $authz = $request->header('authorization');
        $auth = $oauth->authenticate($authz);
        if ($auth === null) {
            $challenge = 'Bearer resource_metadata="' . $oauth->resourceMetadataUrl() . '", scope="' . OAuthServer::SCOPE . '"';
            if ($authz !== null) {
                $challenge .= ', error="invalid_token", error_description="Conexão vencida ou desfeita. Conecte de novo."';
            }
            return self::cors(Response::json(['error' => 'unauthorized', 'error_description' => 'Conecte sua conta de A Lista para continuar.'], 401)
                ->withHeader('WWW-Authenticate', $challenge));
        }
        $raw = $request->rawBody !== '' ? $request->rawBody : json_encode($request->body);
        try {
            $msg = json_decode((string) $raw, true, 64, JSON_THROW_ON_ERROR);
        } catch (\JsonException) {
            return self::cors(Response::json(McpServer::error(null, -32700, 'JSON inválido.'), 400));
        }
        [$status, $body] = $this->c->get(McpServer::class)->handle($msg, $request->headers, $auth['account_id']);
        $res = $body === null ? new Response('', $status, ['Content-Type' => 'application/json; charset=utf-8']) : Response::json($body, $status);
        return self::cors($res);
    }

    /** GET/DELETE: sem stream de servidor nem sessão (2026-07-28 e 2025-x aceitam 405). */
    public function notAllowed(Request $request): Response
    {
        return self::cors(Response::json(McpServer::error(null, -32000, 'Use POST.'), 405)->withHeader('Allow', 'POST, OPTIONS'));
    }

    public function preflight(Request $request): Response
    {
        return self::cors(new Response('', 204));
    }

    public function resourceMetadata(Request $request): Response
    {
        return self::publicJson($this->c->get(OAuthServer::class)->resourceMetadata());
    }

    public function serverMetadata(Request $request): Response
    {
        return self::publicJson($this->c->get(OAuthServer::class)->serverMetadata());
    }

    private function originAllowed(Request $request): bool
    {
        $origin = $request->header('origin');
        if ($origin === null || $origin === '' || $origin === 'null') {
            return true; // chamadas servidor a servidor (ChatGPT, Claude) não mandam Origin
        }
        $own = rtrim((string) $this->c->get(Config::class)->get('app.url', ''), '/');
        $extra = (array) $this->c->get(Config::class)->get('mcp.allowed_origins', []);
        return in_array(rtrim($origin, '/'), array_merge([$own], self::ORIGINS, $extra), true);
    }

    public static function publicJson(array $data): Response
    {
        return self::cors(Response::json($data))->withHeader('Cache-Control', 'public, max-age=3600');
    }

    /** CORS aberto: tudo aqui é protegido por Bearer, nunca por cookie. */
    public static function cors(Response $r): Response
    {
        return $r->withHeader('Access-Control-Allow-Origin', '*')
            ->withHeader('Access-Control-Allow-Methods', 'GET, POST, DELETE, OPTIONS')
            ->withHeader('Access-Control-Allow-Headers', 'Authorization, Content-Type, Accept, MCP-Protocol-Version, Mcp-Method, Mcp-Name, Mcp-Session-Id, Last-Event-ID')
            ->withHeader('Access-Control-Expose-Headers', 'WWW-Authenticate, Mcp-Session-Id')
            ->withHeader('Access-Control-Max-Age', '86400');
    }
}

<?php
declare(strict_types=1);

namespace App\Controllers;

use App\Core\HttpException;
use App\Core\Request;
use App\Core\Response;
use App\Services\Mcp\OAuthError;
use App\Services\Mcp\OAuthServer;

/**
 * Autorização OAuth dos assistentes (ChatGPT, Claude) e a tela "Assistentes conectados".
 * /oauth/autorizar usa a sessão normal do site (login por código e CSRF);
 * /oauth/token, /oauth/registrar e /oauth/revogar são sem sessão (App::SESSIONLESS_PREFIXES).
 */
final class OAuthController extends Controller
{
    private const array AUTH_PARAMS = ['response_type', 'client_id', 'redirect_uri', 'state', 'scope', 'code_challenge', 'code_challenge_method', 'resource'];

    private function oauth(): OAuthServer
    {
        return $this->c->get(OAuthServer::class);
    }

    public function authorize(Request $request): Response
    {
        $params = self::pick($request->query);
        try {
            $req = $this->oauth()->validateAuthorization($params);
        } catch (OAuthError $e) {
            return $this->problem($e->getMessage());
        }
        if (isset($req['redirect_error'])) {
            return Response::redirect($this->oauth()->redirectWith($req, $req['redirect_error']), 302);
        }
        $account = $this->auth()->accountId();
        if ($account === null) {
            return Response::redirect('/entrar?volta=' . rawurlencode('/oauth/autorizar?' . http_build_query($params, '', '&', PHP_QUERY_RFC3986)));
        }
        return $this->consent($req, $params);
    }

    public function decide(Request $request): Response
    {
        $account = $this->account($request);
        $params = self::pick($request->body);
        try {
            $req = $this->oauth()->validateAuthorization($params);
        } catch (OAuthError $e) {
            return $this->problem($e->getMessage());
        }
        if (isset($req['redirect_error'])) {
            return Response::redirect($this->oauth()->redirectWith($req, $req['redirect_error']), 302);
        }
        $to = ($request->body['decisao'] ?? '') === 'permitir'
            ? $this->oauth()->approve($account, $req)
            : $this->oauth()->redirectWith($req, ['error' => 'access_denied', 'error_description' => 'A pessoa não permitiu o acesso.']);
        return $this->redirectOut($to);
    }

    private function consent(array $req, array $params): Response
    {
        $client = $req['client'];
        $host = OAuthServer::hostOf($req['redirect_uri']) ?? $req['redirect_uri'];
        $res = $this->publicPage('oauth/autorizar', [
            'title' => 'Conectar ' . $client['name'],
            'noindex' => true,
            'clientName' => $client['name'],
            'verifiedHost' => $client['kind'] === 'cimd' ? OAuthServer::hostOf($client['client_id']) : null,
            'returnHost' => $host,
            'userName' => $this->auth()->displayName(),
            'userEmail' => $this->auth()->email(),
            'params' => $params,
        ]);
        return $res->withHeader('Content-Security-Policy', self::csp($req['redirect_uri']));
    }

    /**
     * Volta ao app depois do POST. O CSP form-action também vale para o redirecionamento do formulário,
     * então a resposta libera só a origem do redirect_uri.
     */
    private function redirectOut(string $to): Response
    {
        return Response::redirect($to, 302)->withHeader('Content-Security-Policy', self::csp($to));
    }

    private static function csp(string $redirectUri): string
    {
        $p = parse_url($redirectUri);
        $scheme = strtolower((string) ($p['scheme'] ?? ''));
        $target = in_array($scheme, ['http', 'https'], true)
            ? $scheme . '://' . ($p['host'] ?? '') . (isset($p['port']) ? ':' . $p['port'] : '')
            : $scheme . ':';
        return "default-src 'self'; img-src 'self' data: https:; style-src 'self' 'unsafe-inline'; script-src 'self'; font-src 'self'; "
            . "frame-ancestors 'none'; base-uri 'self'; form-action 'self' " . $target;
    }

    private function problem(string $message): Response
    {
        return $this->publicPage('oauth/erro', ['title' => 'Não foi possível conectar', 'message' => $message, 'noindex' => true], 400);
    }

    /* ------------------------------------------------------------ endpoints sem sessão */

    public function token(Request $request): Response
    {
        try {
            $out = $this->oauth()->token($request->body, $request->header('authorization'));
            return McpController::cors(Response::json($out))->withHeader('Pragma', 'no-cache');
        } catch (OAuthError $e) {
            $r = Response::json($e->body(), $e->status);
            if ($e->status === 401) {
                $r->withHeader('WWW-Authenticate', 'Basic realm="A Lista"');
            }
            return McpController::cors($r);
        }
    }

    public function register(Request $request): Response
    {
        $meta = $request->body;
        if ($meta === [] && $request->rawBody !== '') {
            $meta = (array) json_decode($request->rawBody, true);
        }
        try {
            $ipHash = $this->c->get(\App\Core\Secrets::class)->mac('oauth-dcr-ip', $request->ip);
            return McpController::cors(Response::json($this->oauth()->register($meta, $ipHash), 201));
        } catch (OAuthError $e) {
            return McpController::cors(Response::json($e->body(), $e->status));
        }
    }

    public function revoke(Request $request): Response
    {
        $this->oauth()->revokeToken($request->body, $request->header('authorization'));
        return McpController::cors(new Response('', 200));
    }

    /* ------------------------------------------------------------ páginas */

    public function help(Request $request): Response
    {
        $url = rtrim((string) $this->c->get(\App\Core\Config::class)->get('app.url', ''), '/') . '/mcp';
        $data = ['title' => 'Usar A Lista no ChatGPT ou no Claude', 'mcpUrl' => $url];
        return $this->auth()->accountId() !== null
            ? $this->page('oauth/ajuda', 'meu-perfil', $data + ['public' => false])
            : $this->publicPage('oauth/ajuda', $data + ['public' => true]);
    }

    public function connections(Request $request): Response
    {
        $account = $this->account($request);
        return $this->page('oauth/conexoes', 'meu-perfil', [
            'title' => 'Assistentes conectados',
            'grants' => $this->oauth()->grantsFor($account),
        ]);
    }

    public function disconnect(Request $request): Response
    {
        $account = $this->account($request);
        if (!$this->oauth()->revokeGrant($account, (int) $request->param('id'))) {
            throw new HttpException(404, 'Conexão não encontrada.');
        }
        return $this->back('/meu-perfil/assistentes', 'Assistente desconectado.');
    }

    /** @return array<string,string> */
    private static function pick(array $src): array
    {
        $out = [];
        foreach (self::AUTH_PARAMS as $k) {
            if (isset($src[$k]) && is_string($src[$k])) {
                $out[$k] = $src[$k];
            }
        }
        return $out;
    }
}

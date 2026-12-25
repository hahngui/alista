<?php
declare(strict_types=1);

namespace App\Core;

use Throwable;

/**
 * Núcleo HTTP: monta os serviços, confere schema, sessão e CSRF, chama o controller
 * e aplica cabeçalhos de segurança. public/index.php só chama App::boot()->handle().
 */
final class App
{
    /** Rotas que funcionam mesmo com schema incompatível. */
    private const array MAINTENANCE_EXEMPT = ['/saude', '/_diag'];
    /** Prefixos sem CSRF: corpo assinado (webhook do Resend) ou token assinado no próprio endereço (parar e-mails). */
    private const array CSRF_EXEMPT_PREFIXES = ['/webhooks/', '/mcp', '/oauth/token', '/oauth/registrar', '/oauth/revogar', '/avisos/desligar/'];
    /** Prefixos sem sessão de navegador (autenticação por Bearer ou pública): não criam cookie. */
    private const array SESSIONLESS_PREFIXES = ['/mcp', '/oauth/token', '/oauth/registrar', '/oauth/revogar', '/.well-known/'];

    /** Telas públicas em que um CSRF vencido volta ao formulário em vez de mostrar erro. */
    private const array RETRY_PREFIXES = ['/entrar', '/convite', '/perfil-convite'];

    public function __construct(public readonly Container $c, private Router $router)
    {
    }

    public static function boot(Config $config): self
    {
        $c = new Container();
        $c->instance(Config::class, $config);
        $c->set(Database::class, static fn (Container $c) => Database::fromConfig($c->get(Config::class)));
        $c->set(Migrator::class, static fn (Container $c) => new Migrator($c->get(Database::class), ALISTA_ROOT . '/database/migrations'));
        $c->set(View::class, static fn () => new View(ALISTA_ROOT . '/views'));
        $c->set(Session::class, static fn (Container $c) => new Session($c->get(Config::class)));
        $c->set(Cookies::class, static fn (Container $c) => new Cookies($c->get(Config::class)));
        $c->set(Logger::class, static fn (Container $c) => new Logger($c->get(Config::class)->path('logs')));
        (require ALISTA_ROOT . '/config/services.php')($c);

        $router = new Router();
        (require ALISTA_ROOT . '/config/routes.php')($router);

        \ALista\UI::configure(['base' => '/alista', 'version' => Assets::url(...)]);
        return new self($c, $router);
    }

    public function handle(Request $request): Response
    {
        try {
            [$handler, $params] = $this->router->match($request->method, $request->path);
            $request->params = $params;

            if (!in_array($request->path, self::MAINTENANCE_EXEMPT, true) && !$this->schemaReady()) {
                return $this->secure($this->maintenance($request));
            }

            $this->c->get(Cookies::class)->incoming = $request->cookies;
            $session = $this->c->get(Session::class);
            if (!self::hasPrefix($request->path, self::SESSIONLESS_PREFIXES)) {
                $session->start();
            }

            if ($request->bodyTooLarge()) {
                throw new HttpException(413, 'O arquivo é grande demais para enviar. Escolha uma foto menor e tente de novo.');
            }
            if ($request->isMutation() && !$this->csrfExempt($request->path)) {
                $token = $request->body['_csrf'] ?? $request->header('x-csrf-token');
                if (!$session->validCsrf(is_string($token) ? $token : null)) {
                    if (!$request->wantsJson() && self::hasPrefix($request->path, self::RETRY_PREFIXES)) {
                        // Entrada e convite ficam abertos por muito tempo: volta à tela pronta para tentar, sem beco sem saída.
                        $session->set('_flash', ['message' => 'Esta tela ficou aberta muito tempo. Tente de novo.', 'tone' => 'neutral']);
                        return $this->secure(Response::redirect(str_starts_with($request->path, '/entrar') ? '/entrar' : $request->path));
                    }
                    throw new HttpException(419, 'Esta tela ficou aberta muito tempo e nada foi salvo. Volte, confira e tente de novo.');
                }
            }

            $this->c->get(View::class)->query = $request->query;
            $response = $this->dispatch($handler, $request);
        } catch (AuthRequiredException $e) {
            // E1: sem conta autenticada, vai para /entrar preservando o destino (ou 401 em JSON).
            $response = $request->wantsJson()
                ? Response::json(['error' => 401, 'message' => $e->getMessage()], 401)
                : Response::redirect('/entrar?volta=' . rawurlencode(($request->isMutation() ? $request->cameFrom() : null) ?? $e->returnTo));
        } catch (HttpException $e) {
            $response = $this->errorResponse($request, $e->status, $e->getMessage());
        } catch (Throwable $e) {
            if ($e instanceof \ErrorException && $e->getMessage() === 'Array to string conversion' && self::hasNestedInput($request)) {
                // Alguém mexeu no endereço (?q[]=x) onde se espera um texto: pedido inválido, não falha nossa.
                $this->c->get(Logger::class)->warning('Entrada em formato inesperado', ['path' => $request->path]);
                return $this->errorResponse($request, 400, 'O endereço veio com algo que não reconhecemos. Volte e tente de novo.');
            }
            // Referência curta: a pessoa pode mandar para quem cuida do app, que acha a linha no log.
            $ref = strtoupper(bin2hex(random_bytes(3)));
            $this->c->get(Logger::class)->error('Erro não tratado', [
                'ref' => $ref, 'type' => $e::class, 'message' => $e->getMessage(), 'at' => $e->getFile() . ':' . $e->getLine(),
                'path' => $request->path,
            ]);
            $debug = (bool) $this->c->get(Config::class)->get('app.debug', false);
            $response = $this->errorResponse($request, 500, $debug ? $e->getMessage() : 'Algo deu errado do nosso lado. Tente de novo em instantes.', $ref);
        }
        $response->cookies += $this->c->get(Cookies::class)->queued();
        return $this->secure($response);
    }

    private function dispatch(mixed $handler, Request $request): Response
    {
        if (is_array($handler) && is_string($handler[0])) {
            $controller = new $handler[0]($this->c);
            $result = $controller->{$handler[1]}($request);
        } else {
            $result = $handler($request, $this->c);
        }
        return $result instanceof Response ? $result : Response::html((string) $result);
    }

    private function schemaReady(): bool
    {
        try {
            return $this->c->get(Migrator::class)->isCompatible();
        } catch (Throwable $e) {
            $this->c->get(Logger::class)->error('Banco indisponível', ['message' => $e->getMessage()]);
            return false;
        }
    }

    private function csrfExempt(string $path): bool
    {
        return self::hasPrefix($path, self::CSRF_EXEMPT_PREFIXES);
    }

    /** @param list<string> $prefixes */
    private static function hasPrefix(string $path, array $prefixes): bool
    {
        foreach ($prefixes as $p) {
            if ($path === $p || str_starts_with($path, rtrim($p, '/') . '/')) {
                return true;
            }
        }
        return false;
    }

    private function maintenance(Request $request): Response
    {
        $msg = 'A Lista está em manutenção. Volte em alguns minutos.';
        $r = $request->wantsJson()
            ? Response::json(['error' => 'maintenance', 'message' => $msg], 503)
            : $this->errorResponse($request, 503, $msg);
        return $r->withHeader('Retry-After', '120');
    }

    private static function hasNestedInput(Request $request): bool
    {
        return array_filter($request->query + $request->body, 'is_array') !== [];
    }

    private function errorResponse(Request $request, int $status, string $message, ?string $ref = null): Response
    {
        if ($request->wantsJson()) {
            return Response::json(['error' => $status, 'message' => $message] + ($ref !== null ? ['ref' => $ref] : []), $status);
        }
        if ($status === 405) {
            // Endereço de um botão aberto direto (recarregar, favorito): não há o que mostrar aqui.
            $message = 'Este endereço é de um botão e não abre sozinho.';
        }
        $title = match ($status) {
            404 => 'Página não encontrada',
            403 => 'Sem acesso',
            405 => 'Nada para ver aqui',
            409, 422 => 'Não deu para concluir',
            413 => 'Arquivo grande demais',
            419 => 'Vamos tentar de novo',
            503 => 'Em manutenção',
            410 => 'Link vencido',
            429 => 'Muitas tentativas',
            default => 'Algo deu errado',
        };
        $from = $request->cameFrom();
        $here = $request->path . ($request->query === [] ? '' : '?' . http_build_query($request->query));
        try {
            $html = $this->c->get(View::class)->render('errors/error', [
                'status' => $status, 'message' => $message, 'title' => $title, 'ref' => $ref, 'noindex' => true,
                'from' => $from !== null && $from !== $here ? $from : null,
                'retry' => $status >= 500 && !$request->isMutation() ? $here : null,
            ], 'public');
        } catch (Throwable $e) {
            $this->c->get(Logger::class)->error('Página de erro não montou', ['type' => $e::class, 'message' => $e->getMessage()]);
            $html = '<!doctype html><meta charset="utf-8"><title>A Lista</title><p>' . htmlspecialchars($message) . '</p>';
        }
        return Response::html($html, $status);
    }

    /** Cabeçalhos comuns. Páginas autenticadas nunca vão para cache compartilhado (PRD 20.2). */
    private function secure(Response $r): Response
    {
        $r->headers += [
            'X-Content-Type-Options'  => 'nosniff',
            'Referrer-Policy'         => 'strict-origin-when-cross-origin',
            'X-Frame-Options'         => 'DENY',
            'Cache-Control'           => 'private, no-store',
            'Permissions-Policy'      => 'camera=(), microphone=(), geolocation=()',
            'Content-Security-Policy' => "default-src 'self'; img-src 'self' data: https:; style-src 'self' 'unsafe-inline'; script-src 'self'; font-src 'self'; frame-ancestors 'none'; base-uri 'self'; form-action 'self'",
        ];
        if ((bool) $this->c->get(Config::class)->get('session.secure', true)) {
            $r->headers += ['Strict-Transport-Security' => 'max-age=31536000'];
        }
        return $r;
    }
}

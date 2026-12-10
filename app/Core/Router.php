<?php
declare(strict_types=1);

namespace App\Core;

/**
 * Roteador mínimo: métodos + padrões com {param} ou {param:regex}.
 * Handlers são [ControllerClass::class, 'metodo'] ou closures (Request): Response.
 */
final class Router
{
    /** @var list<array{method:string,regex:string,handler:mixed,names:list<string>}> */
    private array $routes = [];

    public function get(string $pattern, mixed $handler): self { return $this->add('GET', $pattern, $handler); }
    public function post(string $pattern, mixed $handler): self { return $this->add('POST', $pattern, $handler); }
    public function put(string $pattern, mixed $handler): self { return $this->add('PUT', $pattern, $handler); }
    public function patch(string $pattern, mixed $handler): self { return $this->add('PATCH', $pattern, $handler); }
    public function delete(string $pattern, mixed $handler): self { return $this->add('DELETE', $pattern, $handler); }

    public function add(string $method, string $pattern, mixed $handler): self
    {
        $names = [];
        $regex = preg_replace_callback('/\{([a-z_][a-z0-9_]*)(?::([^}]+))?\}/i', static function ($m) use (&$names) {
            $names[] = $m[1];
            return '(' . ($m[2] ?? '[^/]+') . ')';
        }, rtrim($pattern, '/') ?: '/');
        $this->routes[] = ['method' => $method, 'regex' => '#^' . $regex . '$#', 'handler' => $handler, 'names' => $names];
        return $this;
    }

    /**
     * @return array{0:mixed,1:array<string,string>}
     * @throws HttpException 404 ou 405
     */
    public function match(string $method, string $path): array
    {
        $allowed = [];
        $method = $method === 'HEAD' ? 'GET' : $method;
        foreach ($this->routes as $r) {
            if (!preg_match($r['regex'], $path, $m)) {
                continue;
            }
            if ($r['method'] !== $method) {
                $allowed[] = $r['method'];
                continue;
            }
            array_shift($m);
            return [$r['handler'], array_combine($r['names'], $m) ?: []];
        }
        throw $allowed !== [] ? new HttpException(405, 'Método não permitido.') : new HttpException(404, 'Confira o endereço ou volte ao início.');
    }
}

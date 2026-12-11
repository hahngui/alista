<?php
declare(strict_types=1);

namespace App\Core;

/**
 * Cookies da requisição atual (entrada) e os que a resposta deve gravar (saída).
 * O App copia a fila para a Response, que chama setcookie() ao enviar; nos testes o
 * navegador simulado lê Response::$cookies e guarda o próprio pote de cookies.
 */
final class Cookies
{
    /** @var array<string,string> */
    public array $incoming = [];
    /** @var array<string,array{value:string,maxAge:int}> */
    private array $queue = [];

    public function __construct(private Config $config)
    {
    }

    public function get(string $name): ?string
    {
        $v = $this->incoming[$name] ?? null;
        return is_string($v) && $v !== '' ? $v : null;
    }

    /** Cookie persistente (HttpOnly, SameSite=Lax, Secure conforme session.secure, preso ao host). */
    public function set(string $name, string $value, int $maxAge): void
    {
        $this->queue[$name] = ['value' => $value, 'maxAge' => $maxAge];
        $this->incoming[$name] = $value;
    }

    public function forget(string $name): void
    {
        $this->queue[$name] = ['value' => '', 'maxAge' => 0];
        unset($this->incoming[$name]);
    }

    /** @return array<string,array{value:string,maxAge:int,secure:bool}> */
    public function queued(): array
    {
        $secure = (bool) $this->config->get('session.secure', true);
        return array_map(static fn (array $c) => $c + ['secure' => $secure], $this->queue);
    }
}

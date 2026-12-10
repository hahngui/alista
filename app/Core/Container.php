<?php
declare(strict_types=1);

namespace App\Core;

/**
 * Registro simples de serviços compartilhados (singletons preguiçosos).
 * Controllers recebem o Container no construtor e pedem o que precisam.
 */
final class Container
{
    /** @var array<string,callable(self):object> */
    private array $factories = [];
    /** @var array<string,object> */
    private array $instances = [];

    public function set(string $id, callable $factory): void
    {
        $this->factories[$id] = $factory;
        unset($this->instances[$id]);
    }

    public function instance(string $id, object $obj): void
    {
        $this->instances[$id] = $obj;
    }

    /**
     * @template T of object
     * @param class-string<T>|string $id
     * @return T
     */
    public function get(string $id): object
    {
        if (isset($this->instances[$id])) {
            return $this->instances[$id];
        }
        if (isset($this->factories[$id])) {
            return $this->instances[$id] = ($this->factories[$id])($this);
        }
        throw new \RuntimeException("Serviço não registrado: $id");
    }

    public function has(string $id): bool
    {
        return isset($this->instances[$id]) || isset($this->factories[$id]);
    }
}

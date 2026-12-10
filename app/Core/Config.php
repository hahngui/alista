<?php
declare(strict_types=1);

namespace App\Core;

/** Configuração em camadas: config/config.php + arquivo local fora do Git. */
final class Config
{
    /** @param array<string,mixed> $values */
    public function __construct(private array $values)
    {
    }

    public static function load(string $dir): self
    {
        $values = require $dir . '/config.php';
        $override = getenv('ALISTA_CONFIG') ?: $dir . '/local.php';
        if (is_file($override)) {
            $values = self::merge($values, require $override);
        }
        return new self($values);
    }

    /** @param array<string,mixed> $values */
    public static function fromArray(array $values): self
    {
        return new self($values);
    }

    public function get(string $key, mixed $default = null): mixed
    {
        $node = $this->values;
        foreach (explode('.', $key) as $part) {
            if (!is_array($node) || !array_key_exists($part, $node)) {
                return $default;
            }
            $node = $node[$part];
        }
        return $node;
    }

    public function path(string $name): string
    {
        $path = (string) $this->get("paths.$name", ALISTA_ROOT . '/storage');
        if (!is_dir($path)) {
            @mkdir($path, 0770, true);
        }
        return $path;
    }

    /** Copia com outros valores (útil em testes). */
    public function with(array $overrides): self
    {
        return new self(self::merge($this->values, $overrides));
    }

    /** @param array<string,mixed> $base @param array<string,mixed> $over @return array<string,mixed> */
    private static function merge(array $base, array $over): array
    {
        foreach ($over as $k => $v) {
            $base[$k] = is_array($v) && isset($base[$k]) && is_array($base[$k]) && !array_is_list($v)
                ? self::merge($base[$k], $v)
                : $v;
        }
        return $base;
    }
}

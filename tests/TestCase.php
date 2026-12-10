<?php
declare(strict_types=1);

namespace Tests;

/** Base mínima de testes, sem PHPUnit/Composer (PRD 18.1). */
abstract class TestCase
{
    public int $assertions = 0;

    public function setUp(): void {}
    public function tearDown(): void {}

    protected function assertTrue(mixed $v, string $msg = ''): void
    {
        $this->assertions++;
        if ($v !== true) {
            throw new AssertionFailed($msg ?: 'Esperava true, veio ' . var_export($v, true));
        }
    }

    protected function assertFalse(mixed $v, string $msg = ''): void
    {
        $this->assertions++;
        if ($v !== false) {
            throw new AssertionFailed($msg ?: 'Esperava false, veio ' . var_export($v, true));
        }
    }

    protected function assertSame(mixed $expected, mixed $actual, string $msg = ''): void
    {
        $this->assertions++;
        if ($expected !== $actual) {
            throw new AssertionFailed(($msg ? "$msg\n" : '') . 'Esperado: ' . var_export($expected, true) . "\nRecebido: " . var_export($actual, true));
        }
    }

    protected function assertContains(string $needle, string $haystack, string $msg = ''): void
    {
        $this->assertions++;
        if (!str_contains($haystack, $needle)) {
            throw new AssertionFailed($msg ?: "Texto não contém: $needle");
        }
    }

    protected function assertNotContains(string $needle, string $haystack, string $msg = ''): void
    {
        $this->assertions++;
        if (str_contains($haystack, $needle)) {
            throw new AssertionFailed($msg ?: "Texto não deveria conter: $needle");
        }
    }

    /** @param class-string<\Throwable> $class */
    protected function assertThrows(string $class, callable $fn, string $msg = ''): \Throwable
    {
        $this->assertions++;
        try {
            $fn();
        } catch (\Throwable $e) {
            if ($e instanceof $class) {
                return $e;
            }
            throw new AssertionFailed(($msg ? "$msg\n" : '') . "Esperava $class, veio " . $e::class . ': ' . $e->getMessage());
        }
        throw new AssertionFailed($msg ?: "Esperava exceção $class");
    }

    protected function skip(string $reason): never
    {
        throw new Skipped($reason);
    }
}

final class AssertionFailed extends \Exception {}
final class Skipped extends \Exception {}

<?php
declare(strict_types=1);

namespace App\Core;

/**
 * Log em JSON por linha, um arquivo por dia. Nunca registrar códigos, chaves, sessões,
 * sorteios ou conteúdo privado completo (PRD 20.2). Chaves sensíveis são mascaradas.
 */
final class Logger
{
    private const array SENSITIVE = ['password', 'senha', 'code', 'codigo', 'token', 'secret', 'api_key', 'cookie', 'session', 'authorization'];

    public function __construct(private string $dir)
    {
    }

    public function info(string $message, array $context = []): void { $this->write('info', $message, $context); }
    public function warning(string $message, array $context = []): void { $this->write('warning', $message, $context); }
    public function error(string $message, array $context = []): void { $this->write('error', $message, $context); }

    private function write(string $level, string $message, array $context): void
    {
        $line = json_encode([
            'ts' => gmdate('Y-m-d\TH:i:s\Z'), 'level' => $level, 'msg' => $message, 'ctx' => self::scrub($context),
        ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_PARTIAL_OUTPUT_ON_ERROR);
        @file_put_contents($this->dir . '/app-' . gmdate('Y-m-d') . '.log', $line . PHP_EOL, FILE_APPEND | LOCK_EX);
    }

    public static function scrub(array $context): array
    {
        foreach ($context as $k => $v) {
            if (is_string($k) && self::isSensitive($k)) {
                $context[$k] = '[omitido]';
            } elseif (is_array($v)) {
                $context[$k] = self::scrub($v);
            }
        }
        return $context;
    }

    private static function isSensitive(string $key): bool
    {
        $key = strtolower($key);
        foreach (self::SENSITIVE as $s) {
            if (str_contains($key, $s)) {
                return true;
            }
        }
        return false;
    }
}

<?php
declare(strict_types=1);

namespace App\Services\Mcp;

/** Erro JSON-RPC do MCP, com o status HTTP que acompanha (Streamable HTTP 2026-07-28). */
final class McpError extends \RuntimeException
{
    public function __construct(int $code, string $message, public readonly int $httpStatus = 200, public readonly mixed $data = null)
    {
        parent::__construct($message, $code);
    }
}

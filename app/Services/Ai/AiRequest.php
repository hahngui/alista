<?php
declare(strict_types=1);

namespace App\Services\Ai;

/**
 * Pedido normalizado, igual para OpenAI e Anthropic (PRD 6.1).
 * $data é conteúdo NÃO confiável (página, texto do usuário) e vai separado das instruções.
 * $image: ['mime' => 'image/jpeg', 'base64' => '...'] opcional.
 */
final class AiRequest
{
    /** @param array<string,mixed> $schema JSON Schema estrito (additionalProperties false, tudo required) */
    public function __construct(
        public readonly string $operation,
        public readonly string $instructions,
        public readonly string $data,
        public readonly array $schema,
        public readonly string $schemaName = 'resultado',
        public readonly ?array $image = null,
        public readonly int $maxOutputTokens = 4000,
        public readonly bool $webSearch = false,
    ) {
    }
}

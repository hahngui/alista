<?php
declare(strict_types=1);

namespace App\Services\Ai;

final class AiResult
{
    /**
     * @param array<string,mixed> $data JSON decodificado (ainda precisa de validação de negócio)
     * @param list<array{url:string,title:?string}> $sources links citados pela pesquisa, quando houver
     */
    public function __construct(
        public readonly array $data,
        public readonly string $provider,
        public readonly string $model,
        public readonly int $inputTokens = 0,
        public readonly int $outputTokens = 0,
        public readonly array $sources = [],
    ) {
    }
}

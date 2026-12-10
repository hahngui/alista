<?php
declare(strict_types=1);

namespace App\Services\Ai;

/** Falha de provedor de IA com código estável: disabled, budget, timeout, http_429, refusal, incomplete, invalid_json... */
final class AiFailed extends \RuntimeException
{
    public function __construct(public readonly string $reason, public readonly string $provider = '')
    {
        parent::__construct('IA indisponível: ' . $provider . ' ' . $reason);
    }
}

<?php
declare(strict_types=1);

namespace App\Services\Http;

/** URL recusada pela proteção de rede. O código é estável e seguro para logs e telas. */
final class BlockedUrl extends \RuntimeException
{
    public function __construct(public readonly string $reason)
    {
        parent::__construct('URL bloqueada: ' . $reason);
    }
}

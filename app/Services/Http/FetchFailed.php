<?php
declare(strict_types=1);

namespace App\Services\Http;

/** Falha ao buscar uma página: código estável (timeout, blocked, http_404, too_large...). */
final class FetchFailed extends \RuntimeException
{
    public function __construct(public readonly string $reason, public readonly int $status = 0)
    {
        parent::__construct('Falha ao buscar: ' . $reason);
    }
}

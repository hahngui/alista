<?php
declare(strict_types=1);

namespace App\Core;

/** Erro com status HTTP e mensagem segura para mostrar à pessoa. */
class HttpException extends \RuntimeException
{
    public function __construct(public readonly int $status, string $publicMessage = '')
    {
        parent::__construct($publicMessage);
    }
}

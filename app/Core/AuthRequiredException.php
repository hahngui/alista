<?php
declare(strict_types=1);

namespace App\Core;

/** Ação exige conta autenticada. O App redireciona para /entrar preservando o destino (ou 401 em JSON). */
final class AuthRequiredException extends \RuntimeException
{
    public function __construct(public readonly string $returnTo = '/inicio')
    {
        parent::__construct('Entre para continuar.');
    }
}

<?php
declare(strict_types=1);

use App\Controllers\HealthController;
use App\Controllers\HomeController;
use App\Core\Router;

/** Todas as rotas da aplicação. Agrupe por área do PRD (4.1). */
return static function (Router $r): void {
    $r->get('/', [HomeController::class, 'index']);

    // Operação (PRD 18.4)
    $r->get('/saude', [HealthController::class, 'health']);
    $r->get('/_diag', [HealthController::class, 'diagnostics']);
};

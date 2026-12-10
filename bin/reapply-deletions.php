<?php
declare(strict_types=1);

/**
 * Reaplica exclusões de conta registradas (PRD 20.3, CA-64). Rode depois de restaurar um backup
 * e antes de reabrir o acesso:  php bin/reapply-deletions.php
 */
$config = require dirname(__DIR__) . '/app/bootstrap.php';

$app = App\Core\App::boot($config);
$n = $app->c->get(App\Services\AccountDataService::class)->reapplyDeletions();
fwrite(STDOUT, "Exclusões reaplicadas: $n" . PHP_EOL);

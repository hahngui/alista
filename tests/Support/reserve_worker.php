<?php
declare(strict_types=1);

/**
 * Processo separado para o teste de concorrência de reservas (CA-27).
 * Uso: php reserve_worker.php <banco_de_teste> <wishId> <accountId> <chave> <inicio_unix_float>
 * Sai com 0 (reservou), 9 (conflito) ou 1 (erro).
 */
$config = require dirname(__DIR__, 2) . '/app/bootstrap.php';
[, $dbName, $wishId, $accountId, $key, $start] = $argv;
if (!str_ends_with($dbName, '_test')) {
    exit(1);
}
$config = $config->with(['db' => ['database' => $dbName]]);
$db = App\Core\Database::fromConfig($config);
$svc = new App\Services\ReservationService($db, new App\Policies\WishPolicy($db), new App\Services\NotificationService($db));
while (microtime(true) < (float) $start) {
    usleep(500);
}
try {
    $svc->reserve((int) $accountId, (int) $wishId, 1, $key);
    exit(0);
} catch (App\Core\HttpException $e) {
    exit($e->status === 409 ? 9 : 1);
} catch (Throwable $e) {
    fwrite(STDERR, $e->getMessage());
    exit(1);
}

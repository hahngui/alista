<?php
declare(strict_types=1);

/**
 * Migrações (PRD 18.4). Uso:
 *   php bin/migrate.php           aplica o que falta (retoma passo que falhou)
 *   php bin/migrate.php status    mostra versão do banco e pendências
 *   php bin/migrate.php check     sai com código 1 se o banco não estiver na versão do código
 */
$config = require dirname(__DIR__) . '/app/bootstrap.php';

use App\Core\Database;
use App\Core\Migrator;

$cmd = $argv[1] ?? 'up';
$migrator = new Migrator(Database::fromConfig($config), ALISTA_ROOT . '/database/migrations');

try {
    switch ($cmd) {
        case 'up':
            $done = $migrator->migrate(static fn (string $m) => fwrite(STDOUT, $m . PHP_EOL));
            fwrite(STDOUT, $done === [] ? "Nada a aplicar.\n" : 'Aplicadas: ' . implode(', ', array_map(static fn ($v) => sprintf('%04d', $v), $done)) . PHP_EOL);
            exit(0);
        case 'status':
            fwrite(STDOUT, sprintf("Banco: %04d · Código: %04d\n", $migrator->currentVersion(), $migrator->latestVersion()));
            foreach ($migrator->pending() as $m) {
                fwrite(STDOUT, sprintf("Pendente: %04d_%s\n", $m['version'], $m['name']));
            }
            exit(0);
        case 'check':
            exit($migrator->isCompatible() ? 0 : 1);
        default:
            fwrite(STDERR, "Comando desconhecido: $cmd\n");
            exit(2);
    }
} catch (Throwable $e) {
    fwrite(STDERR, 'Erro: ' . $e->getMessage() . PHP_EOL);
    exit(1);
}

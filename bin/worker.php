<?php
declare(strict_types=1);

/**
 * Worker das tarefas periódicas. No SABRE, agendar no Agendador de Tarefas do Windows a cada 5 minutos:
 *   C:\wamp64\bin\php\php8.3.x\php.exe C:\caminho\alista\bin\worker.php
 * Opções: --loop (repete a cada 60 s até ser interrompido, útil em desenvolvimento).
 */
$config = require dirname(__DIR__) . '/app/bootstrap.php';

$app = App\Core\App::boot($config);
$worker = new App\Services\WorkerService($app->c);
$loop = in_array('--loop', $argv, true);
do {
    $result = $worker->runOnce();
    fwrite(STDOUT, gmdate('Y-m-d H:i:s') . ' ' . json_encode($result, JSON_UNESCAPED_UNICODE) . PHP_EOL);
    if ($loop) {
        sleep(60);
    }
} while ($loop);

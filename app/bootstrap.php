<?php
declare(strict_types=1);

/**
 * Ponto único de inicialização: autoload, configuração, fuso e tratamento de erros.
 * Usado por public/index.php, bin/*.php e tests/.
 */

define('ALISTA_ROOT', dirname(__DIR__));

spl_autoload_register(static function (string $class): void {
    if (str_starts_with($class, 'App\\')) {
        $file = ALISTA_ROOT . '/app/' . str_replace('\\', '/', substr($class, 4)) . '.php';
        if (is_file($file)) {
            require $file;
        }
    }
});

// Design system Afeto: classes ALista\UI e ALista\Mask no mesmo arquivo.
require_once ALISTA_ROOT . '/app/ALista.php';

$config = App\Core\Config::load(ALISTA_ROOT . '/config');
date_default_timezone_set($config->get('app.timezone', 'America/Sao_Paulo'));
mb_internal_encoding('UTF-8');

error_reporting(E_ALL);
ini_set('display_errors', $config->get('app.debug', false) ? '1' : '0');
ini_set('log_errors', '1');
ini_set('error_log', $config->path('logs') . '/php-error.log');

set_error_handler(static function (int $severity, string $message, string $file, int $line): bool {
    if (!(error_reporting() & $severity)) {
        return false;
    }
    throw new ErrorException($message, 0, $severity, $file, $line);
});

return $config;

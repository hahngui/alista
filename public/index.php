<?php
declare(strict_types=1);

// Único ponto de entrada web. DocumentRoot = public/ (PRD 18.1).

// Falha que o App não consegue tratar (configuração, memória, tempo): página amigável em vez de tela em branco.
$alistaFailed = static function (): void {
    while (ob_get_level() > 0) {
        ob_end_clean();
    }
    if (!headers_sent()) {
        http_response_code(500);
        header('Content-Type: text/html; charset=utf-8');
        header('Cache-Control: no-store');
        readfile(__DIR__ . '/erro.html');
    }
};
register_shutdown_function(static function () use ($alistaFailed): void {
    $e = error_get_last();
    if ($e !== null && in_array($e['type'], [E_ERROR, E_PARSE, E_CORE_ERROR, E_COMPILE_ERROR], true)) {
        $alistaFailed();
    }
});

try {
    $config = require dirname(__DIR__) . '/app/bootstrap.php';
    App\Core\App::boot($config)->handle(App\Core\Request::fromGlobals())->send();
} catch (Throwable $e) {
    error_log('A Lista não respondeu: ' . $e::class . ': ' . $e->getMessage() . ' em ' . $e->getFile() . ':' . $e->getLine());
    $alistaFailed();
}

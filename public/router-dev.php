<?php
// Só para o servidor embutido do PHP em desenvolvimento:
//   php -S 127.0.0.1:8080 -t public public/router-dev.php
// Serve arquivos estáticos existentes e manda o resto para index.php.
$path = parse_url($_SERVER['REQUEST_URI'] ?? '/', PHP_URL_PATH) ?: '/';
if ($path !== '/' && is_file(__DIR__ . $path)) {
    return false;
}
require __DIR__ . '/index.php';

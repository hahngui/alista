<?php
// Copie para config/local.php (desenvolvimento) ou para C:/wamp64/data/alista/config.php
// (produção, apontado por ALISTA_CONFIG). Só as chaves que mudam precisam estar aqui.
return [
    'app' => [
        'env'   => 'development',
        'debug' => true,
        'url'   => 'http://127.0.0.1:8080',
    ],
    'db' => [
        'port'     => 3306,
        'database' => 'alista',
        'username' => 'alista',
        'password' => 'troque-aqui',
    ],
    'session' => [
        'name'   => 'alista',   // o prefixo __Host- exige HTTPS
        'secure' => false,
    ],
    // Produção:
    // 'paths' => [
    //     'data' => 'C:/wamp64/data/alista', 'logs' => 'C:/wamp64/data/alista/logs',
    //     'private' => 'C:/wamp64/data/alista/private', 'cache' => 'C:/wamp64/data/alista/cache',
    // ],
];

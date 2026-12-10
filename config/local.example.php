<?php
// Copie para config/local.php (desenvolvimento) ou para C:/wamp64/data/alista/config.php
// (produção, apontado por ALISTA_CONFIG). Só as chaves que mudam precisam estar aqui.
return [
    'app' => [
        'env'   => 'development',
        'debug' => true,
        'url'   => 'http://127.0.0.1:8080',
        'key'   => 'troque-por-64-caracteres-hex-aleatorios',
    ],
    // Sem Resend no desenvolvimento: os e-mails (com o código de acesso) ficam em storage/private/dev-mail/.
    'mail' => ['driver' => 'dev'],
    // Produção: 'resend' => ['api_key' => 're_...', 'webhook_secret' => 'whsec_...', 'from' => 'A Lista <ola@alista.com.br>'],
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
    // Notificações no aparelho: cole aqui a saída de  php bin/vapid-keys.php
    // 'push' => ['public_key' => '...', 'private_key' => "-----BEGIN PRIVATE KEY-----\n...", 'subject' => 'mailto:contato@seu-dominio'],
    // Quem pode abrir o painel /operacao:
    // 'ops' => ['operators' => ['voce@exemplo.com']],
    // Produção:
    // 'paths' => [
    //     'data' => 'C:/wamp64/data/alista', 'logs' => 'C:/wamp64/data/alista/logs',
    //     'private' => 'C:/wamp64/data/alista/private', 'cache' => 'C:/wamp64/data/alista/cache',
    // ],
];

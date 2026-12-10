<?php
declare(strict_types=1);

/**
 * Valores padrão, seguros para o repositório. Nada de segredo aqui.
 *
 * Os valores reais ficam em um arquivo fora do Git, carregado nesta ordem:
 *   1. o caminho da variável de ambiente ALISTA_CONFIG (produção: C:/wamp64/data/alista/config.php);
 *   2. config/local.php (desenvolvimento; está no .gitignore).
 * Veja config/local.example.php.
 */
return [
    'app' => [
        'name'     => 'A Lista',
        'env'      => 'production',          // production | development | test
        'debug'    => false,
        'url'      => 'https://alista.com.br',
        'timezone' => 'America/Sao_Paulo',
        'locale'   => 'pt-BR',
    ],
    'db' => [
        'host'     => '127.0.0.1',
        'port'     => 3307,                  // MariaDB do SABRE
        'database' => 'alista',
        'username' => 'alista',
        'password' => '',
        'charset'  => 'utf8mb4',
        'collation'=> 'utf8mb4_unicode_ci',
    ],
    'session' => [
        'name'             => '__Host-alista',
        'idle_seconds'     => 7 * 24 * 3600,   // PRD 18.2: 7 dias de inatividade
        'absolute_seconds' => 30 * 24 * 3600,  // PRD 18.2: limite absoluto de 30 dias
        'secure'           => true,
    ],
    'paths' => [
        // Persistência fora de public e da substituição de código (PRD 18.1).
        'data'    => ALISTA_ROOT . '/storage',
        'logs'    => ALISTA_ROOT . '/storage/logs',
        'private' => ALISTA_ROOT . '/storage/private',
        'cache'   => ALISTA_ROOT . '/storage/cache',
    ],
    'diagnostics' => [
        // Token do diagnóstico restrito (/_diag). Vazio desativa a rota.
        'token' => '',
    ],
    'resend' => [
        'api_key'        => '',
        'webhook_secret' => '',
        'from'           => 'A Lista <ola@alista.com.br>',
    ],
    'ai' => [
        'openai_key'    => '',
        'anthropic_key' => '',
    ],
];

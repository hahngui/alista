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
        // Chave para HMAC de códigos de acesso, IPs e tokens. Obrigatória em produção, fora do Git.
        // Gere com: php -r "echo bin2hex(random_bytes(32));"
        'key'      => '',
    ],
    'mail' => [
        // resend (produção) | dev (grava em storage/private/dev-mail) | memory (testes)
        'driver' => 'resend',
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
        // Gui (11/12/2026): login no celular precisa durar; o PRD 18.2 previa 7 e 30 dias, curto demais
        // para quem entra por código no e-mail. Cada uso renova a inatividade; o limite absoluto pede
        // um código novo pouco mais de uma vez por ano.
        'idle_seconds'     => 180 * 24 * 3600, // 180 dias sem abrir A Lista
        'absolute_seconds' => 400 * 24 * 3600, // 400 dias desde a entrada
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
        'openai_key'      => '',
        'anthropic_key'   => '',
        // Modelos configuráveis (PRD 6.1); confirme disponibilidade e preço antes de publicar.
        'openai_model'    => 'gpt-6.2-astra',
        'anthropic_model' => 'claude-opus-5-5',
        'anthropic_effort'=> 'low',
        'user_daily_calls'=> 60,            // teto por usuário em 24 h
        'global_daily_usd'=> 5.0,           // orçamento global em 24 h
        // US$ por milhão de tokens [entrada, saída], para estimar custo no painel.
        'pricing' => [
            'claude-opus-5-5' => [4.0, 20.0],
        ],
    ],
    // Notificações no aparelho (Web Push). Gere com: php bin/vapid-keys.php. Vazio = desligado.
    'push' => ['public_key' => '', 'private_key' => '', 'subject' => '', 'openssl_conf' => ''],
    // MCP (ChatGPT, Claude): validade dos tokens e origens de navegador extras aceitas em /mcp.
    'mcp' => ['access_ttl' => 3600, 'refresh_ttl' => 90 * 86400, 'allowed_origins' => []],
    // E-mails de quem pode abrir /operacao (painel técnico, sem dados de presentes).
    'ops' => ['operators' => []],
    'prices' => [
        'interval_hours'  => 24,            // PRD 14: uma consulta por dia por oferta; mínimo operacional 6 h
    ],
    'limits' => [
        'max_quantity'    => 99,            // PRD 8.1, limite operacional
        'http_timeout'    => 6,             // busca de página (s), meta de 8 s no total
        'http_max_bytes'  => 3000000,
    ],
];

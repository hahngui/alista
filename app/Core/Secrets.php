<?php
declare(strict_types=1);

namespace App\Core;

/**
 * Chave do app (config app.key) para HMAC de códigos, IPs e tokens. Fora do Git.
 * Em produção é obrigatória; em desenvolvimento e testes há uma chave fixa só local.
 */
final class Secrets
{
    public function __construct(private Config $config)
    {
    }

    public function key(): string
    {
        $key = (string) $this->config->get('app.key', '');
        if ($key !== '') {
            return $key;
        }
        if ($this->config->get('app.env', 'production') === 'production') {
            throw new \RuntimeException('Configure app.key (32+ bytes aleatórios) no arquivo de configuração fora do Git.');
        }
        return 'chave-local-de-desenvolvimento-nao-use-em-producao';
    }

    /** HMAC-SHA256 binário (32 bytes). */
    public function mac(string $purpose, string $value): string
    {
        return hash_hmac('sha256', $purpose . "\0" . $value, $this->key(), true);
    }

    /** Token aleatório para links (convites, pedidos). 32 bytes em base64url. */
    public static function token(): string
    {
        return rtrim(strtr(base64_encode(random_bytes(32)), '+/', '-_'), '=');
    }

    /** Hash armazenado de um token de link: SHA-256 binário. */
    public static function tokenHash(string $token): string
    {
        return hash('sha256', $token, true);
    }
}

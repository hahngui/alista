<?php
declare(strict_types=1);

/**
 * Gera o par de chaves VAPID das notificações no aparelho (Web Push). Rode uma vez e copie para o config.php do servidor:
 *   php bin/vapid-keys.php [caminho-do-openssl.cnf]
 * No Windows/WAMP, se o OpenSSL reclamar, informe o openssl.cnf (por exemplo C:\wamp64\bin\php\php8.3.x\extras\ssl\openssl.cnf)
 * e coloque o mesmo caminho em push.openssl_conf. Trocar as chaves depois desativa as assinaturas existentes.
 */
require dirname(__DIR__) . '/app/Services/Push/WebPush.php';

$conf = $argv[1] ?? null;
$k = App\Services\Push\WebPush::generateKeys($conf);
$pem = str_replace("\n", '\n', trim($k['private_pem']));
echo "'push' => [\n";
echo "    'public_key'  => '{$k['public']}',\n";
echo "    'private_key' => \"$pem\\n\",\n";
echo "    'subject'     => 'mailto:contato@seu-dominio',\n";
if ($conf) {
    echo "    'openssl_conf' => '" . addslashes($conf) . "',\n";
}
echo "],\n";

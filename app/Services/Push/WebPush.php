<?php
declare(strict_types=1);

namespace App\Services\Push;

use RuntimeException;

/**
 * Web Push sem dependências: criptografia aes128gcm (RFC 8291/8188) e autenticação VAPID (RFC 8292)
 * com as funções nativas do OpenSSL do PHP. Chaves: bin/vapid-keys.php.
 */
final class WebPush
{
    /** Prefixo DER de uma chave pública P-256 (SubjectPublicKeyInfo) antes do ponto não comprimido. */
    private const string P256_SPKI_PREFIX = '3059301306072a8648ce3d020106082a8648ce3d030107034200';

    /** @var callable(string,array<string,string>,string):int */
    private $transport;

    /**
     * @param string $publicKey chave pública VAPID, base64url do ponto não comprimido (65 bytes)
     * @param string $privateKeyPem chave privada VAPID em PEM
     * @param string $subject mailto: ou https: de contato, exigido pelos serviços de push
     * @param ?callable(string,array<string,string>,string):int $transport envia o POST e devolve o status HTTP
     */
    public function __construct(
        private string $publicKey,
        private string $privateKeyPem,
        private string $subject,
        ?callable $transport = null,
        private ?string $opensslConf = null,
    ) {
        $this->transport = $transport ?? self::curl(...);
    }

    public function configured(): bool
    {
        if ($this->publicKey === '' || $this->privateKeyPem === '' || $this->subject === '') {
            return false;
        }
        $key = openssl_pkey_get_private($this->privateKeyPem);
        if ($key === false) {
            return false;
        }
        return self::rawPublic(openssl_pkey_get_details($key)) === self::b64d($this->publicKey);
    }

    /** Envia um push e devolve o status HTTP (201 entregue ao serviço; 404/410 assinatura encerrada). */
    public function send(string $endpoint, string $p256dh, string $auth, string $payload, int $ttl = 86400, string $urgency = 'normal'): int
    {
        $body = $this->encrypt($payload, self::b64d($p256dh), self::b64d($auth));
        $headers = [
            'Content-Type' => 'application/octet-stream',
            'Content-Encoding' => 'aes128gcm',
            'TTL' => (string) $ttl,
            'Urgency' => $urgency,
            'Authorization' => 'vapid t=' . $this->jwt($endpoint) . ', k=' . $this->publicKey,
        ];
        return ($this->transport)($endpoint, $headers, $body);
    }

    /** Corpo cifrado aes128gcm com um único registro (RFC 8291 seção 3.4). */
    public function encrypt(string $payload, string $uaPublic, string $authSecret, ?string $salt = null): string
    {
        if (strlen($uaPublic) !== 65 || $uaPublic[0] !== "\x04" || strlen($authSecret) !== 16) {
            throw new RuntimeException('Assinatura de push inválida.');
        }
        $local = openssl_pkey_new(['private_key_type' => OPENSSL_KEYTYPE_EC, 'curve_name' => 'prime256v1'] + ($this->opensslConf ? ['config' => $this->opensslConf] : []));
        if ($local === false) {
            throw new RuntimeException('OpenSSL não gerou a chave efêmera (verifique push.openssl_conf).');
        }
        $asPublic = self::rawPublic(openssl_pkey_get_details($local));
        $peer = openssl_pkey_get_public(self::pemFromRaw($uaPublic));
        $shared = $peer !== false ? openssl_pkey_derive($peer, $local, 32) : false;
        if ($shared === false) {
            throw new RuntimeException('Chave do aparelho inválida.');
        }
        $ikm = hash_hkdf('sha256', $shared, 32, "WebPush: info\0" . $uaPublic . $asPublic, $authSecret);
        $salt ??= random_bytes(16);
        $cek = hash_hkdf('sha256', $ikm, 16, "Content-Encoding: aes128gcm\0", $salt);
        $nonce = hash_hkdf('sha256', $ikm, 12, "Content-Encoding: nonce\0", $salt);
        $tag = '';
        $cipher = openssl_encrypt($payload . "\x02", 'aes-128-gcm', $cek, OPENSSL_RAW_DATA, $nonce, $tag, '', 16);
        if ($cipher === false) {
            throw new RuntimeException('Falha ao cifrar o push.');
        }
        return $salt . pack('N', 4096) . chr(65) . $asPublic . $cipher . $tag;
    }

    /** JWT ES256 do VAPID, com audiência na origem do serviço de push e validade de 12 h. */
    public function jwt(string $endpoint): string
    {
        $p = parse_url($endpoint);
        $aud = ($p['scheme'] ?? 'https') . '://' . ($p['host'] ?? '') . (isset($p['port']) ? ':' . $p['port'] : '');
        $data = self::b64e((string) json_encode(['typ' => 'JWT', 'alg' => 'ES256'])) . '.'
            . self::b64e((string) json_encode(['aud' => $aud, 'exp' => time() + 43200, 'sub' => $this->subject], JSON_UNESCAPED_SLASHES));
        if (!openssl_sign($data, $der, $this->privateKeyPem, OPENSSL_ALGO_SHA256)) {
            throw new RuntimeException('Falha ao assinar o VAPID.');
        }
        return $data . '.' . self::b64e(self::derToRaw($der));
    }

    /** @return array{public:string, private_pem:string} novo par VAPID */
    public static function generateKeys(?string $opensslConf = null): array
    {
        $cfg = ['private_key_type' => OPENSSL_KEYTYPE_EC, 'curve_name' => 'prime256v1'] + ($opensslConf ? ['config' => $opensslConf] : []);
        $key = openssl_pkey_new($cfg);
        if ($key === false || !openssl_pkey_export($key, $pem, null, $opensslConf ? ['config' => $opensslConf] : [])) {
            throw new RuntimeException('OpenSSL não gerou a chave. No Windows, informe o caminho do openssl.cnf.');
        }
        return ['public' => self::b64e(self::rawPublic(openssl_pkey_get_details($key))), 'private_pem' => $pem];
    }

    public static function b64e(string $bin): string
    {
        return rtrim(strtr(base64_encode($bin), '+/', '-_'), '=');
    }

    public static function b64d(string $s): string
    {
        return (string) base64_decode(strtr($s, '-_', '+/') . str_repeat('=', (4 - strlen($s) % 4) % 4), true);
    }

    private static function rawPublic(array|false $details): string
    {
        if (!is_array($details) || !isset($details['ec']['x'], $details['ec']['y'])) {
            return '';
        }
        return "\x04" . str_pad($details['ec']['x'], 32, "\0", STR_PAD_LEFT) . str_pad($details['ec']['y'], 32, "\0", STR_PAD_LEFT);
    }

    private static function pemFromRaw(string $raw): string
    {
        return "-----BEGIN PUBLIC KEY-----\n" . chunk_split(base64_encode(hex2bin(self::P256_SPKI_PREFIX) . $raw), 64, "\n") . "-----END PUBLIC KEY-----\n";
    }

    /** Assinatura ECDSA DER (SEQUENCE de dois INTEGER) para r||s de 64 bytes (JWS). */
    private static function derToRaw(string $der): string
    {
        $pos = 2;
        if ((ord($der[1]) & 0x80) !== 0) {
            $pos += ord($der[1]) & 0x7f;
        }
        $out = '';
        for ($i = 0; $i < 2; $i++) {
            $len = ord($der[$pos + 1]);
            $int = ltrim(substr($der, $pos + 2, $len), "\0");
            $out .= str_pad($int, 32, "\0", STR_PAD_LEFT);
            $pos += 2 + $len;
        }
        return $out;
    }

    /** @param array<string,string> $headers */
    private static function curl(string $url, array $headers, string $body): int
    {
        $ch = curl_init($url);
        curl_setopt_array($ch, [
            CURLOPT_POST => true,
            CURLOPT_POSTFIELDS => $body,
            CURLOPT_HTTPHEADER => array_map(static fn ($k, $v) => "$k: $v", array_keys($headers), $headers),
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_FOLLOWLOCATION => false,
            CURLOPT_CONNECTTIMEOUT => 5,
            CURLOPT_TIMEOUT => 10,
            CURLOPT_PROTOCOLS => CURLPROTO_HTTPS,
        ]);
        curl_exec($ch);
        $status = (int) curl_getinfo($ch, CURLINFO_RESPONSE_CODE);
        curl_close($ch);
        return $status;
    }
}

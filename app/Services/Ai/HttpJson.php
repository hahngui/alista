<?php
declare(strict_types=1);

namespace App\Services\Ai;

/**
 * POST JSON para APIs fixas e confiáveis (OpenAI, Anthropic, Resend). Nunca usar com URL de usuário:
 * páginas de terceiros passam por App\Services\Http\SafeHttpClient.
 */
class HttpJson
{
    /**
     * @param array<string,string> $headers
     * @return array{status:int, body:string}
     */
    public function post(string $url, array $headers, array $payload, float $timeoutSeconds): array
    {
        $ch = curl_init($url);
        $h = ['Content-Type: application/json'];
        foreach ($headers as $k => $v) {
            $h[] = $k . ': ' . $v;
        }
        curl_setopt_array($ch, [
            CURLOPT_POST => true,
            CURLOPT_POSTFIELDS => json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR),
            CURLOPT_HTTPHEADER => $h,
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_TIMEOUT_MS => (int) ($timeoutSeconds * 1000),
            CURLOPT_CONNECTTIMEOUT_MS => 4000,
            CURLOPT_PROTOCOLS => CURLPROTO_HTTPS,
            CURLOPT_FOLLOWLOCATION => false,
        ]);
        $body = curl_exec($ch);
        $errno = curl_errno($ch);
        $status = (int) curl_getinfo($ch, CURLINFO_RESPONSE_CODE);
        curl_close($ch);
        if ($body === false) {
            throw new \RuntimeException($errno === CURLE_OPERATION_TIMEDOUT ? 'timeout' : 'network');
        }
        return ['status' => $status, 'body' => (string) $body];
    }
}

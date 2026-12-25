<?php
declare(strict_types=1);

namespace App\Services\Mail;

/**
 * Resend pela API HTTP (PRD 15). Usa Idempotency-Key (válida 24 h no Resend); a deduplicação
 * longa fica em email_messages. Nunca registra corpo nem destinatário completo em log.
 */
final class ResendMailer implements Mailer
{
    public function __construct(private string $apiKey, private string $from, private int $timeout = 8)
    {
    }

    public function send(array $message): array
    {
        if ($this->apiKey === '') {
            return ['ok' => false, 'provider_id' => null, 'error' => 'resend.api_key ausente', 'retryable' => false];
        }
        $payload = json_encode([
            'from' => $this->from, 'to' => [$message['to']], 'subject' => $message['subject'],
            'html' => $message['html'], 'text' => $message['text'],
        ] + (!empty($message['headers']) ? ['headers' => $message['headers']] : []), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR);
        $ch = curl_init('https://api.resend.com/emails');
        curl_setopt_array($ch, [
            CURLOPT_POST => true,
            CURLOPT_POSTFIELDS => $payload,
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_TIMEOUT => $this->timeout,
            CURLOPT_CONNECTTIMEOUT => 4,
            CURLOPT_HTTPHEADER => [
                'Authorization: Bearer ' . $this->apiKey,
                'Content-Type: application/json',
                'Idempotency-Key: ' . $message['idempotency_key'],
                'User-Agent: alista-app',
            ],
        ]);
        $body = curl_exec($ch);
        $status = (int) curl_getinfo($ch, CURLINFO_RESPONSE_CODE);
        $err = curl_error($ch);
        curl_close($ch);
        if ($body === false) {
            return ['ok' => false, 'provider_id' => null, 'error' => 'rede: ' . $err, 'retryable' => true];
        }
        $data = json_decode((string) $body, true);
        if ($status >= 200 && $status < 300 && is_array($data) && isset($data['id'])) {
            return ['ok' => true, 'provider_id' => (string) $data['id'], 'error' => null, 'retryable' => false];
        }
        $msg = is_array($data) ? (string) ($data['name'] ?? $data['message'] ?? 'erro') : 'erro';
        return ['ok' => false, 'provider_id' => null, 'error' => "HTTP $status: " . mb_substr($msg, 0, 200), 'retryable' => $status === 429 || $status >= 500];
    }
}

<?php
declare(strict_types=1);

namespace App\Services\Mail;

use App\Core\Database;
use App\Core\Logger;

/**
 * Envio com registro em email_messages (PRD 15.1): uma chave de idempotência por mensagem,
 * dedup além das 24 h do Resend, identificador do provedor guardado para os webhooks (E6).
 * "Aceito pela API" não é "entregue": o status fica 'accepted' até um evento validado.
 */
final class EmailService
{
    public function __construct(private Database $db, private Mailer $mailer, private Logger $logger, private string $appUrl)
    {
    }

    public function appUrl(string $path = ''): string
    {
        return rtrim($this->appUrl, '/') . $path;
    }

    /**
     * @param array{to:string,subject:string,text:string,html?:string,headers?:array<string,string>} $message
     * @return bool aceito pelo provedor (ou já enviado antes com a mesma chave)
     */
    public function send(string $category, string $idempotencyKey, array $message, ?int $accountId = null): bool
    {
        $existing = $this->db->one('SELECT id, status FROM email_messages WHERE idempotency_key = ?', [$idempotencyKey]);
        if ($existing !== null && $existing['status'] !== 'pending' && $existing['status'] !== 'failed') {
            return true;
        }
        $id = $existing['id'] ?? $this->db->insert(
            'INSERT INTO email_messages (idempotency_key, category, to_email, account_id) VALUES (?, ?, ?, ?)',
            [$idempotencyKey, $category, $message['to'], $accountId],
        );
        $result = $this->mailer->send([
            'to' => $message['to'],
            'subject' => $message['subject'],
            'text' => $message['text'],
            'html' => $message['html'] ?? $this->htmlFromText($message['subject'], $message['text']),
            'idempotency_key' => $idempotencyKey,
            'headers' => $message['headers'] ?? [],
        ]);
        if ($result['ok']) {
            $this->db->run("UPDATE email_messages SET status = 'accepted', provider_id = ?, attempts = attempts + 1, sent_at = UTC_TIMESTAMP(6), last_error = NULL WHERE id = ?", [$result['provider_id'], $id]);
            return true;
        }
        $this->db->run("UPDATE email_messages SET status = 'failed', attempts = attempts + 1, last_error = ? WHERE id = ?", [mb_substr((string) $result['error'], 0, 500), $id]);
        $this->logger->warning('Falha ao enviar e-mail', ['category' => $category, 'message_id' => $id, 'error' => $result['error']]);
        return false;
    }

    /**
     * Mensagem com a marca a partir dos blocos (EmailContent).
     * @return array{to:string,subject:string,text:string,html:string}
     */
    public function compose(string $to, string $subject, EmailContent $content): array
    {
        return $content->toMessage($to, $subject, $this->appUrl);
    }

    /** HTML com a marca a partir de texto simples, para quem ainda não monta EmailContent. */
    public function htmlFromText(string $subject, string $text): string
    {
        return EmailLayout::render(EmailContent::fromText($text), $subject, $this->appUrl);
    }
}

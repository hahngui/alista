<?php
declare(strict_types=1);

namespace App\Services\Mail;

/**
 * Desenvolvimento local sem Resend: grava o texto e o HTML do e-mail em storage/private/dev-mail/
 * (fora de public e do Git). Recusa funcionar em produção.
 */
final class DevMailer implements Mailer
{
    public function __construct(private string $dir, private string $env)
    {
    }

    public function send(array $message): array
    {
        if ($this->env === 'production') {
            return ['ok' => false, 'provider_id' => null, 'error' => 'DevMailer não funciona em produção', 'retryable' => false];
        }
        if (!is_dir($this->dir)) {
            @mkdir($this->dir, 0770, true);
        }
        $id = 'dev_' . bin2hex(random_bytes(6));
        $base = $this->dir . '/' . gmdate('Ymd-His') . "-$id";
        @file_put_contents("$base.txt", "Para: {$message['to']}\nAssunto: {$message['subject']}\n\n{$message['text']}\n");
        @file_put_contents("$base.html", $message['html']);
        return ['ok' => true, 'provider_id' => $id, 'error' => null, 'retryable' => false];
    }
}

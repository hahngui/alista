<?php
declare(strict_types=1);

namespace App\Services\Mail;

/** Guarda as mensagens em memória (testes). */
final class MemoryMailer implements Mailer
{
    /** @var list<array<string,string>> */
    public array $sent = [];
    public bool $fail = false;

    public function send(array $message): array
    {
        if ($this->fail) {
            return ['ok' => false, 'provider_id' => null, 'error' => 'falha simulada', 'retryable' => true];
        }
        $this->sent[] = $message;
        return ['ok' => true, 'provider_id' => 'mem_' . count($this->sent), 'error' => null, 'retryable' => false];
    }

    /** @return array<string,string>|null */
    public function last(): ?array
    {
        return $this->sent === [] ? null : $this->sent[count($this->sent) - 1];
    }
}

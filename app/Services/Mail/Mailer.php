<?php
declare(strict_types=1);

namespace App\Services\Mail;

/** Envio de um e-mail. Implementações: ResendMailer (produção), MemoryMailer (testes), DevMailer (desenvolvimento). */
interface Mailer
{
    /**
     * @param array{to:string,subject:string,html:string,text:string,idempotency_key:string} $message
     * @return array{ok:bool,provider_id:?string,error:?string,retryable:bool}
     */
    public function send(array $message): array;
}

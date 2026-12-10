<?php
declare(strict_types=1);

namespace App\Services\Mail;

/**
 * Conteúdo de um e-mail em blocos, montado uma vez e entregue em duas formas:
 * texto simples (sempre enviado junto) e HTML com a marca (EmailLayout).
 *
 * Todo texto é escapado no HTML: nomes de grupo, perfil e pessoa vêm de usuários.
 *
 *   $msg = (new EmailContent('Seu código para entrar'))
 *       ->paragraph('Use o código abaixo.')->code('123456')
 *       ->button('Abrir A Lista', $url)->note('Vale por 10 minutos.')
 *       ->toMessage($to, 'Seu código de acesso', $appUrl);
 */
final class EmailContent
{
    /** @var list<array{type:string,text?:string,url?:string,label?:string}> */
    private array $blocks = [];
    /** @var list<array{label:string,url:string}> */
    private array $footerLinks = [];
    private ?string $footerNote = null;

    /** @param string|null $preheader linha que aparece ao lado do assunto na caixa de entrada */
    public function __construct(private ?string $heading = null, private ?string $preheader = null)
    {
    }

    public function paragraph(string $text): self
    {
        $this->blocks[] = ['type' => 'p', 'text' => $text];
        return $this;
    }

    /** Código de acesso em destaque, fácil de ler e de copiar (sem espaços inseridos). */
    public function code(string $code): self
    {
        $this->blocks[] = ['type' => 'code', 'text' => $code];
        return $this;
    }

    /** Botão principal. No texto simples vira "Rótulo: endereço"; no HTML, botão e o endereço por extenso logo abaixo. */
    public function button(string $label, string $url): self
    {
        $this->blocks[] = ['type' => 'button', 'label' => $label, 'url' => $url];
        return $this;
    }

    /** Texto auxiliar menor (validade, segurança). */
    public function note(string $text): self
    {
        $this->blocks[] = ['type' => 'note', 'text' => $text];
        return $this;
    }

    public function footerLink(string $label, string $url): self
    {
        $this->footerLinks[] = ['label' => $label, 'url' => $url];
        return $this;
    }

    public function footerNote(string $text): self
    {
        $this->footerNote = $text;
        return $this;
    }

    public function heading(): ?string
    {
        return $this->heading;
    }

    public function preheader(): ?string
    {
        return $this->preheader;
    }

    /** @return list<array{type:string,text?:string,url?:string,label?:string}> */
    public function blocks(): array
    {
        return $this->blocks;
    }

    /** @return list<array{label:string,url:string}> */
    public function footerLinks(): array
    {
        return $this->footerLinks;
    }

    public function footerNoteText(): ?string
    {
        return $this->footerNote;
    }

    public function text(): string
    {
        $parts = [];
        if ($this->heading !== null) {
            $parts[] = $this->heading;
        }
        foreach ($this->blocks as $b) {
            $parts[] = match ($b['type']) {
                'button' => $b['label'] . ":\n" . $b['url'],
                default => (string) $b['text'],
            };
        }
        $foot = [];
        if ($this->footerNote !== null) {
            $foot[] = $this->footerNote;
        }
        foreach ($this->footerLinks as $l) {
            $foot[] = $l['label'] . ': ' . $l['url'];
        }
        if ($foot !== []) {
            $parts[] = "--\n" . implode("\n", $foot);
        }
        return implode("\n\n", $parts);
    }

    /** @return array{to:string,subject:string,text:string,html:string} */
    public function toMessage(string $to, string $subject, string $appUrl): array
    {
        return ['to' => $to, 'subject' => $subject, 'text' => $this->text(), 'html' => EmailLayout::render($this, $subject, $appUrl)];
    }

    /** Converte texto simples antigo em blocos: parágrafos e links soltos viram botão. */
    public static function fromText(string $text): self
    {
        $c = new self();
        foreach (preg_split("/\n{2,}/", trim($text)) ?: [] as $p) {
            $p = trim($p);
            if (preg_match('~^(?:(.{1,40}):\s*)?(https?://\S+)$~u', $p, $m)) {
                $c->button($m[1] !== '' ? $m[1] : 'Abrir A Lista', $m[2]);
            } else {
                $c->paragraph($p);
            }
        }
        return $c;
    }
}

<?php
declare(strict_types=1);

namespace Tests\Unit;

use App\Services\Mail\EmailContent;
use Tests\TestCase;

final class EmailLayoutTest extends TestCase
{
    public function testBrandedHtmlAndPlainText(): void
    {
        $m = (new EmailContent('Seu código de acesso', 'Vale por 10 minutos'))
            ->paragraph('Use este código:')->code('123456')
            ->button('Abrir A Lista', 'https://alista.test/entrar')
            ->footerLink('Preferências', 'https://alista.test/avisos/preferencias')
            ->toMessage('ana@exemplo.test', 'Seu código de acesso', 'https://alista.test');

        $this->assertContains('123456', $m['text']);
        $this->assertContains("Abrir A Lista:\nhttps://alista.test/entrar", $m['text']);
        $this->assertContains('Preferências: https://alista.test/avisos/preferencias', $m['text']);

        $h = $m['html'];
        $this->assertContains('https://alista.test/alista/assets/logo_horizontal_negativa_cor_460px.png', $h);
        $this->assertContains('alt="A Lista"', $h);
        $this->assertContains('prefers-color-scheme:dark', $h);
        $this->assertContains('#b83b32', $h);
        $this->assertContains('lang="pt-BR"', $h);
        $this->assertNotContains('<svg', $h);
    }

    public function testUserTextIsEscaped(): void
    {
        $m = (new EmailContent('Grupo <b>x</b>'))->paragraph('Família "<script>alert(1)</script>"')
            ->toMessage('a@exemplo.test', 'Assunto <i>', 'https://alista.test');
        $this->assertNotContains('<script>', $m['html']);
        $this->assertNotContains('<b>x</b>', $m['html']);
        $this->assertContains('&lt;script&gt;', $m['html']);
    }

    public function testPlainTextFallbackTurnsLinksIntoButtons(): void
    {
        $c = EmailContent::fromText("Olá!\n\nAbrir: https://alista.test/avisos\n\nFim.");
        $types = array_column($c->blocks(), 'type');
        $this->assertSame(['p', 'button', 'p'], $types);
    }
}

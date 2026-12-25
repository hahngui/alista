<?php
declare(strict_types=1);

namespace Tests\Unit;

use App\Services\Import\Money;
use App\Services\Import\PageExtractor;
use Tests\TestCase;

/** PRD 5.2, 5.4; CA-08, CA-13, CA-14, CA-15, CA-16. */
final class PageExtractorTest extends TestCase
{
    private function page(string $name, string $url = 'https://www.lojaexemplo.test/p/1'): array
    {
        return (new PageExtractor())->extract((string) file_get_contents(ALISTA_ROOT . '/tests/fixtures/pages/' . $name), $url);
    }

    public function testJsonLdProductWithOffer(): void
    {
        $r = $this->page('produto-jsonld.html');
        $this->assertSame('jsonld', $r['method']);
        $this->assertSame(1, count($r['candidates']));
        $c = $r['candidates'][0];
        $this->assertSame('Fone de Ouvido Sem Fio XB-200', $c['title']);
        $this->assertSame(39990, $c['price']['cents']);
        $this->assertSame('BRL', $c['price']['currency']);
        $this->assertSame('exact', $c['price']['kind']);
        $this->assertSame('in_stock', $c['availability']);
        $this->assertSame('Sonora', $c['brand']);
        $this->assertSame('Preto', $c['color']);
        $this->assertSame('https://www.lojaexemplo.test/img/xb200-1.jpg', $c['images'][0]);
        $this->assertSame('Loja Exemplo', $c['merchant']);
        $this->assertSame('jsonld', $c['evidence']['price'][0]);
        // Parcela e Pix rotulados à parte, sem virar o preço total.
        $this->assertContains('10x', (string) $c['price']['installments']);
        $this->assertSame('pix', $c['price_alternatives'][0]['condition']);
        $this->assertSame(37990, $c['price_alternatives'][0]['cents']);
        // Script da página nunca entra no texto usado pela IA.
        $this->assertNotContains('alert(', $r['text']);
        $this->assertFalse($r['blocked']);
    }

    public function testVariantsBecomeCandidates(): void
    {
        $r = $this->page('variantes.html');
        $this->assertSame(2, count($r['candidates']));
        $this->assertSame('Azul', $r['candidates'][0]['color']);
        $this->assertSame('G', $r['candidates'][1]['size']);
        $this->assertSame(7990, $r['candidates'][1]['price']['cents']);
    }

    public function testOpenGraphOnlyWithLatin1(): void
    {
        $r = $this->page('so-og.html', 'https://editora.test/livro');
        $c = $r['candidates'][0];
        $this->assertSame('opengraph', $r['method']);
        $this->assertSame('A Casa - Romance', $c['title']);
        $this->assertSame(5490, $c['price']['cents']);
        $this->assertSame('https://img.editora.test/a-casa.png', $c['images'][0]);
    }

    public function testForeignCurrencyRangeIsPreserved(): void
    {
        $c = $this->page('estrangeiro-faixa.html')['candidates'][0];
        $this->assertSame('USD', $c['price']['currency']);
        $this->assertSame('range', $c['price']['kind']);
        $this->assertSame(8999, $c['price']['cents']);
        $this->assertSame(12999, $c['price']['max_cents']);
    }

    public function testInstallmentIsNeverTotal(): void
    {
        $c = $this->page('parcela.html')['candidates'][0];
        $this->assertSame('to_check', $c['price']['kind']);
    }

    public function testBlockedPage(): void
    {
        $this->assertTrue($this->page('bloqueado.html')['blocked']);
    }

    public function testMoney(): void
    {
        $this->assertSame(129990, Money::toCents('R$ 1.299,90', 'BRL'));
        $this->assertSame(129990, Money::toCents('1,299.90', 'USD'));
        $this->assertSame(3990, Money::toCents('39,9', 'BRL'));
        $this->assertSame(150000, Money::toCents('1.500', 'BRL'));
        $this->assertSame(null, Money::toCents('', 'BRL'));
        $this->assertSame(null, Money::toCents('grátis?', 'BRL'));
        $this->assertSame(1500, Money::toCents('1500', 'JPY'));
        $this->assertSame('R$ 1.299,90', Money::format(129990, 'BRL'));
        $this->assertSame('US$ 89,99', Money::format(8999, 'USD'));
        $this->assertSame('Sem preço', Money::format(null, null));
    }

    /** O título da página de verificação da loja não pode virar o nome do desejo. */
    public function testChallengePageIsNotAProduct(): void
    {
        foreach (['Attention Required! | Cloudflare', 'Just a moment...', 'Robot Check'] as $title) {
            $r = (new PageExtractor())->extract("<html><head><title>$title</title></head><body>Aguarde.</body></html>", 'https://loja.test/p');
            $this->assertTrue($r['blocked']);
            $this->assertSame([], $r['candidates']);
        }
    }
}

<?php
declare(strict_types=1);

namespace Tests\Database;

use App\Services\MediaService;
use App\Services\WishInput;
use Tests\DatabaseTestCase;
use Tests\Support\Browser;

/** Revisão de 25/12/2026 na lista, no cadastro, nos links e nos preços. */
final class WishReviewTest extends DatabaseTestCase
{
    private const string LINK = 'https://loja.exemplo.com.br/cafeteira';

    public function setUp(): void
    {
        parent::setUp();
        $_SESSION = [];
    }

    /** @return array{0:Browser,1:int,2:int,3:int} navegador, desejo, conta de Ana, grupo */
    private function published(array $fields = []): array
    {
        $ana = $this->makeAccount('Ana');
        $bia = $this->makeAccount('Bia');
        $group = $this->makeGroup($ana, [$bia]);
        foreach ([$ana, $bia] as $x) {
            $this->database->run('INSERT INTO group_profiles (group_id, profile_id, added_by) VALUES (?, ?, ?)', [$group, $this->personalProfile($x), $x]);
        }
        $a = new Browser($this->database);
        $a->login('ana@exemplo.test');
        $id = $this->draft($a, 'Cafeteira');
        $res = $a->post("/desejos/$id", $fields + $this->form($group));
        $this->assertSame(303, $res->status);
        return [$a, $id, $ana, $group];
    }

    private function form(int $group): array
    {
        return ['intent' => 'publish', 'title' => 'Cafeteira', 'type' => 'product', 'quantity' => '1', 'alternatives' => 'unanswered', 'manual_currency' => 'BRL', 'groups' => [(string) $group]];
    }

    private function draft(Browser $a, string $title): int
    {
        preg_match('~/desejos/(\d+)/editar~', $a->post('/minha-lista/manual', ['title' => $title])->headers['Location'], $m);
        return (int) $m[1];
    }


    public function testPriceWithoutCentsIsReais(): void
    {
        foreach (['300' => 30000, '1.500' => 150000, '89,90' => 8990, 'R$ 1.299,00' => 129900, '45.50' => 4550] as $typed => $cents) {
            [$d, $errors] = WishInput::validate(['title' => 'Bola', 'manual_price' => (string) $typed]);
            $this->assertSame([], $errors);
            $this->assertSame($cents, $d['manual_price_cents'], (string) $typed);
        }
    }

    public function testLinksWithoutSchemeOrWithAccents(): void
    {
        $this->assertSame('ver https://www.loja.com.br/tenis', WishInput::completeLinks('ver www.loja.com.br/tenis'));
        $this->assertSame('https://loja.com.br/caf%C3%A9', WishInput::completeLinks('loja.com.br/café'));
        $this->assertSame('ana@loja.com.br quer 1.5 kg', WishInput::completeLinks('ana@loja.com.br quer 1.5 kg'));
        [$d, $errors] = WishInput::validate(['title' => 'Bola', 'source_url' => 'loja.com.br/bola']);
        $this->assertSame([], $errors);
        $this->assertSame('https://loja.com.br/bola', $d['source_url']);
    }

    /** O link digitado no desejo aparece para a família em "Onde comprar"; trocar troca, apagar tira. */
    public function testWishLinkIsShownAsStore(): void
    {
        [$a, $id, , $group] = $this->published(['source_url' => self::LINK]);
        $urls = fn (): array => array_column($this->database->all('SELECT url FROM offers WHERE wish_id = ?', [$id]), 'url');
        $this->assertSame([self::LINK], $urls());
        $b = new Browser($this->database, $a->mail, '198.51.100.20');
        $b->login('bia@exemplo.test', 'Bia');
        $this->assertContains(self::LINK, $b->get("/desejos/$id")->body);
        $a->post("/desejos/$id", ['source_url' => self::LINK . '-nova'] + $this->form($group));
        $this->assertSame([self::LINK . '-nova'], $urls());
    }

    /** Loja acompanhada por alguém pode ser retirada, e sempre sobra uma só principal. */
    public function testRemovingWatchedStoreKeepsOnePrimary(): void
    {
        [$a, $id, $ana] = $this->published(['source_url' => self::LINK]);
        $a->post("/desejos/$id/ofertas", ['offer_url' => 'outra.com.br/cafeteira', 'offer_price' => '300', 'offer_currency' => 'BRL']);
        $this->assertSame(30000, (int) $this->database->scalar('SELECT price_cents FROM offers WHERE wish_id = ? AND url LIKE ?', [$id, '%outra%']));
        $first = (int) $this->database->scalar('SELECT id FROM offers WHERE wish_id = ? AND is_primary = 1', [$id]);
        $this->database->run("INSERT INTO price_watches (account_id, offer_id, mode, channel, active) VALUES (?, ?, 'restock', 'app', 1)", [$ana, $first]);
        $this->assertSame(303, $a->post("/desejos/$id/ofertas/$first/remover")->status);
        $this->assertSame(1, (int) $this->database->scalar('SELECT COUNT(*) FROM offers WHERE wish_id = ?', [$id]));
        $this->assertSame(1, (int) $this->database->scalar('SELECT COUNT(*) FROM offers WHERE wish_id = ? AND is_primary = 1', [$id]));
        $this->assertSame(1, substr_count($a->get('/minha-lista')->body, 'id="desejo-' . $id . '"'));
    }

    public function testInvalidStorePriceKeepsWhatWasTyped(): void
    {
        [$a, $id] = $this->published();
        $a->post("/desejos/$id/ofertas", ['offer_url' => 'https://outra.com.br/x', 'offer_price' => 'barato', 'offer_currency' => 'BRL']);
        $this->assertSame(0, (int) $this->database->scalar('SELECT COUNT(*) FROM offers WHERE wish_id = ?', [$id]));
        $this->assertContains('value="https://outra.com.br/x"', $a->get("/desejos/$id/editar")->body);
    }

    /** Diminuir abaixo do que já chegou mostra erro no campo, sem gravar nada pela metade. */
    public function testQuantityBelowReceivedIsFieldError(): void
    {
        [$a, $id, , $group] = $this->published(['quantity' => '3']);
        $units = $this->unitsOf($id);
        $this->database->run('UPDATE wishes SET quantity_received = 2 WHERE id = ?', [$id]);
        foreach (array_slice($units, 0, 2) as $u) {
            $this->database->run("UPDATE wish_units SET status = 'received' WHERE id = ?", [is_array($u) ? $u['id'] : $u]);
        }
        $res = $a->post("/desejos/$id", ['title' => 'Outro nome', 'quantity' => '1'] + $this->form($group));
        $this->assertContains('/editar', $res->headers['Location']);
        $this->assertContains('Você já registrou 2 de recebimento', $a->get("/desejos/$id/editar")->body);
        $this->assertSame('Cafeteira', $this->database->scalar('SELECT title FROM wishes WHERE id = ?', [$id]));
        $this->assertSame(3, (int) $this->database->scalar('SELECT quantity_requested FROM wishes WHERE id = ?', [$id]));
    }

    public function testFinishLaterWithoutNameDoesNotTrap(): void
    {
        $this->makeAccount('Ana');
        $a = new Browser($this->database);
        $a->login('ana@exemplo.test');
        $id = $this->draft($a, 'Bola');
        $v = (string) $this->database->scalar('SELECT draft_version FROM wishes WHERE id = ?', [$id]);
        $res = $a->post("/desejos/$id", ['intent' => 'draft', 'title' => '', 'version' => $v]);
        $this->assertSame(303, $res->status);
        $this->assertSame('draft', $this->database->scalar('SELECT status FROM wishes WHERE id = ?', [$id]));
    }

    public function testPriceTargetMustBeBelowCurrent(): void
    {
        [$a, $id] = $this->published();
        $a->post("/desejos/$id/ofertas", ['offer_url' => 'https://outra.com.br/x', 'offer_price' => '300', 'offer_currency' => 'BRL']);
        $offer = (string) $this->database->scalar('SELECT id FROM offers WHERE wish_id = ?', [$id]);
        $form = ['oferta' => $offer, 'mode' => 'target', 'channel' => 'app'];
        $this->assertContains('/precos/novo', $a->post('/precos', ['target' => '350'] + $form)->headers['Location']);
        $this->assertContains('Digite um valor menor', $a->get('/precos/novo?oferta=' . $offer)->body);
        $this->assertSame(303, $a->post('/precos', ['target' => '250'] + $form)->status);
        $this->assertSame(25000, (int) $this->database->scalar('SELECT target_cents FROM price_watches WHERE offer_id = ?', [$offer]));
        $this->assertContains('R$', $a->get('/precos')->body);
        $this->assertContains('Salvar aviso', $a->get('/precos/novo?oferta=' . $offer)->body);
    }

    /** Foto deitada do celular (EXIF 6) sai em pé, e a cópia do desejo tem arquivo próprio. */
    public function testPhotoIsRotatedAndDuplicated(): void
    {
        $im = imagecreatetruecolor(80, 40);
        ob_start();
        imagejpeg($im);
        $jpeg = (string) ob_get_clean();
        $tiff = "II*\0" . pack('V', 8) . pack('v', 1) . pack('vvVvv', 0x0112, 3, 1, 6, 0) . pack('V', 0);
        $exif = "Exif\0\0" . $tiff;
        $jpeg = substr($jpeg, 0, 2) . "\xFF\xE1" . pack('n', strlen($exif) + 2) . $exif . substr($jpeg, 2);
        $this->assertSame(6, MediaService::jpegOrientation($jpeg));
        $ana = $this->makeAccount('Ana');
        $dir = sys_get_temp_dir() . '/alista-midia-' . bin2hex(random_bytes(4));
        $media = new MediaService($this->database, $dir);
        $m = $media->store($ana, $jpeg, 'main');
        $row = $media->find((int) $m['id']);
        $this->assertSame([40, 80], [(int) $row['width'], (int) $row['height']]);
        $copy = $media->find((int) $media->duplicate((int) $m['id'], $ana));
        $this->assertTrue($media->path($copy) !== $media->path($row));
        $this->assertTrue(is_file($media->path($copy)));
    }

    public function testBatchReviewReturnsToBatch(): void
    {
        $this->makeAccount('Ana');
        $a = new Browser($this->database);
        $a->login('ana@exemplo.test');
        $res = $a->post('/minha-lista/importar', ['link' => "www.loja.com.br/a\nwww.loja.com.br/b"]);
        $batch = $res->headers['Location'];
        $this->assertContains('/minha-lista/lote/', $batch);
        $id = (int) $this->database->scalar('SELECT MIN(id) FROM wishes');
        $this->assertContains('name="volta" value="' . $batch . '"', $a->get("/desejos/$id/editar?volta=$batch")->body);
        $res = $a->post("/desejos/$id", ['intent' => 'publish', 'title' => 'Bola', 'type' => 'product', 'quantity' => '1', 'alternatives' => 'unanswered', 'manual_currency' => 'BRL', 'volta' => $batch, 'version' => (string) $this->database->scalar('SELECT draft_version FROM wishes WHERE id = ?', [$id])]);
        $this->assertSame($batch, $res->headers['Location']);
        $this->assertContains('Salvo na lista', $a->get($batch)->body);
    }
}

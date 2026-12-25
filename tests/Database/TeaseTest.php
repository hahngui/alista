<?php
declare(strict_types=1);

namespace Tests\Database;

use Tests\DatabaseTestCase;
use Tests\Support\Browser;

/** Provocações pelo WhatsApp: prévias públicas sem nenhum sinal de reserva (PRD 3.1). */
final class TeaseTest extends DatabaseTestCase
{
    public function setUp(): void
    {
        parent::setUp();
        $_SESSION = [];
    }

    /** Ana publica um desejo no grupo com Bia. @return array{0:Browser,1:Browser,2:int,3:int,4:int} */
    private function published(): array
    {
        $ana = $this->makeAccount('Ana');
        $this->database->run("UPDATE profiles SET display_name = 'Ana Souza' WHERE account_id = ?", [$ana]);
        $bia = $this->makeAccount('Bia');
        $group = $this->makeGroup($ana, [$bia]);
        foreach ([$ana, $bia] as $acc) {
            $this->database->run('INSERT INTO group_profiles (group_id, profile_id, added_by) VALUES (?, ?, ?)', [$group, $this->personalProfile($acc), $acc]);
        }
        $a = new Browser($this->database);
        $a->login('ana@exemplo.test', 'Ana');
        $res = $a->post('/minha-lista/manual', ['title' => 'Bicicleta azul']);
        preg_match('~/desejos/(\d+)/editar~', $res->headers['Location'], $m);
        $wish = (int) $m[1];
        $a->post("/desejos/$wish", ['intent' => 'publish', 'title' => 'Bicicleta azul', 'type' => 'product', 'quantity' => '1', 'alternatives' => 'similar', 'groups' => [(string) $group]]);
        $b = new Browser($this->database, $a->mail, '198.51.100.20');
        $b->login('bia@exemplo.test', 'Bia');
        return [$a, $b, $wish, $ana, $group];
    }

    /** Extrai o link público de dentro do href do WhatsApp. */
    private static function linkFrom(string $html, string $prefix): string
    {
        preg_match_all('~href="https://wa\.me/\?text=([^"]+)"~', $html, $m);
        foreach ($m[1] as $enc) {
            $text = rawurldecode(html_entity_decode($enc));
            if (preg_match('~https://alista\.test(' . preg_quote($prefix, '~') . '\S*)~', $text, $u)) {
                return $u[1];
            }
        }
        return '';
    }

    public function testOwnerSendsWishAndPreviewNeverChangesWithReservation(): void
    {
        [$a, $b, $wish] = $this->published();
        $a->get("/desejos/$wish"); // consome o aviso de "publicado"
        $page = $a->get("/desejos/$wish")->body;
        $this->assertContains('Provocar', $page);
        $this->assertContains(rawurlencode('Tô só esperando você comprar'), $page);
        $path = self::linkFrom($page, '/p/d');
        $this->assertTrue($path !== '', 'link público no WhatsApp');

        $anon = new Browser($this->database, null, '192.0.2.50');
        $before = $anon->get($path);
        $this->assertSame(200, $before->status);
        $this->assertContains('og:title" content="Ana quer ganhar: Bicicleta azul"', $before->body);
        $this->assertContains('og:image" content="https://alista.test/alista/assets/', $before->body);
        $this->assertContains('noindex', $before->body);

        // Quem já está no grupo vai direto ao desejo.
        $this->assertSame("/desejos/$wish", $b->get($path)->headers['Location'] ?? '');
        $this->assertSame("/desejos/$wish", $a->get($path)->headers['Location'] ?? '');

        // Reserva não muda nada na prévia (nem para o dono, que é quem manda o link).
        $b->post("/desejos/$wish/reservar", ['_idem' => 'chave-tease', 'quantidade' => '1']);
        $this->assertSame(1, (int) $this->database->scalar("SELECT COUNT(*) FROM reservations WHERE status = 'reserved'"));
        $after = (new Browser($this->database, null, '192.0.2.50'))->get($path);
        $this->assertSame(self::stable($before->body), self::stable($after->body));
        $this->assertSame(self::stable($page), self::stable($a->get("/desejos/$wish")->body));
    }

    public function testTamperedOrWithdrawnLinksStopWorking(): void
    {
        [$a, , $wish] = $this->published();
        $path = self::linkFrom($a->get("/desejos/$wish")->body, '/p/d');
        $anon = new Browser($this->database, null, '192.0.2.50');
        $this->assertSame(404, $anon->get(substr($path, 0, -1) . (str_ends_with($path, 'A') ? 'B' : 'A'))->status);
        $other = (int) $wish + 1;
        $this->assertSame(404, $anon->get(preg_replace('~/p/d\d+~', '/p/d' . $other, $path))->status);
        $this->assertSame(404, $anon->get($path . '/imagem')->status); // sem foto

        $a->post("/desejos/$wish/arquivar", []);
        $gone = $anon->get($path);
        $this->assertSame(404, $gone->status);
        $this->assertContains('não está mais na lista', $gone->body);
        $this->assertNotContains('Bicicleta', $gone->body);
    }

    public function testUnsharedWishHasNoButton(): void
    {
        $this->makeAccount('Caio');
        $c = new Browser($this->database);
        $c->login('caio@exemplo.test', 'Caio');
        $res = $c->post('/minha-lista/manual', ['title' => 'Segredo']);
        preg_match('~/desejos/(\d+)/editar~', $res->headers['Location'], $m);
        $c->post('/desejos/' . $m[1], ['intent' => 'publish', 'title' => 'Segredo', 'type' => 'product', 'quantity' => '1', 'alternatives' => 'similar']);
        $this->assertNotContains('data-al-tease', $c->get('/desejos/' . $m[1])->body);
        $this->assertNotContains('data-al-tease', $c->get('/minha-lista')->body);
    }

    public function testListLinkAndGiverSurprise(): void
    {
        [$a, $b, $wish] = $this->published();
        $list = $a->get('/minha-lista')->body;
        $path = self::linkFrom($list, '/p/l');
        $this->assertTrue($path !== '', 'link da lista');
        $anon = new Browser($this->database, null, '192.0.2.50');
        $page = $anon->get($path);
        $this->assertSame(200, $page->status);
        $this->assertContains('A lista de presentes de Ana', $page->body);
        $this->assertContains('Bicicleta azul', $page->body);
        $this->assertSame('/minha-lista', $a->get($path)->headers['Location'] ?? '');
        // Quem já é da família vai direto à lista, sem ouvir que "ainda não participa".
        preg_match('~/p/l(\d+)~', $path, $id);
        $this->assertSame('/familia/perfis/' . $id[1], $b->get($path)->headers['Location'] ?? '');

        $b->post("/desejos/$wish/reservar", ['_idem' => 'chave-tease-2', 'quantidade' => '1']);
        $mine = $b->get('/vou-presentear')->body;
        $surprise = self::linkFrom($mine, '/surpresa');
        $this->assertSame('/surpresa', $surprise);
        $this->assertContains(rawurlencode('Já escolhi seu presente, Ana'), $mine);
        // A mensagem de quem presenteia não leva nada do desejo.
        preg_match_all('~href="(https://wa\.me/[^"]+)"~', $mine, $m);
        foreach ($m[1] as $href) {
            $this->assertNotContains('Bicicleta', rawurldecode(html_entity_decode($href)));
            $this->assertNotContains('/p/', rawurldecode(html_entity_decode($href)));
        }
        $s = $anon->get('/surpresa');
        $this->assertSame(200, $s->status);
        $this->assertContains('og:title" content="Tem surpresa chegando', $s->body);
        $this->assertNotContains('Bicicleta', $s->body);
        $this->assertNotContains('Ana', $s->body);
    }

    private static function stable(string $html): string
    {
        $html = (string) preg_replace('/\b([a-z]+)-\d+\b/', '$1-N', $html);
        return (string) preg_replace('/name="(_csrf|_idem|csrf-token)" (value|content)="[^"]*"/', '', (string) preg_replace('/<meta name="csrf-token" content="[^"]*">/', '', $html));
    }
}

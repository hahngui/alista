<?php
declare(strict_types=1);

namespace Tests\Database;

use Tests\DatabaseTestCase;
use Tests\Support\Browser;

/** Auditoria de UX dez/2026, itens P0 (U01 a U05): nada vai para o perfil errado, nada some em silêncio. */
final class AuditP0Test extends DatabaseTestCase
{
    public function setUp(): void
    {
        parent::setUp();
        $_SESSION = [];
    }

    private function wishCount(): int
    {
        return (int) $this->database->scalar('SELECT COUNT(*) FROM wishes');
    }

    /** @return array{0:Browser,1:int,2:int} navegador da Ana, perfil pessoal, perfil administrado */
    private function anaWithManaged(): array
    {
        $ana = $this->makeAccount('Ana');
        $a = new Browser($this->database);
        $a->login('ana@exemplo.test');
        $a->post('/meu-perfil/perfis', ['name' => 'João Pedro']);
        $personal = $this->personalProfile($ana);
        $managed = (int) $this->database->scalar("SELECT id FROM profiles WHERE kind = 'managed' AND display_name = 'João Pedro'");
        return [$a, $personal, $managed];
    }

    public function testU01ProfileChangedInAnotherTabBlocksWriteAndKeepsText(): void
    {
        [$a, $personal, $managed] = $this->anaWithManaged();
        $page = $a->get('/minha-lista/novo')->body;
        $this->assertContains('name="perfil" value="' . $personal . '"', $page);
        $this->assertContains('Na <strong>sua</strong> lista', $page);

        // Outra aba passa a atuar como João Pedro.
        $a->post('/meu-perfil/perfis/atuar', ['profile_id' => (string) $managed]);
        $before = $this->wishCount();
        $res = $a->post('/minha-lista/importar', ['link' => 'Caderno para mim', 'perfil' => (string) $personal]);
        $this->assertSame(409, $res->status);
        $this->assertContains('O perfil mudou em outra aba. Este desejo ainda não foi salvo.', $res->body);
        $this->assertContains('Caderno para mim', $res->body);
        $this->assertSame($before, $this->wishCount());

        // A pessoa escolhe o destino: um único rascunho, no perfil confirmado.
        $res = $a->post('/minha-lista/importar', ['link' => 'Caderno para mim', 'perfil' => (string) $personal, 'destino' => (string) $personal]);
        $this->assertSame(303, $res->status);
        $this->assertSame($before + 1, $this->wishCount());
        $this->assertSame($personal, (int) $this->database->scalar("SELECT profile_id FROM wishes WHERE title = 'Caderno para mim'"));
        $this->assertSame((string) $personal, (string) json_decode($a->request('GET', '/meu-perfil/em-uso', [], ['accept' => 'application/json'])->body, true)['profile']);

        // Na direção contrária, o nome do perfil administrado aparece no título.
        $a->post('/meu-perfil/perfis/atuar', ['profile_id' => (string) $managed]);
        $this->assertContains('O que João Pedro quer ganhar?', $a->get('/minha-lista/novo')->body);
        $res = $a->post('/minha-lista/manual', ['title' => 'Bola', 'perfil' => (string) $personal]);
        $this->assertSame(409, $res->status);
        $this->assertSame($before + 1, $this->wishCount());
    }

    public function testU02UncheckedGroupStaysUncheckedAfterDeferringAndNobodySeesIt(): void
    {
        $ana = $this->makeAccount('Ana');
        $bia = $this->makeAccount('Bia');
        $g = $this->makeGroup($ana, [$bia]);
        foreach ([$ana, $bia] as $acc) {
            $this->database->run('INSERT INTO group_profiles (group_id, profile_id, added_by) VALUES (?, ?, ?)', [$g, $this->personalProfile($acc), $acc]);
        }
        $a = new Browser($this->database);
        $a->login('ana@exemplo.test');
        preg_match('~/desejos/(\d+)/editar~', $a->post('/minha-lista/manual', ['title' => 'Aula de cerâmica'])->headers['Location'], $m);
        $id = (int) $m[1];
        $page = $a->get("/desejos/$id/editar")->body;
        $this->assertSame(1, preg_match_all('~name="groups\[\]" value="\d+" checked~', $page)); // padrão: todos os grupos

        // Desmarca o único grupo e toca em "Terminar depois".
        $res = $a->post("/desejos/$id", ['intent' => 'draft', 'title' => 'Aula de cerâmica', 'type' => 'experience', 'quantity' => '1', 'groups_sent' => '1']);
        $this->assertSame('/minha-lista?ver=draft', $res->headers['Location']);
        $page = $a->get("/desejos/$id/editar")->body;
        $this->assertSame(0, preg_match_all('~name="groups\[\]" value="\d+" checked~', $page));
        $this->assertContains('Quem vai ver: <strong data-al-who-text>Só você', $page);
        $this->assertContains('Salvar só para mim', $page);
        $this->assertSame(0, (int) $this->database->scalar('SELECT COUNT(*) FROM wish_shares WHERE wish_id = ?', [$id]));

        // Autosave também guarda a escolha (marcar de novo), ainda sem dar acesso.
        $v = (string) $this->database->scalar('SELECT draft_version FROM wishes WHERE id = ?', [$id]);
        $a->request('POST', "/desejos/$id/rascunho", ['title' => 'Aula de cerâmica', 'version' => $v, 'groups_sent' => '1', 'groups' => [(string) $g]], ['accept' => 'application/json']);
        $this->assertSame(1, preg_match_all('~name="groups\[\]" value="\d+" checked~', $a->get("/desejos/$id/editar")->body));
        $this->assertSame(0, (int) $this->database->scalar('SELECT COUNT(*) FROM wish_shares WHERE wish_id = ?', [$id]));
        $b = new Browser($this->database, $a->mail, '198.51.100.20');
        $b->login('bia@exemplo.test', 'Bia');
        $this->assertSame(404, $b->get("/desejos/$id")->status);
    }

    public function testU03InvalidPriceIsNotReportedAsSavedAndKeepsPreviousValue(): void
    {
        $this->makeAccount('Ana');
        $a = new Browser($this->database);
        $a->login('ana@exemplo.test');
        preg_match('~/desejos/(\d+)/editar~', $a->post('/minha-lista/manual', ['title' => 'Fone'])->headers['Location'], $m);
        $id = (int) $m[1];
        $v = fn (): string => (string) $this->database->scalar('SELECT draft_version FROM wishes WHERE id = ?', [$id]);
        $ok = json_decode($a->request('POST', "/desejos/$id/rascunho", ['title' => 'Fone', 'manual_price' => '189,90', 'version' => $v()], ['accept' => 'application/json'])->body, true);
        $this->assertSame(true, $ok['saved']);
        $bad = json_decode($a->request('POST', "/desejos/$id/rascunho", ['title' => 'Fone sem fio', 'manual_price' => 'abc', 'version' => $v()], ['accept' => 'application/json'])->body, true);
        $this->assertSame(false, $bad['saved']);
        $this->assertTrue(isset($bad['errors']['manual_price']));
        $row = $this->database->one('SELECT title, manual_price_cents FROM wishes WHERE id = ?', [$id]);
        $this->assertSame(18990, (int) $row['manual_price_cents']); // valor válido anterior preservado
        $this->assertSame('Fone sem fio', $row['title']); // os outros campos foram salvos

        // "Terminar depois" com preço inválido não diz "salvo": volta para revisar.
        $res = $a->post("/desejos/$id", ['intent' => 'draft', 'title' => 'Fone sem fio', 'manual_price' => 'abc', 'quantity' => '1', 'groups_sent' => '1']);
        $this->assertContains("/desejos/$id/editar", $res->headers['Location']);
        $this->assertContains('Os outros campos', $a->get("/desejos/$id/editar")->body);

        // Versão antiga (outra aba) é recusada no autosave e na publicação.
        $stale = (string) ((int) $v() - 1);
        $this->assertSame(409, $a->request('POST', "/desejos/$id/rascunho", ['title' => 'X', 'version' => $stale], ['accept' => 'application/json'])->status);
        $res = $a->post("/desejos/$id", ['intent' => 'publish', 'version' => $stale, 'title' => 'Versão velha', 'type' => 'product', 'quantity' => '1', 'alternatives' => 'unanswered', 'manual_currency' => 'BRL']);
        $this->assertContains("/desejos/$id/editar", $res->headers['Location']);
        $this->assertSame('draft', $this->database->scalar('SELECT status FROM wishes WHERE id = ?', [$id]));
        $this->assertSame('Fone sem fio', $this->database->scalar('SELECT title FROM wishes WHERE id = ?', [$id]));
    }

    public function testU04TypedLinesBecomeNameAndDetailsWithoutSilentCuts(): void
    {
        $this->makeAccount('Ana');
        $a = new Browser($this->database);
        $a->login('ana@exemplo.test');
        $a->post('/minha-lista/importar', ['link' => "Cafeteira italiana\nVermelha, para 6 xícaras. Evitar alumínio."]);
        $row = $this->database->one("SELECT title, description FROM wishes WHERE title = 'Cafeteira italiana'");
        $this->assertSame('Vermelha, para 6 xícaras. Evitar alumínio.', $row['description']);

        $long = str_repeat('palavra ', 20) . 'final'; // 165 caracteres numa linha só
        $a->post('/minha-lista/importar', ['link' => $long]);
        $w = $this->database->one('SELECT title, description FROM wishes ORDER BY id DESC LIMIT 1');
        $this->assertTrue(mb_strlen($w['title']) <= 120);
        $this->assertSame(preg_replace('/\s+/', ' ', $long), trim($w['title'] . ' ' . $w['description']));

        // Texto além do limite: nada é criado e o original volta na tela, sem ir para a URL.
        $before = $this->wishCount();
        $res = $a->post('/minha-lista/importar', ['link' => "Nome\n" . str_repeat('x', 1600)]);
        $this->assertSame(422, $res->status);
        $this->assertSame($before, $this->wishCount());
        $this->assertContains(str_repeat('x', 1600), $res->body);
    }

    public function testU05ElevenLinksAreRefusedWithCountAndKept(): void
    {
        $this->makeAccount('Ana');
        $a = new Browser($this->database);
        $a->login('ana@exemplo.test');
        $links = implode("\n", array_map(static fn ($i) => "https://example.org/produto-$i", range(1, 11)));
        $res = $a->post('/minha-lista/importar', ['link' => $links]);
        $this->assertSame(422, $res->status);
        $this->assertContains('Há 11 links. Escolha até 10', $res->body);
        $this->assertContains('https://example.org/produto-11', $res->body);
        $this->assertSame(0, (int) $this->database->scalar('SELECT COUNT(*) FROM import_jobs'));
        $this->assertSame(0, $this->wishCount());
    }
}

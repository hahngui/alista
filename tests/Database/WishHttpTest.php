<?php
declare(strict_types=1);

namespace Tests\Database;

use Tests\DatabaseTestCase;
use Tests\Support\Browser;

/** Telas de Minha lista, desejo e reserva pela pilha HTTP (E2/E3; CA-27, CA-30, CA-62, CA-74). */
final class WishHttpTest extends DatabaseTestCase
{
    public function setUp(): void
    {
        parent::setUp();
        $_SESSION = [];
    }

    /** Como na aprovação real (E1): o perfil pessoal de cada participante entra no grupo. @param list<int> $accounts */
    private function joinProfiles(int $group, array $accounts): void
    {
        foreach ($accounts as $a) {
            $this->database->run("INSERT INTO group_profiles (group_id, profile_id, added_by) VALUES (?, ?, ?)", [$group, $this->personalProfile($a), $a]);
        }
    }

    /** Remove o que muda a cada renderização (ids gerados pelo DS), para comparar telas. */
    private static function norm(string $html): string
    {
        return (string) preg_replace('/\b([a-z]+)-\d+\b/', '$1-N', $html);
    }

    /** Ana publica um desejo no grupo com Bia. @return array{0:Browser,1:Browser,2:int,3:int} */
    private function published(int $qty = 1): array
    {
        $ana = $this->makeAccount('Ana');
        $bia = $this->makeAccount('Bia');
        $group = $this->makeGroup($ana, [$bia]);
        $this->joinProfiles($group, [$ana, $bia]);
        $a = new Browser($this->database);
        $a->login('ana@exemplo.test');

        $res = $a->post('/minha-lista/manual', ['title' => 'Livro de receitas']);
        $this->assertSame(303, $res->status);
        preg_match('~/desejos/(\d+)/editar~', $res->headers['Location'], $m);
        $wish = (int) $m[1];
        $this->assertContains('Revisar desejo', $a->get("/desejos/$wish/editar")->body);

        // Rascunho salva sozinho e continua privado (CA-74).
        $auto = $a->request('POST', "/desejos/$wish/rascunho", ['title' => 'Livro de receitas veganas', 'version' => (string) $this->database->scalar('SELECT draft_version FROM wishes WHERE id = ?', [$wish])], ['accept' => 'application/json']);
        $this->assertSame(200, $auto->status);
        $this->assertContains('"ok":true', $auto->body);

        $res = $a->post("/desejos/$wish", ['intent' => 'publish', 'title' => 'Livro de receitas veganas', 'type' => 'product', 'quantity' => (string) $qty, 'category' => 'Livros', 'alternatives' => 'similar', 'manual_price' => '89,90', 'manual_currency' => 'BRL', 'groups' => [(string) $group]]);
        $this->assertSame("/desejos/$wish", $res->headers['Location']);
        $b = new Browser($this->database, $a->mail, '198.51.100.20');
        $b->login('bia@exemplo.test', 'Bia');
        return [$a, $b, $wish, $ana];
    }

    public function testOwnerFlowAndListPages(): void
    {
        [$a, , $wish] = $this->published();
        $list = $a->get('/minha-lista');
        $this->assertSame(200, $list->status);
        $this->assertContains('Livro de receitas veganas', $list->body);
        $this->assertContains('R$', $list->body);
        $detail = $a->get("/desejos/$wish");
        $this->assertContains('Família Teste', $detail->body);
        $this->assertContains('Você nunca vai saber', $detail->body);
        $this->assertSame(200, $a->get('/minha-lista/novo')->status);
        $this->assertSame(200, $a->get('/minha-lista?ver=draft')->status);
        $this->assertContains('Nenhum desejo com esses filtros', $a->get('/minha-lista?q=bicicleta')->body);
    }

    public function testDraftIsPrivateUntilPublished(): void
    {
        $ana = $this->makeAccount('Ana');
        $bia = $this->makeAccount('Bia');
        $this->joinProfiles($this->makeGroup($ana, [$bia]), [$ana, $bia]);
        $a = new Browser($this->database);
        $a->login('ana@exemplo.test');
        $res = $a->post('/minha-lista/manual', ['title' => 'Segredo em rascunho']);
        preg_match('~/desejos/(\d+)/editar~', $res->headers['Location'], $m);
        $b = new Browser($this->database, $a->mail, '198.51.100.21');
        $b->login('bia@exemplo.test', 'Bia');
        $this->assertSame(404, $b->get('/desejos/' . $m[1])->status);
        $this->assertNotContains('Segredo em rascunho', $b->get('/familia/perfis/' . $this->personalProfile($ana))->body);
    }

    /** Sem grupo, o desejo fica salvo só para a pessoa; editar não arquiva (só remover o último compartilhamento arquiva). */
    public function testWishWithoutGroupStaysActiveAfterEdit(): void
    {
        $this->makeAccount('Ana');
        $a = new Browser($this->database);
        $a->login('ana@exemplo.test');
        $res = $a->post('/minha-lista/manual', ['title' => 'Bicicleta']);
        preg_match('~/desejos/(\d+)/editar~', $res->headers['Location'], $m);
        $id = (int) $m[1];
        $form = ['intent' => 'publish', 'title' => 'Bicicleta', 'type' => 'product', 'quantity' => '1', 'alternatives' => 'unanswered', 'manual_currency' => 'BRL'];
        $a->post("/desejos/$id", $form);
        $this->assertSame('active', $this->database->scalar('SELECT status FROM wishes WHERE id = ?', [$id]));
        $a->post("/desejos/$id", ['title' => 'Bicicleta aro 29'] + $form);
        $this->assertSame('active', $this->database->scalar('SELECT status FROM wishes WHERE id = ?', [$id]));
        $this->assertContains('Ainda não está em nenhum grupo', $a->get("/desejos/$id")->body);
    }

    /** Padrão desde 19/12/2026: desejo novo vem marcado para todos os grupos; criar grupo depois compartilha os antigos. */
    public function testNewWishIsSharedWithAllGroupsByDefault(): void
    {
        $ana = $this->makeAccount('Ana');
        $bia = $this->makeAccount('Bia');
        $g1 = $this->makeGroup($ana, [$bia]);
        $this->joinProfiles($g1, [$ana, $bia]);
        $a = new Browser($this->database);
        $a->login('ana@exemplo.test');
        $a->post('/familia/grupos', ['name' => 'Amigos']);
        $g2 = (int) $this->database->scalar("SELECT id FROM family_groups WHERE name = 'Amigos'");

        $res = $a->post('/minha-lista/manual', ['title' => 'Bicicleta']);
        preg_match('~/desejos/(\d+)/editar~', $res->headers['Location'], $m);
        $id = (int) $m[1];
        $page = $a->get("/desejos/$id/editar")->body;
        $this->assertSame(2, preg_match_all('~name="groups\[\]" value="\d+" checked~', $page));
        $this->assertContains('Quem vai ver: <strong data-al-who-text>2 grupos', $page);

        // Grupo criado depois de o desejo estar publicado também passa a ver.
        $a->post("/desejos/$id", ['intent' => 'publish', 'title' => 'Bicicleta', 'type' => 'product', 'quantity' => '1', 'alternatives' => 'unanswered', 'manual_currency' => 'BRL', 'groups' => [(string) $g1, (string) $g2]]);
        $a->post('/familia/grupos', ['name' => 'Trabalho']);
        $this->assertSame(3, (int) $this->database->scalar('SELECT COUNT(*) FROM wish_shares WHERE wish_id = ?', [$id]));
        $b = new Browser($this->database, $a->mail, '198.51.100.22');
        $b->login('bia@exemplo.test', 'Bia');
        $this->assertContains('Bicicleta', $b->get('/familia/perfis/' . $this->personalProfile($ana))->body);
    }

    public function testReservationIsInvisibleToOwnerAndIdempotent(): void
    {
        [$a, $b, $wish, $ana] = $this->published(2);
        $a->get('/minha-lista'); // consome o aviso de "salvo"
        $before = [self::norm($a->get('/minha-lista')->body), self::norm($a->get("/desejos/$wish")->body)];

        $profile = $b->get('/familia/perfis/' . $this->personalProfile($ana));
        $this->assertContains('Livro de receitas veganas', $profile->body);
        $this->assertContains('Ver e reservar', $profile->body);
        $this->assertContains('Reservar para mim', $b->get("/desejos/$wish")->body);

        // Mesma chave duas vezes (rede caiu): um único registro (CA-62).
        $b->post("/desejos/$wish/reservar", ['_idem' => 'chave-reserva-1', 'quantidade' => '1']);
        $b->post("/desejos/$wish/reservar", ['_idem' => 'chave-reserva-1', 'quantidade' => '1']);
        $this->assertSame(1, (int) $this->database->scalar("SELECT COUNT(*) FROM reservations WHERE status = 'reserved'"));
        $page = $b->get("/desejos/$wish");
        $this->assertContains('Reservado por você', $page->body);
        $this->assertContains('1 de 2 unidades', $page->body);

        // CA-30: a visão do dono é idêntica antes e depois.
        $after = [self::norm($a->get('/minha-lista')->body), self::norm($a->get("/desejos/$wish")->body)];
        $this->assertSame($before, $after);
        foreach ($before as $body) {
            $this->assertNotContains('escolhido', $body);
            $this->assertNotContains('Reservado', $body);
        }

        // Autorreserva é recusada antes de olhar disponibilidade.
        $a->post("/desejos/$wish/reservar", ['_idem' => 'chave-propria', 'quantidade' => '1']);
        $this->assertSame(1, (int) $this->database->scalar('SELECT COUNT(*) FROM reservations'));
        $this->assertContains('da sua própria lista', $a->get('/minha-lista')->body);

        // Compra, liberação com confirmação e Vou presentear.
        $rid = (int) $this->database->scalar('SELECT id FROM reservations');
        $b->post("/reservas/$rid/comprei");
        $this->assertSame('purchased', $this->database->scalar('SELECT status FROM reservations WHERE id = ?', [$rid]));
        $this->assertContains('Livro de receitas veganas', $b->get('/vou-presentear')->body);
        $b->post("/reservas/$rid/liberar");
        $this->assertSame('purchased', $this->database->scalar('SELECT status FROM reservations WHERE id = ?', [$rid]));
        $b->post("/reservas/$rid/liberar", ['confirmar_comprado' => '1']);
        $this->assertSame('released', $this->database->scalar('SELECT status FROM reservations WHERE id = ?', [$rid]));
        $after = [self::norm($a->get('/minha-lista')->body), self::norm($a->get("/desejos/$wish")->body)];
        $this->assertSame($before, $after);
    }

    public function testAuthorKeepsMinimalRecordAfterLosingAccess(): void
    {
        [, $b, $wish] = $this->published();
        $b->post("/desejos/$wish/reservar", ['_idem' => 'chave-saida', 'quantidade' => '1']);
        $this->database->run("UPDATE memberships SET status = 'removed' WHERE account_id = (SELECT id FROM accounts WHERE email = 'bia@exemplo.test')");
        $page = $b->get('/vou-presentear');
        $this->assertContains('Livro de receitas veganas', $page->body);
        $this->assertContains('não participa mais', $page->body);
        $this->assertNotContains('/desejos/' . $wish . '"', $page->body);
        $this->assertSame(404, $b->get("/desejos/$wish")->status);
    }

    /** CA-27: dez pessoas tentam a mesma unidade ao mesmo tempo; uma vence, as outras recebem conflito genérico. */
    public function testTenConcurrentReservationsHaveOneWinner(): void
    {
        $owner = $this->makeAccount('Marina');
        $givers = [];
        for ($i = 0; $i < 10; $i++) {
            $givers[] = $this->makeAccount('Pessoa' . $i);
        }
        $group = $this->makeGroup($owner, $givers);
        $wish = (new \App\Repositories\WishRepository($this->database))->create(['profile_id' => $this->personalProfile($owner), 'author_account_id' => $owner, 'title' => 'Caneca', 'status' => 'active']);
        $this->shareWish($wish, $group, $owner);

        $dbName = (string) self::testConfig()->get('db.database');
        $start = sprintf('%.3f', microtime(true) + 1.0);
        $procs = [];
        foreach ($givers as $g) {
            $cmd = [PHP_BINARY, ALISTA_ROOT . '/tests/Support/reserve_worker.php', $dbName, (string) $wish, (string) $g, 'k' . $g, $start];
            $procs[] = proc_open($cmd, [1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $pipes);
        }
        $codes = [];
        foreach ($procs as $p) {
            while (($s = proc_get_status($p))['running']) {
                usleep(10000);
            }
            $codes[] = $s['exitcode'];
            proc_close($p);
        }
        sort($codes);
        $this->assertSame([0, 9, 9, 9, 9, 9, 9, 9, 9, 9], $codes);
        $this->assertSame(1, (int) $this->database->scalar("SELECT COUNT(*) FROM reservations WHERE status = 'reserved'"));
    }

    /** Unidades iguais aparecem como um presente só; dá para mudar uma parte e voltar atrás. */
    public function testEqualUnitsActTogetherAndCanBeUndone(): void
    {
        [, $b, $wish] = $this->published(3);
        $b->post("/desejos/$wish/reservar", ['_idem' => 'chave-tres', 'quantidade' => '3']);
        $count = fn (string $st): int => (int) $this->database->scalar('SELECT COUNT(*) FROM reservations WHERE status = ?', [$st]);
        $this->assertSame(3, $count('reserved'));
        $page = $b->get('/vou-presentear')->body;
        $this->assertSame(1, substr_count($page, 'id="reserva-'));
        $this->assertContains('3 unidades', $page);

        $rid = (int) $this->database->scalar('SELECT MIN(id) FROM reservations');
        $b->post("/reservas/$rid/comprei", ['quantos' => '2']);
        $this->assertSame([2, 1], [$count('purchased'), $count('reserved')]);
        $this->assertSame(2, substr_count($b->get('/vou-presentear')->body, 'id="reserva-'));

        // Marcou sem querer: volta a reservado, e de entregue volta a comprado.
        $b->post("/reservas/$rid/reservado", ['quantos' => '2']);
        $this->assertSame(3, $count('reserved'));
        $b->post("/reservas/$rid/comprei", ['quantos' => '3']);
        $b->post("/reservas/$rid/entreguei", ['quantos' => '3']);
        $this->assertSame(3, $count('delivered'));
        $this->assertContains('Ainda não entreguei', $b->get('/vou-presentear?ver=entregues')->body);
        $b->post("/reservas/$rid/comprei", ['quantos' => '3', 'desfazer' => '1']);
        $this->assertSame(3, $count('purchased'));

        // Desistir de uma parte de uma compra só com a confirmação.
        $b->post("/reservas/$rid/liberar", ['quantos' => '1']);
        $this->assertSame(3, $count('purchased'));
        $b->post("/reservas/$rid/liberar", ['quantos' => '1', 'confirmar_comprado' => '1']);
        $this->assertSame([2, 1], [$count('purchased'), $count('released')]);
    }
}

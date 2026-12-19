<?php
declare(strict_types=1);

namespace Tests\Database;

use Tests\DatabaseTestCase;
use Tests\Support\Browser;

/** Auditoria de UX dez/2026, fase 2 (U06–U08, U14): ação, confirmação e estado depois de recarregar coincidem. */
final class AuditFlowTest extends DatabaseTestCase
{
    public function setUp(): void
    {
        parent::setUp();
        $_SESSION = [];
    }

    /** @return array{0:Browser,1:Browser,2:int} Ana (dona), Bia (familiar) e um desejo publicado */
    private function scenario(): array
    {
        $ana = $this->makeAccount('Ana');
        $bia = $this->makeAccount('Bia');
        $g = $this->makeGroup($ana, [$bia]);
        foreach ([$ana, $bia] as $acc) {
            $this->database->run('INSERT INTO group_profiles (group_id, profile_id, added_by) VALUES (?, ?, ?)', [$g, $this->personalProfile($acc), $acc]);
        }
        $a = new Browser($this->database);
        $a->login('ana@exemplo.test');
        preg_match('~/desejos/(\d+)/editar~', $a->post('/minha-lista/manual', ['title' => 'Livro para ler nas férias'])->headers['Location'], $m);
        $id = (int) $m[1];
        $a->post("/desejos/$id", ['intent' => 'publish', 'title' => 'Livro para ler nas férias', 'type' => 'product', 'quantity' => '2', 'alternatives' => 'unanswered', 'manual_currency' => 'BRL', 'groups' => [(string) $g]]);
        $b = new Browser($this->database, $a->mail, '198.51.100.20');
        $b->login('bia@exemplo.test', 'Bia');
        return [$a, $b, $id];
    }

    public function testU06HeartIsARealFormAndPersists(): void
    {
        [$a, $b, $id] = $this->scenario();
        $list = $a->get('/minha-lista')->body;
        $this->assertContains('action="/desejos/' . $id . '/favorito"', $list);
        $j = json_decode($a->request('POST', "/desejos/$id/favorito", ['on' => '1'], ['accept' => 'application/json'])->body, true);
        $this->assertSame(true, $j['favorite']);
        $this->assertContains('aria-pressed="true"', $a->get('/minha-lista')->body);
        // Sem JS volta para a lista de onde veio.
        $res = $a->post("/desejos/$id/favorito", ['on' => '', 'volta' => '/minha-lista?favoritos=1']);
        $this->assertSame('/minha-lista?favoritos=1', $res->headers['Location']);
        $this->assertSame(0, (int) $this->database->scalar('SELECT is_favorite FROM wishes WHERE id = ?', [$id]));
        // Familiar não recebe botão de favorito.
        $this->assertNotContains('/favorito"', $b->get('/familia/perfis/' . $this->personalProfile((int) $this->database->scalar("SELECT id FROM accounts WHERE email = 'ana@exemplo.test'")))->body);
    }

    public function testU07CardOpensDetailAndDetailReservesOnlyOnConfirm(): void
    {
        [$a, $b, $id] = $this->scenario();
        $anaProfile = (int) $this->database->scalar("SELECT p.id FROM profiles p JOIN accounts a ON a.id = p.account_id WHERE a.email = 'ana@exemplo.test'");
        $page = $b->get("/familia/perfis/$anaProfile")->body;
        $this->assertContains('class="al-card__title" href="/desejos/' . $id . '?volta=', $page);
        $this->assertContains('Ver e reservar', $page);
        $this->assertNotContains('data-al-href', $page);
        $this->assertSame(0, (int) $this->database->scalar('SELECT COUNT(*) FROM reservations'));
        $b->post("/desejos/$id/reservar", ['quantidade' => '1', '_idem' => 'idem-teste-123456']);
        $page = $b->get("/familia/perfis/$anaProfile")->body;
        $this->assertContains('Reservado por você · Resta 1', $page);
        $this->assertContains('Ver meu presente', $page);
    }

    public function testU08DeliveredGiftStaysFindableInDeliveredTab(): void
    {
        [$a, $b, $id] = $this->scenario();
        $b->post("/desejos/$id/reservar", ['quantidade' => '1', '_idem' => 'idem-teste-654321']);
        $rid = (int) $this->database->scalar('SELECT id FROM reservations LIMIT 1');
        $b->post("/reservas/$rid/comprei", ['volta' => "/vou-presentear#reserva-$rid"]);
        $res = $b->post("/reservas/$rid/entreguei", ['volta' => "/vou-presentear#reserva-$rid"]);
        $this->assertSame("/vou-presentear?ver=entregues#reserva-$rid", $res->headers['Location']);
        $this->assertContains('id="reserva-' . $rid . '"', $b->get('/vou-presentear?ver=entregues')->body);
        $now = $b->get('/vou-presentear')->body;
        $this->assertContains('Todos os presentes foram entregues.', $now);
        $this->assertNotContains('Você ainda não escolheu', $now);
        $this->assertSame("/vou-presentear?ver=entregues#reserva-$rid", $b->get("/vou-presentear/$rid")->headers['Location']);
        // Desfazer volta para Em andamento, no mesmo item.
        $res = $b->post("/reservas/$rid/comprei", ['volta' => "/vou-presentear?ver=entregues#reserva-$rid"]);
        $this->assertSame("/vou-presentear#reserva-$rid", $res->headers['Location']);
    }

    public function testU14FilterChipsAndBackKeepTheSearch(): void
    {
        [$a] = $this->scenario();
        $page = $a->get('/minha-lista?q=livro')->body;
        $this->assertContains('1 desejo encontrado', $page);
        $this->assertContains('aria-label="Tirar o filtro “livro”"', $page);
        $this->assertContains('volta=' . rawurlencode('/minha-lista?q=livro#desejo-'), $page);
        $this->assertNotContains('<details class="al-filters" open', $page);
    }
}

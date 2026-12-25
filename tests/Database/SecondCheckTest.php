<?php
declare(strict_types=1);

namespace Tests\Database;

use ALista\Mask;
use App\Policies\GroupPolicy;
use App\Policies\ProfilePolicy;
use App\Policies\WishPolicy;
use App\Services\CollectiveService;
use App\Services\ExchangeService;
use App\Services\NotificationService;
use App\Services\RecipientExit;
use App\Services\ReservationService;
use Tests\DatabaseTestCase;
use Tests\Support\Browser;

/** Segunda verificação geral (25/12/2026): falhas que ficavam entre uma área e outra. */
final class SecondCheckTest extends DatabaseTestCase
{
    /** @var array<string,int> */
    private array $acc = [];
    private int $group;

    public function setUp(): void
    {
        parent::setUp();
        $_SESSION = [];
        foreach (['Ana', 'Bia', 'Caio'] as $n) {
            $this->acc[$n] = $this->makeAccount($n);
        }
        $this->group = $this->makeGroup($this->acc['Ana'], [$this->acc['Bia'], $this->acc['Caio']]);
        foreach ($this->acc as $a) {
            $this->join($this->personalProfile($a), $a);
        }
    }

    private function join(int $profile, int $by): void
    {
        $this->database->run('INSERT INTO group_profiles (group_id, profile_id, added_by) VALUES (?, ?, ?)', [$this->group, $profile, $by]);
    }

    private function login(string $name): Browser
    {
        $b = new Browser($this->database);
        $b->login(strtolower($name) . '@exemplo.test', $name);
        return $b;
    }

    public function testTypedAmountsMeanReais(): void
    {
        foreach (['300' => 300.0, '1.500' => 1500.0, 'R$ 1.234,56' => 1234.56, '49,9' => 49.9, '49.90' => 49.9, '1.299,90' => 1299.9, '0,50' => 0.5, 'R$ 0,00' => 0.0] as $typed => $value) {
            $this->assertSame($value, Mask::moedaParaFloat((string) $typed), "digitado: $typed");
        }
        $this->assertSame(null, Mask::moedaParaFloat('R$ '));
        $this->assertSame('R$ 1.500,00', Mask::apply('moeda', '1.500'));
        $this->assertSame('R$ 249,90', Mask::apply('moeda', 249.9));

        $ana = $this->login('Ana');
        $bia = (string) $this->personalProfile($this->acc['Bia']);
        $url = $ana->post('/coletivos', ['profile_id' => $bia, 'title' => 'Bicicleta', 'goal' => '300', 'mode' => 'free'])->headers['Location'];
        $ana->post($url . '/participar', ['valor' => '50']);
        $this->assertSame(30000, (int) $this->database->scalar('SELECT goal_cents FROM gift_pools'));
        $this->assertSame(5000, (int) $this->database->scalar('SELECT pledged_cents FROM pool_members'));
        $ana->post('/vou-presentear/ideias', ['profile_id' => $bia, 'title' => 'Vaso', 'budget' => '90']);
        $this->assertSame(9000, (int) $this->database->scalar('SELECT budget_cents FROM ideas'));
    }

    public function testReservationReminderOpensThePresent(): void
    {
        $w = $this->database->insert("INSERT INTO wishes (profile_id, author_account_id, type, status, title) VALUES (?, ?, 'product', 'active', 'Livro')", [$this->personalProfile($this->acc['Bia']), $this->acc['Bia']]);
        $this->database->run('INSERT INTO wish_units (wish_id, seq) VALUES (?, 1)', [$w]);
        $this->shareWish($w, $this->group, $this->acc['Bia']);
        $ana = $this->login('Ana');
        $ana->post("/desejos/$w/reservar", ['quantidade' => '1']);
        $this->database->run('UPDATE reservations SET created_at = UTC_TIMESTAMP(6) - INTERVAL 8 DAY');
        $svc = new ReservationService($this->database, new WishPolicy($this->database, new ProfilePolicy($this->database)), new NotificationService($this->database));
        $this->assertSame(1, $svc->sendReminders());
        $n = $this->database->one("SELECT id, link FROM notifications WHERE category = 'reservation'");
        $this->assertSame($n['link'], $ana->get('/avisos/' . $n['id'])->headers['Location']);
        $this->assertTrue($ana->get($n['link'])->status < 400, 'o lembrete abre o presente');
        // Lembretes enviados antes da correção continuam abrindo.
        $this->assertTrue($ana->get(str_replace('/vou-presentear/', '/vou-presentear/reservas/', $n['link']))->status < 400);
    }

    public function testRecipientLeavingTellsTheWholeCollectiveAndKeepsRefunds(): void
    {
        $db = $this->database;
        $notes = new NotificationService($db);
        $profiles = new ProfilePolicy($db);
        $svc = new CollectiveService($db, $profiles, new WishPolicy($db, $profiles), $notes);
        $bia = $this->personalProfile($this->acc['Bia']);
        $id = $svc->create($this->acc['Ana'], $bia, null, ['title' => 'Bicicleta', 'goal' => '300', 'open_join' => '1'])['id'];
        $svc->pledge($this->acc['Caio'], $id, 10000, null);
        $svc->confirm($this->acc['Ana'], $id, (int) $db->scalar('SELECT id FROM pool_members WHERE account_id = ?', [$this->acc['Caio']]), 10000);
        $told = $db->transaction(fn ($t) => (new RecipientExit($notes))->retire($t, $bia));
        sort($told);
        $this->assertSame([$this->acc['Ana'], $this->acc['Caio']], $told);
        $this->assertSame(['status' => 'closed_changed', 'needs_resolution' => 1], array_map(static fn ($v) => is_numeric($v) ? (int) $v : $v, $db->one('SELECT status, needs_resolution FROM gift_pools')));
        $this->assertSame('pending', $db->scalar('SELECT refund_status FROM pool_members WHERE account_id = ?', [$this->acc['Caio']]));
    }

    public function testExchangeNamesTheManagedProfileAndFlagsWhoLeft(): void
    {
        $db = $this->database;
        $leo = $db->insert("INSERT INTO profiles (kind, display_name) VALUES ('managed', 'Léo')");
        $db->run('INSERT INTO profile_managers (profile_id, account_id) VALUES (?, ?)', [$leo, $this->acc['Ana']]);
        $this->join($leo, $this->acc['Ana']);
        $svc = new ExchangeService($db, new GroupPolicy($db), new ProfilePolicy($db), new NotificationService($db));
        $who = ['Ana' => $this->personalProfile($this->acc['Ana']), 'Bia' => $this->personalProfile($this->acc['Bia']), 'Caio' => $this->personalProfile($this->acc['Caio'])];
        $ex = $svc->create($this->acc['Ana'], $this->group, ['name' => 'Natal'], [...array_values($who), $leo])['id'];
        foreach ($who as $n => $p) {
            $svc->respond($this->acc[$n], $ex, $p, true);
        }
        $svc->respond($this->acc['Ana'], $ex, $leo, true);
        $svc->draw($this->acc['Ana'], $ex);
        $bodies = implode("\n", array_column($db->all('SELECT body FROM notifications WHERE account_id = ?', [$this->acc['Ana']]), 'body'));
        $this->assertContains('Responda se Léo vai participar de "Natal".', $bodies);
        $this->assertContains('Veja quem Léo tirou.', $bodies);
        $this->assertContains('Veja quem você tirou.', $bodies);

        $this->assertSame([], $svc->view($this->acc['Ana'], $ex)['gone']);
        $db->run('DELETE FROM group_profiles WHERE profile_id = ?', [$who['Caio']]);
        $this->assertSame(['Caio'], $svc->view($this->acc['Ana'], $ex)['gone']);
        $this->assertSame([], $svc->view($this->acc['Bia'], $ex)['gone'], 'só quem organiza vê o alerta');
        $this->assertContains('Sorteie de novo', $this->login('Ana')->get("/amigo-secreto/$ex")->body);
    }

    public function testIdeaLinkWorksWithoutHttps(): void
    {
        $ana = $this->login('Ana');
        $url = $ana->post('/vou-presentear/ideias', ['profile_id' => (string) $this->personalProfile($this->acc['Bia']), 'title' => 'Vaso'])->headers['Location'];
        $ana->post($url . '/link', ['url' => 'www.loja.com.br/vaso', 'label' => '']);
        $this->assertSame('https://www.loja.com.br/vaso', $this->database->scalar('SELECT url FROM idea_links'));
    }

    public function testOldLowPricesAskOnlyTheOwnerToCheck(): void
    {
        $db = $this->database;
        $bia = $this->personalProfile($this->acc['Bia']);
        $mk = function (string $title, int $cents, string $at = '2026-12-20 10:00:00') use ($db, $bia): int {
            $w = $db->insert("INSERT INTO wishes (profile_id, author_account_id, type, status, title, manual_price_cents, manual_currency, created_at) VALUES (?, ?, 'product', 'active', ?, ?, 'BRL', ?)", [$bia, $this->acc['Bia'], $title, $cents, $at]);
            $db->run('INSERT INTO wish_units (wish_id, seq) VALUES (?, 1)', [$w]);
            $this->shareWish($w, $this->group, $this->acc['Bia']);
            return $w;
        };
        $bike = $mk('Patinete', 300);
        $shoe = $mk('Sapato', 250);
        $mk('Livro de bolso', 1990);
        $mk('Televisor', 150000);
        $mk('Adesivo novo', 300, '2026-12-25 12:00:00');
        $fromStore = $mk('Caneta da loja', 500);
        $db->run("INSERT INTO offers (wish_id, url, url_hash, price_cents, currency, price_kind, source, is_primary) VALUES (?, 'https://loja.test/c', UNHEX(SHA2('c', 256)), 500, 'BRL', 'exact', 'import', 1)", [$fromStore]);
        $before = $db->all('SELECT id, manual_price_cents FROM wishes ORDER BY id');
        $db->run((require ALISTA_ROOT . '/database/migrations/0034_price_check.php')[1]);
        $this->assertSame($before, $db->all('SELECT id, manual_price_cents FROM wishes ORDER BY id'), 'nenhum preço muda');
        $this->assertSame([$bike, $shoe], array_map('intval', array_column($db->all('SELECT id FROM wishes WHERE price_check = 1 ORDER BY id'), 'id')));

        $b = $this->login('Bia');
        $this->assertContains('Confira estes preços', $b->get('/minha-lista')->body);
        $this->assertContains('Confira o preço', $b->get("/desejos/$bike")->body);
        $ana = $this->login('Ana');
        foreach (["/desejos/$bike", "/familia/perfis/$bia"] as $path) {
            $this->assertTrue(!str_contains($ana->get($path)->body, 'Confira'), 'quem presenteia não vê');
        }
        $this->assertSame(404, $ana->post("/desejos/$bike/preco-certo")->status);

        $this->assertSame('/minha-lista', $b->post("/desejos/$bike/preco-certo", ['volta' => '/minha-lista'])->headers['Location']);
        $this->assertTrue(!str_contains($b->get("/desejos/$bike")->body, 'Confira o preço'));
        $b->post("/desejos/$shoe", ['intent' => 'publish', 'title' => 'Sapato', 'type' => 'product', 'quantity' => '1', 'manual_price' => '250', 'manual_currency' => 'BRL', 'groups' => [(string) $this->group]]);
        $this->assertSame([25000, 0], array_map('intval', array_values($db->one('SELECT manual_price_cents, price_check FROM wishes WHERE id = ?', [$shoe]))));
        $this->assertTrue(!str_contains($b->get('/minha-lista')->body, 'Confira'));
    }
}

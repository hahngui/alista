<?php
declare(strict_types=1);

namespace Tests\Database;

use App\Core\HttpException;
use App\Policies\ProfilePolicy;
use App\Policies\WishPolicy;
use App\Repositories\WishRepository;
use App\Services\CollectiveService;
use App\Services\NotificationService;
use App\Services\ReservationService;
use App\Services\UnitService;
use Tests\DatabaseTestCase;
use Tests\Support\Browser;

/** Presentes coletivos (PRD 11; CA-38, CA-41). */
final class CollectiveTest extends DatabaseTestCase
{
    private CollectiveService $svc;

    public function setUp(): void
    {
        parent::setUp();
        $_SESSION = [];
        $n = new NotificationService($this->database);
        $this->svc = new CollectiveService($this->database, new ProfilePolicy($this->database), new WishPolicy($this->database), $n);
    }

    /** @return array{marina:int, ana:int, beto:int, wish:int, group:int} */
    private function scene(int $qty = 2): array
    {
        $marina = $this->makeAccount('Marina');
        $ana = $this->makeAccount('Ana');
        $beto = $this->makeAccount('Beto');
        $group = $this->makeGroup($marina, [$ana, $beto]);
        foreach ([$marina, $ana, $beto] as $a) {
            $this->database->run('INSERT INTO group_profiles (group_id, profile_id, added_by) VALUES (?, ?, ?)', [$group, $this->personalProfile($a), $a]);
        }
        $wish = (new WishRepository($this->database))->create(['profile_id' => $this->personalProfile($marina), 'author_account_id' => $marina, 'title' => 'Bicicleta', 'status' => 'active', 'quantity_requested' => $qty]);
        $this->shareWish($wish, $group, $marina);
        return compact('marina', 'ana', 'beto', 'wish', 'group');
    }

    public function testCollectiveOccupiesUnitsAndHidesFromRecipient(): void
    {
        $s = $this->scene();
        $r = $this->svc->create($s['ana'], $this->personalProfile($s['marina']), $s['wish'], ['goal' => '1.000,00', 'units' => 1]);
        $this->assertTrue($r['ok']);
        $pool = $r['id'];
        $this->assertSame(1, (int) $this->database->scalar("SELECT COUNT(*) FROM reservations WHERE gift_pool_id = ? AND status = 'reserved' AND author_account_id IS NULL", [$pool]));

        // Destinatária não acessa nem por URL; não aparece entre convidáveis.
        $this->assertThrows(HttpException::class, fn () => $this->svc->view($s['marina'], $pool));
        $this->assertSame(['Beto'], array_column($this->svc->eligible($s['ana'], $pool), 'display_name'));

        // Beto convidado: entra, não passa da meta, contribuição confirmada só pela coordenação.
        $this->assertSame(1, $this->svc->invite($s['ana'], $pool, [$s['beto'], $s['marina']]));
        $this->assertSame('invited', $this->svc->view($s['beto'], $pool)['role']);
        $this->assertThrows(HttpException::class, fn () => $this->svc->pledge($s['beto'], $pool, 200000, null));
        $this->svc->pledge($s['beto'], $pool, 40000, null);
        $v = $this->svc->view($s['beto'], $pool);
        $this->assertSame('member', $v['role']);
        $this->assertSame([], $v['members']); // participante não vê a lista nominal
        $this->assertThrows(HttpException::class, fn () => $this->svc->confirm($s['beto'], $pool, (int) $v['me']['id'], 40000));
        $this->svc->confirm($s['ana'], $pool, (int) $v['me']['id'], 40000);

        // Desistir com valor confirmado deixa pendência; cancelar libera a unidade e mantém a pendência (CA-41).
        $this->svc->withdraw($s['beto'], $pool);
        $this->assertSame(1, (int) $this->database->scalar('SELECT needs_resolution FROM gift_pools WHERE id = ?', [$pool]));
        $this->svc->cancel($s['ana'], $pool);
        $this->assertSame(0, (int) $this->database->scalar("SELECT COUNT(*) FROM reservations WHERE gift_pool_id = ? AND status = 'reserved'", [$pool]));
        $this->assertSame('pending', $this->database->scalar('SELECT refund_status FROM pool_members WHERE pool_id = ? AND account_id = ?', [$pool, $s['beto']]));
        $this->svc->resolve($s['ana'], $pool, (int) $v['me']['id'], 'refunded');
        $this->assertSame(0, (int) $this->database->scalar('SELECT needs_resolution FROM gift_pools WHERE id = ?', [$pool]));

        // A destinatária não recebeu nenhum aviso sobre o coletivo.
        $this->assertSame(0, (int) $this->database->scalar("SELECT COUNT(*) FROM notifications WHERE account_id = ? AND category = 'collective'", [$s['marina']]));
    }

    /** CA-38: coletivo e reserva individual disputam a mesma unidade; só um ocupa. */
    public function testCollectiveAndIndividualCompeteForSameUnit(): void
    {
        $s = $this->scene(1);
        $res = new ReservationService($this->database, new WishPolicy($this->database), new NotificationService($this->database));
        $res->reserve($s['beto'], $s['wish'], 1, 'k1');
        $e = $this->assertThrows(HttpException::class, fn () => $this->svc->create($s['ana'], $this->personalProfile($s['marina']), $s['wish'], ['goal' => '500,00', 'units' => 1]));
        $this->assertSame(409, $e->status);
        $this->assertSame(0, (int) $this->database->scalar('SELECT COUNT(*) FROM gift_pools'));
    }

    public function testArchivingWishClosesCollectiveWithoutTellingRecipient(): void
    {
        $s = $this->scene(1);
        $pool = $this->svc->create($s['ana'], $this->personalProfile($s['marina']), $s['wish'], ['goal' => '500,00'])['id'];
        $units = new UnitService($this->database, new WishPolicy($this->database), new NotificationService($this->database), 99);
        $units->archive($s['marina'], $s['wish']);
        $this->assertSame('closed_changed', $this->database->scalar('SELECT status FROM gift_pools WHERE id = ?', [$pool]));
        $this->assertSame(1, (int) $this->database->scalar("SELECT COUNT(*) FROM notifications WHERE account_id = ? AND category = 'collective'", [$s['ana']]));
        $this->assertSame(0, (int) $this->database->scalar("SELECT COUNT(*) FROM notifications WHERE account_id = ?", [$s['marina']]));
    }

    public function testPagesRender(): void
    {
        $s = $this->scene();
        $ana = new Browser($this->database);
        $ana->login('ana@exemplo.test');
        $this->assertSame(200, $ana->get('/coletivos/novo?desejo=' . $s['wish'])->status);
        $res = $ana->post('/coletivos', ['wish_id' => (string) $s['wish'], 'units' => '1', 'goal' => '800,00', 'mode' => 'free', 'instructions' => 'Pix: ana@exemplo.test']);
        $this->assertContains('/vou-presentear/coletivos/', $res->headers['Location']);
        $page = $ana->get($res->headers['Location']);
        $this->assertContains('Participantes', $page->body);
        $this->assertContains('Presentes coletivos', $ana->get('/vou-presentear')->body);
        $marina = new Browser($this->database, $ana->mail, '198.51.100.30');
        $marina->login('marina@exemplo.test', 'Marina');
        $this->assertSame(404, $marina->get($res->headers['Location'])->status);
        $this->assertNotContains('coletivo', mb_strtolower($marina->get('/desejos/' . $s['wish'])->body));
    }

    public function testDeclineReinviteAndCoordinatorShare(): void
    {
        $s = $this->scene();
        $ana = new Browser($this->database);
        $ana->login('ana@exemplo.test');
        $pool = $this->svc->create($s['ana'], $this->personalProfile($s['marina']), $s['wish'], ['goal' => '500,00', 'units' => 1])['id'];
        $url = '/vou-presentear/coletivos/' . $pool;
        $this->svc->invite($s['ana'], $pool, [$s['beto']]);
        $beto = new Browser($this->database, $ana->mail, '198.51.100.31');
        $beto->login('beto@exemplo.test');
        // Recusar leva a uma página que abre, e o desejo não oferece mais um link quebrado.
        $res = $beto->post($url . '/recusar');
        $this->assertSame('/vou-presentear', $res->headers['Location']);
        $this->assertNotContains($url, $beto->get('/desejos/' . $s['wish'])->body);
        // Chamar de novo avisa de novo.
        $this->svc->invite($s['ana'], $pool, [$s['beto']]);
        $this->assertSame(2, (int) $this->database->scalar("SELECT COUNT(*) FROM notifications WHERE account_id = ? AND title = 'Convite para um presente coletivo'", [$s['beto']]));
        // Quem organiza também contribui; baixar o valor reabre a meta.
        $this->assertContains('Colocar a minha parte', $ana->get($url)->body);
        $ana->post($url . '/participar', ['valor' => 'R$ 500,00']);
        $this->assertSame('committed', $this->database->scalar('SELECT status FROM gift_pools WHERE id = ?', [$pool]));
        $ana->post($url . '/participar', ['valor' => 'R$ 200,00']);
        $this->assertSame('open', $this->database->scalar('SELECT status FROM gift_pools WHERE id = ?', [$pool]));
        // Histórico em português e valor absurdo sem erro 500.
        $page = $ana->get($url)->body;
        $this->assertContains('mudou a contribuição para', $page);
        $this->assertNotContains('pledge', $page);
        $this->assertSame(303, $ana->post($url . '/meta', ['meta' => '999.999.999.999,99'])->status);
        $this->assertSame(50000, (int) $this->database->scalar('SELECT goal_cents FROM gift_pools WHERE id = ?', [$pool]));
    }

    public function testMistakesCanBeUndone(): void
    {
        $s = $this->scene();
        $pool = $this->svc->create($s['ana'], $this->personalProfile($s['marina']), $s['wish'], ['goal' => '500,00', 'units' => 1])['id'];
        $this->svc->invite($s['ana'], $pool, [$s['beto']]);
        $this->svc->pledge($s['beto'], $pool, 10000, null);
        $m = (int) $this->svc->view($s['beto'], $pool)['me']['id'];
        $this->svc->confirm($s['ana'], $pool, $m, 10000);
        $this->svc->confirm($s['ana'], $pool, $m, 0);
        $this->assertSame(null, $this->svc->view($s['beto'], $pool)['me']['confirmed_at']);
        $this->svc->confirm($s['ana'], $pool, $m, 10000);
        // Sair e voltar não deixa uma devolução pendente para trás.
        $this->svc->withdraw($s['beto'], $pool);
        $this->svc->pledge($s['beto'], $pool, 10000, null);
        $this->assertSame(0, (int) $this->database->scalar('SELECT needs_resolution FROM gift_pools WHERE id = ?', [$pool]));
        // "Entregue" por engano volta.
        $this->svc->advance($s['ana'], $pool, 'delivered');
        $this->svc->advance($s['ana'], $pool, 'open');
        $this->assertSame('open', $this->database->scalar('SELECT status FROM gift_pools WHERE id = ?', [$pool]));
        $this->assertSame('reserved', $this->database->scalar('SELECT status FROM reservations WHERE gift_pool_id = ?', [$pool]));
        $this->svc->changeDetails($s['ana'], $pool, ['title' => 'Bici', 'instructions' => 'Pix novo']);
        $this->assertSame('Pix novo', $this->svc->view($s['beto'], $pool)['pool']['instructions']);
        $this->assertThrows(HttpException::class, fn () => $this->svc->changeDetails($s['beto'], $pool, ['title' => 'x']));
    }
}

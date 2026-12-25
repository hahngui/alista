<?php
declare(strict_types=1);

namespace Tests\Database;

use App\Core\HttpException;
use App\Policies\GroupPolicy;
use App\Policies\ProfilePolicy;
use App\Services\ExchangeService;
use App\Services\NotificationService;
use Tests\DatabaseTestCase;
use Tests\Support\Browser;

/** Amigo-secreto (PRD 12). */
final class ExchangeTest extends DatabaseTestCase
{
    private ExchangeService $svc;

    public function setUp(): void
    {
        parent::setUp();
        $_SESSION = [];
        $this->svc = new ExchangeService($this->database, new GroupPolicy($this->database), new ProfilePolicy($this->database), new NotificationService($this->database));
    }

    public function testSolverRespectsRulesAndDetectsImpossible(): void
    {
        for ($i = 0; $i < 200; $i++) {
            $pairs = ExchangeService::solve([1, 2, 3, 4], [1 => [2 => true]], true);
            $this->assertTrue($pairs !== null);
            $received = array_values($pairs);
            sort($received);
            $this->assertSame([1, 2, 3, 4], $received, 'cada um recebe exatamente uma vez');
            foreach ($pairs as $g => $r) {
                $this->assertTrue($g !== $r, 'ninguém tira a si mesmo');
                $this->assertTrue(!($g === 1 && $r === 2), 'exclusão respeitada');
                $this->assertTrue($pairs[$r] !== $g, 'sem recíprocos');
            }
        }
        // Três pessoas e A não pode tirar B nem C: impossível; não relaxa.
        $this->assertSame(null, ExchangeService::solve([1, 2, 3], [1 => [2 => true, 3 => true]], false));
        // Três pessoas sem recíprocos só tem ciclos; com recíproco proibido ainda há solução.
        $this->assertTrue(ExchangeService::solve([1, 2, 3], [], true) !== null);
    }

    public function testDrawShowsOnlyOwnAssignmentAndRedrawInvalidates(): void
    {
        $ids = [];
        foreach (['Ana', 'Bia', 'Caio', 'Duda'] as $n) {
            $ids[$n] = $this->makeAccount($n);
        }
        $g = $this->makeGroup($ids['Ana'], [$ids['Bia'], $ids['Caio'], $ids['Duda']]);
        $profiles = [];
        foreach ($ids as $n => $a) {
            $profiles[$n] = $this->personalProfile($a);
            $this->database->run('INSERT INTO group_profiles (group_id, profile_id, added_by) VALUES (?, ?, ?)', [$g, $profiles[$n], $a]);
        }
        $r = $this->svc->create($ids['Ana'], $g, ['name' => 'Natal'], array_values($profiles));
        $ex = $r['id'];
        $this->assertThrows(HttpException::class, fn () => $this->svc->draw($ids['Ana'], $ex)); // ninguém confirmou
        foreach ($ids as $n => $a) {
            $this->svc->respond($a, $ex, $profiles[$n], true);
        }
        $this->assertThrows(HttpException::class, fn () => $this->svc->respond($ids['Bia'], $ex, $profiles['Caio'], false)); // não responde por outro
        $this->assertSame(4, $this->svc->draw($ids['Ana'], $ex));

        $bia = $this->svc->view($ids['Bia'], $ex);
        $this->assertSame(1, count($bia['mine']));
        $this->assertTrue($bia['mine'][0]['receiver_profile_id'] !== null);
        $this->assertTrue((int) $bia['mine'][0]['receiver_profile_id'] !== $profiles['Bia']);
        $ana = $this->svc->view($ids['Ana'], $ex);
        $this->assertSame(1, count($ana['mine'])); // organizadora vê só o próprio sorteado

        // Mudar restrição depois do sorteio invalida e exige novo sorteio.
        $this->svc->setRules($ids['Ana'], $ex, [[$profiles['Ana'], $profiles['Bia']]], true, array_values($profiles));
        $this->assertSame('inviting', $this->database->scalar('SELECT status FROM exchanges WHERE id = ?', [$ex]));
        $this->assertSame(null, $this->svc->view($ids['Bia'], $ex)['mine'][0]['receiver_profile_id']);
        $this->svc->draw($ids['Ana'], $ex);
        $this->assertSame(4, (int) $this->database->scalar('SELECT COUNT(*) FROM exchange_assignments WHERE exchange_id = ? AND invalidated_at IS NULL', [$ex]));
        $this->assertSame(4, (int) $this->database->scalar('SELECT COUNT(*) FROM exchange_assignments WHERE exchange_id = ? AND invalidated_at IS NOT NULL', [$ex]));

        // Página: a pessoa vê o próprio sorteado; a organizadora não vê a relação dos outros.
        $b = new Browser($this->database);
        $b->login('ana@exemplo.test');
        $page = $b->get('/amigo-secreto/' . $ex)->body;
        $this->assertContains('Ver quem eu tirei', $page);
        $this->assertSame(1, substr_count($page, 'al-reveal__body'));
        $this->assertContains('Amigo-secreto', $b->get('/familia/grupos/' . $g)->body);
        $this->assertSame(200, $b->get('/familia/grupos/' . $g . '/amigo-secreto/novo')->status);
    }

    /** @return array{0:array<string,int>,1:array<string,int>,2:int,3:int} contas, perfis, grupo e amigo-secreto já sorteado sem a Duda */
    private function drawnWithoutDuda(): array
    {
        $ids = $profiles = [];
        foreach (['Ana', 'Bia', 'Caio', 'Duda'] as $n) {
            $ids[$n] = $this->makeAccount($n);
            $profiles[$n] = $this->personalProfile($ids[$n]);
        }
        $g = $this->makeGroup($ids['Ana'], [$ids['Bia'], $ids['Caio'], $ids['Duda']]);
        foreach ($profiles as $n => $p) {
            $this->database->run('INSERT INTO group_profiles (group_id, profile_id, added_by) VALUES (?, ?, ?)', [$g, $p, $ids[$n]]);
        }
        $ex = $this->svc->create($ids['Ana'], $g, ['name' => 'Natal'], array_values($profiles))['id'];
        foreach (['Ana', 'Bia', 'Caio'] as $n) {
            $this->svc->respond($ids[$n], $ex, $profiles[$n], true);
        }
        $this->svc->draw($ids['Ana'], $ex);
        return [$ids, $profiles, $g, $ex];
    }

    private function status(int $ex): string
    {
        return (string) $this->database->scalar('SELECT status FROM exchanges WHERE id = ?', [$ex]);
    }

    public function testDrawSurvivesWhatDoesNotChangeIt(): void
    {
        [$ids, $profiles, , $ex] = $this->drawnWithoutDuda();
        // Alguém de fora não derruba o sorteio dos outros.
        $out = $this->makeAccount('Estranho');
        $this->assertThrows(HttpException::class, fn () => $this->svc->respond($out, $ex, $this->personalProfile($out), false));
        $this->svc->respond($ids['Duda'], $ex, $profiles['Duda'], false); // recusou sem estar no sorteio
        $this->svc->respond($ids['Bia'], $ex, $profiles['Bia'], true);    // repetiu a mesma resposta
        $this->assertSame(false, $this->svc->setRules($ids['Ana'], $ex, [], false, array_values($profiles)));
        $this->assertSame('drawn', $this->status($ex));
        $this->svc->respond($ids['Bia'], $ex, $profiles['Bia'], false);
        $this->assertSame('inviting', $this->status($ex));
    }

    public function testAddedPeopleAreInvitedAndCancelTellsParticipants(): void
    {
        [$ids, $profiles, $g, $ex] = $this->drawnWithoutDuda();
        $eva = $this->makeAccount('Eva');
        $this->database->run('INSERT INTO group_profiles (group_id, profile_id, added_by) VALUES (?, ?, ?)', [$g, $this->personalProfile($eva), $eva]);
        $this->assertTrue($this->svc->setRules($ids['Ana'], $ex, [], false, [...array_values($profiles), $this->personalProfile($eva)]));
        $this->assertSame(1, (int) $this->database->scalar("SELECT COUNT(*) FROM notifications WHERE account_id = ? AND title = 'Convite para amigo-secreto'", [$eva]));
        $this->assertThrows(HttpException::class, fn () => $this->svc->setRules($ids['Ana'], $ex, [], false, [$profiles['Ana']]));
        $this->svc->cancel($ids['Ana'], $ex);
        $this->assertSame(1, (int) $this->database->scalar("SELECT COUNT(*) FROM notifications WHERE account_id = ? AND title = 'Um amigo-secreto foi cancelado'", [$ids['Bia']]));
        $this->assertSame(0, (int) $this->database->scalar("SELECT COUNT(*) FROM notifications WHERE account_id = ? AND title = 'Um amigo-secreto foi cancelado'", [$ids['Ana']]));
    }

    /** Grupo grande sem solução precisa responder logo, não travar a página. */
    public function testSolverGivesUpQuicklyOnLargeImpossibleGroups(): void
    {
        $people = range(1, 30);
        $excluded = [];
        foreach ([1, 2, 3] as $g) { // três pessoas que só podem tirar a 4 ou a 5
            foreach ($people as $r) {
                if (!in_array($r, [4, 5], true)) {
                    $excluded[$g][$r] = true;
                }
            }
        }
        $t = microtime(true);
        $this->assertSame(null, ExchangeService::solve($people, $excluded, true));
        $this->assertTrue(microtime(true) - $t < 2.0, 'resposta rápida');
        unset($excluded[3]);
        $pairs = ExchangeService::solve($people, $excluded, true);
        $this->assertTrue($pairs !== null && in_array($pairs[1], [4, 5], true) && in_array($pairs[2], [4, 5], true));
    }

    public function testPagesForEachSituation(): void
    {
        [, , , $ex] = $this->drawnWithoutDuda();
        $duda = new Browser($this->database);
        $duda->login('duda@exemplo.test');
        $this->assertContains('precisa ser refeito', $duda->get('/amigo-secreto/' . $ex)->body);
        $duda->post('/amigo-secreto/' . $ex . '/responder', ['perfil' => (string) $this->personalProfile((int) $this->database->scalar("SELECT id FROM accounts WHERE display_name = 'Duda'")), 'resposta' => 'nao']);
        $page = $duda->get('/amigo-secreto/' . $ex)->body;
        $this->assertContains('Você não vai participar', $page);
        $this->assertNotContains('Aguardando o sorteio', $page);
    }
}

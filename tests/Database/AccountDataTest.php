<?php
declare(strict_types=1);

namespace Tests\Database;

use App\Core\App;
use App\Core\Database;
use App\Core\HttpException;
use App\Policies\WishPolicy;
use App\Repositories\WishRepository;
use App\Services\AccountDataService;
use App\Services\NotificationService;
use App\Services\ReservationService;
use Tests\DatabaseTestCase;
use Tests\Support\Browser;

/** E6: exportação, exclusão de conta (PRD 20.3; CA-60, CA-63, CA-64) e painel de operação (CA-69). */
final class AccountDataTest extends DatabaseTestCase
{
    private function service(): AccountDataService
    {
        $app = App::boot(DatabaseTestCase::testConfig());
        $app->c->instance(Database::class, $this->database);
        return $app->c->get(AccountDataService::class);
    }

    private function reservations(): ReservationService
    {
        return new ReservationService($this->database, new WishPolicy($this->database), new NotificationService($this->database));
    }

    /** Ana administra o grupo; Marina e Ana têm listas compartilhadas e reservam uma da outra. */
    private function scene(): array
    {
        $ana = $this->makeAccount('Ana');
        $marina = $this->makeAccount('Marina');
        $group = $this->makeGroup($ana, [$marina]);
        foreach ([$marina, $ana] as $a) {
            $this->database->run('INSERT INTO group_profiles (group_id, profile_id, added_by) VALUES (?, ?, ?)', [$group, $this->personalProfile($a), $a]);
        }
        $repo = new WishRepository($this->database);
        $mk = function (int $owner, string $title) use ($repo, $group): int {
            $w = $repo->create(['profile_id' => $this->personalProfile($owner), 'author_account_id' => $owner, 'title' => $title, 'status' => 'active', 'quantity_requested' => 1, 'description' => 'Detalhe pessoal']);
            $this->shareWish($w, $group, $owner);
            return $w;
        };
        $forMarina = $mk($marina, 'Bicicleta azul');
        $forAna1 = $mk($ana, 'Livro de receitas');
        $forAna2 = $mk($ana, 'Caneca grande');
        $this->reservations()->reserve($ana, $forMarina, 1, 'k1');
        $this->reservations()->reserve($marina, $forAna1, 1, 'k2');
        $this->reservations()->reserve($marina, $forAna2, 1, 'k3');
        $bought = (int) $this->database->scalar('SELECT r.id FROM reservations r JOIN wish_units u ON u.id = r.wish_unit_id WHERE u.wish_id = ?', [$forAna2]);
        $this->reservations()->transition($marina, $bought, 'purchased', true);
        return compact('ana', 'marina', 'group', 'forMarina', 'forAna1', 'forAna2');
    }

    private function resStatus(int $wish): array
    {
        return $this->database->one('SELECT r.status, r.author_account_id, r.active_unit_id FROM reservations r JOIN wish_units u ON u.id = r.wish_unit_id WHERE u.wish_id = ? ORDER BY r.id DESC LIMIT 1', [$wish]);
    }

    public function testExportHasOwnDataWithoutSecretsAboutTheOwner(): void
    {
        $s = $this->scene();
        $data = $this->service()->export($s['marina']);
        $json = json_encode($data, JSON_UNESCAPED_UNICODE);
        $this->assertContains('Bicicleta azul', $json);
        $this->assertContains('marina@exemplo.test', $json);
        $own = json_encode([$data['wishes'], $data['offers'], $data['profiles'], $data['notifications'], $data['questions_received']], JSON_UNESCAPED_UNICODE);
        $this->assertNotContains('Ana', $own, 'ninguém que reservou para ela aparece');
        $this->assertNotContains('reserv', $own);
        $this->assertContains('Caneca grande', json_encode($data['my_gifts'], JSON_UNESCAPED_UNICODE), 'presentes que ela mesma escolheu aparecem');
        $this->assertNotContains('token', $json);
    }

    public function testDeletingRecipientAndAuthorAppliesConsequences(): void
    {
        $s = $this->scene();
        $this->assertSame([], $this->service()->blockers($s['marina']));
        $this->service()->delete($s['marina']);

        // Destinatária: desejo retirado, compromisso de Ana encerrado e aviso genérico.
        $this->assertSame('archived', $this->database->scalar('SELECT status FROM wishes WHERE id = ?', [$s['forMarina']]));
        $this->assertSame(null, $this->database->scalar('SELECT description FROM wishes WHERE id = ?', [$s['forMarina']]));
        $this->assertSame('closed', $this->resStatus($s['forMarina'])['status']);
        $note = $this->database->one("SELECT title, body FROM notifications WHERE account_id = ? AND dedupe_key LIKE 'recipient-gone:%'", [$s['ana']]);
        $this->assertTrue($note !== null);
        $this->assertNotContains('Bicicleta', $note['title'] . $note['body']);

        // Autora: reserva simples liberada; compra preservada sem vínculo.
        $this->assertSame('released', $this->resStatus($s['forAna1'])['status']);
        $bought = $this->resStatus($s['forAna2']);
        $this->assertSame('purchased', $bought['status']);
        $this->assertSame(null, $bought['author_account_id']);
        $this->assertTrue($bought['active_unit_id'] !== null, 'a unidade continua bloqueada');

        $acc = $this->database->one('SELECT status, email, display_name FROM accounts WHERE id = ?', [$s['marina']]);
        $this->assertSame('deleted', $acc['status']);
        $this->assertNotContains('marina', $acc['email']);
        $this->assertSame('left', $this->database->scalar('SELECT status FROM memberships WHERE account_id = ?', [$s['marina']]));
        $this->assertSame(0, (int) $this->database->scalar('SELECT COUNT(*) FROM sessions WHERE account_id = ?', [$s['marina']]));
        $this->assertTrue($this->database->scalar('SELECT completed_at FROM account_deletions WHERE account_id = ?', [$s['marina']]) !== null);
    }

    public function testBlockersStopDeletionUntilResolved(): void
    {
        $s = $this->scene();
        $blockers = $this->service()->blockers($s['ana']);
        $this->assertSame(1, count($blockers));
        $this->assertContains('única pessoa que administra', $blockers[0]);
        $e = $this->assertThrows(HttpException::class, fn () => $this->service()->delete($s['ana']));
        $this->assertSame(409, $e->status);
        $this->assertSame('active', $this->database->scalar('SELECT status FROM accounts WHERE id = ?', [$s['ana']]));
    }

    public function testReapplyAfterRestore(): void
    {
        $s = $this->scene();
        $this->service()->delete($s['marina']);
        // Simula backup restaurado de antes da exclusão: conta e reserva voltam.
        $this->database->run("UPDATE accounts SET status = 'active', email = 'marina@exemplo.test' WHERE id = ?", [$s['marina']]);
        $this->assertSame(1, $this->service()->reapplyDeletions());
        $this->assertSame('deleted', $this->database->scalar('SELECT status FROM accounts WHERE id = ?', [$s['marina']]));
        $this->assertSame(0, $this->service()->reapplyDeletions());
    }

    public function testDeletionFlowOverHttpRequiresCodeAndConfirmation(): void
    {
        $s = $this->scene();
        $b = new Browser($this->database);
        $b->login('marina@exemplo.test');

        $export = $b->get('/meu-perfil/exportar');
        $this->assertSame(200, $export->status);
        $this->assertContains('attachment', $export->headers['Content-Disposition'] ?? '');
        $this->assertSame('no-store', $export->headers['Cache-Control'] ?? '');

        $this->assertContains('Digite EXCLUIR', $b->get('/meu-perfil/excluir')->body, 'login recente já vale como confirmação');
        $this->database->run('UPDATE sessions SET reauth_at = UTC_TIMESTAMP(6) - INTERVAL 1 HOUR WHERE account_id = ?', [$s['marina']]);
        $this->assertContains('Enviar código', $b->get('/meu-perfil/excluir')->body);
        $b->post('/meu-perfil/excluir', ['confirm' => 'EXCLUIR']);
        $this->assertSame('active', $this->database->scalar('SELECT status FROM accounts WHERE id = ?', [$s['marina']]), 'sem código não exclui');

        $b->post('/meu-perfil/excluir/confirmar');
        $b->post('/meu-perfil/excluir/confirmar/codigo', ['code' => $b->lastCode('marina@exemplo.test')]);
        $b->post('/meu-perfil/excluir', ['confirm' => 'talvez']);
        $this->assertSame('active', $this->database->scalar('SELECT status FROM accounts WHERE id = ?', [$s['marina']]));
        $res = $b->post('/meu-perfil/excluir', ['confirm' => 'EXCLUIR']);
        $this->assertSame('/entrar?conta=excluida', $res->headers['Location'] ?? '');
        $this->assertSame('deleted', $this->database->scalar('SELECT status FROM accounts WHERE id = ?', [$s['marina']]));
        $this->assertSame(303, $b->get('/inicio')->status);
        $this->assertContains('Sua conta foi excluída', $b->get('/entrar?conta=excluida')->body);
    }

    public function testOpsPanelOnlyForOperatorsAndWithoutGiftData(): void
    {
        $this->scene();
        $b = new Browser($this->database);
        $b->login('marina@exemplo.test');
        $this->assertSame(404, $b->get('/operacao')->status);

        $ops = new Browser($this->database);
        $ops->config = DatabaseTestCase::testConfig()->with(['ops' => ['operators' => ['Ana@Exemplo.test']]]);
        $ops->login('ana@exemplo.test');
        $page = $ops->get('/operacao');
        $this->assertSame(200, $page->status);
        $this->assertContains('Filas e pendências', $page->body);
        $this->assertNotContains('Bicicleta', $page->body);
        $this->assertNotContains('Marina', $page->body);
        $this->assertSame('no-store', $page->headers['Cache-Control'] ?? '');
    }
}

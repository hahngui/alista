<?php
declare(strict_types=1);

namespace Tests\Database;

use Tests\DatabaseTestCase;
use Tests\Support\Browser;

/** Revisão de UX de dez/2026: entrada, convites, grupos, perfis de dependentes e conta sem becos sem saída. */
final class PeopleUxTest extends DatabaseTestCase
{
    public function setUp(): void
    {
        parent::setUp();
        $_SESSION = [];
    }

    private function browser(string $name, ?Browser $sameMail = null): Browser
    {
        $b = new Browser($this->database, $sameMail?->mail);
        $b->login(strtolower($name) . '@exemplo.test', $name);
        return $b;
    }

    private function accountId(string $name): int
    {
        return (int) $this->database->scalar('SELECT id FROM accounts WHERE email = ?', [strtolower($name) . '@exemplo.test']);
    }

    private function managed(Browser $b, string $name, array $groups = []): int
    {
        return (int) substr($b->post('/meu-perfil/perfis', ['name' => $name, 'groups' => $groups])->headers['Location'], strlen('/meu-perfil/perfis/'));
    }

    public function testIncompleteCodeDoesNotSpendAnAttempt(): void
    {
        $b = new Browser($this->database);
        $b->post('/entrar', ['email' => 'ana@exemplo.test']);
        foreach (['', '12', '12345'] as $code) {
            $this->assertContains('O código tem 6 números', $b->post('/entrar/codigo', ['code' => $code])->body);
        }
        $this->assertSame(0, (int) $this->database->scalar('SELECT attempts FROM auth_challenges'));
        $this->assertSame('/entrar/nome', $b->post('/entrar/codigo', ['code' => 'Código: ' . $b->lastCode('ana@exemplo.test')])->headers['Location']);
    }

    public function testExpiredCodeOffersOnlyWhatStillWorks(): void
    {
        $b = new Browser($this->database);
        $b->post('/entrar', ['email' => 'ana@exemplo.test']);
        $this->database->run('UPDATE auth_challenges SET expires_at = UTC_TIMESTAMP(6) - INTERVAL 1 SECOND');
        $body = $b->post('/entrar/codigo', ['code' => '123456'])->body;
        $this->assertContains('Reenviar código', $body);
        $this->assertNotContains('name="code"', $body);
    }

    public function testStaleFormOnEntryGoesBackToTheForm(): void
    {
        $b = new Browser($this->database);
        $res = $b->post('/entrar', ['email' => 'ana@exemplo.test', '_csrf' => 'velho']);
        $this->assertSame('/entrar', $res->headers['Location']);
        $this->assertContains('Tente de novo', $b->get('/entrar')->body);
        $this->assertSame([], $b->mail->sent);
        $this->assertSame(419, $b->post('/familia/grupos', ['name' => 'X', '_csrf' => 'velho'])->status, 'fora da entrada continua recusando');
    }

    public function testOldInviteIsNotPromisedForAnotherDestination(): void
    {
        $ana = $this->browser('Ana');
        $gid = (int) substr($ana->post('/familia/grupos', ['name' => 'Família Souza'])->headers['Location'], strlen('/familia/grupos/'));
        preg_match('~https://alista\.test(/convite/[A-Za-z0-9_-]+)~', $ana->get("/familia/grupos/$gid")->body, $m);
        $this->assertTrue(isset($m[1]), 'grupo novo já mostra o link para convidar');
        $bia = new Browser($this->database, $ana->mail);
        $bia->get($m[1]);
        $this->assertContains('Convite para Família Souza', $bia->get('/entrar')->body);
        $this->assertNotContains('Família Souza', $bia->get('/entrar?volta=/minha-lista')->body);
    }

    public function testMembersSeeSecretSantaAndWhoCanInvite(): void
    {
        $ana = $this->makeAccount('Ana');
        $gid = $this->makeGroup($ana, [$this->makeAccount('Bia')]);
        $body = $this->browser('Bia')->get("/familia/grupos/$gid")->body;
        $this->assertContains('id="amigo-secreto"', $body);
        $this->assertNotContains('Criar amigo-secreto', $body);
        $this->assertContains('Peça o convite a Ana', $body);
    }

    public function testRepeatedMemberActionReturnsToTheGroup(): void
    {
        $gid = $this->makeGroup($this->makeAccount('Ana'), [$bia = $this->makeAccount('Bia')]);
        $m = (int) $this->database->scalar('SELECT id FROM memberships WHERE account_id = ?', [$bia]);
        $ana = $this->browser('Ana');
        $ana->post("/familia/grupos/$gid/membros/$m/remover");
        $this->assertSame("/familia/grupos/$gid#membros", $ana->post("/familia/grupos/$gid/membros/$m/remover")->headers['Location'] ?? null);
    }

    public function testCloseGroupAcceptsNameWithoutAccentsOrCase(): void
    {
        $gid = $this->makeGroup($this->makeAccount('Ana'));
        $ana = $this->browser('Ana');
        $ana->post("/familia/grupos/$gid/encerrar", ['confirm_name' => 'outro nome']);
        $this->assertSame('active', $this->database->scalar('SELECT status FROM family_groups'));
        $ana->post("/familia/grupos/$gid/encerrar", ['confirm_name' => ' familia  TESTE ']);
        $this->assertSame('closed', $this->database->scalar('SELECT status FROM family_groups'));
    }

    public function testManagedProfileStartsInChosenGroupsOnly(): void
    {
        $ana = $this->makeAccount('Ana');
        $mine = $this->makeGroup($ana);
        $foreign = $this->makeGroup($this->makeAccount('Caio'));
        $b = $this->browser('Ana');
        $pid = $this->managed($b, 'Léo', [(string) $mine, (string) $foreign, ['x']]);
        $in = fn () => array_map('intval', array_column($this->database->all('SELECT group_id FROM group_profiles WHERE profile_id = ?', [$pid]), 'group_id'));
        $this->assertSame([$mine], $in(), 'grupo alheio é ignorado');
        $this->assertContains('Parar de mostrar', $b->get("/meu-perfil/perfis/$pid")->body);
        $back = "/meu-perfil/perfis/$pid#grupos";
        $this->assertSame($back, $b->post("/familia/grupos/$mine/perfis/$pid/remover", ['volta' => $back])->headers['Location']);
        $this->assertSame([], $in());
        $bad = $b->post('/meu-perfil/perfis', ['name' => 'L', 'birth_day' => '3', 'birth_month' => '5']);
        $this->assertSame(422, $bad->status);
        $this->assertContains('value="L"', $bad->body);
    }

    public function testDeletingManagedProfileTellsWhoHadChosenAGift(): void
    {
        $ana = $this->makeAccount('Ana');
        $tio = $this->makeAccount('Tio');
        $b = $this->browser('Ana');
        $pid = $this->managed($b, 'Léo');
        $wish = $this->database->insert("INSERT INTO wishes (profile_id, author_account_id, title, status) VALUES (?, ?, 'Bola', 'active')", [$pid, $ana]);
        $this->database->run('INSERT INTO wish_units (wish_id, seq) VALUES (?, 1)', [$wish]);
        $r = $this->reserveUnit($this->unitsOf($wish)[0], $tio);
        $b->post("/meu-perfil/perfis/$pid/excluir");
        $this->assertSame('closed', $this->database->scalar('SELECT status FROM reservations WHERE id = ?', [$r]));
        $this->assertSame('archived', $this->database->scalar('SELECT status FROM wishes WHERE id = ?', [$wish]));
        $this->assertSame(1, (int) $this->database->scalar("SELECT COUNT(*) FROM notifications WHERE account_id = ? AND category = 'reservation'", [$tio]));
        $this->assertSame(0, (int) $this->database->scalar('SELECT COUNT(*) FROM notifications WHERE account_id = ?', [$ana]), 'quem excluiu não descobre a reserva');
    }

    public function testTransferTellsBothSidesAndKeepsTheFamily(): void
    {
        $gid = $this->makeGroup($this->makeAccount('Ana'));
        $ana = $this->browser('Ana');
        $pid = $this->managed($ana, 'Léo', [(string) $gid]);
        $ana->post("/meu-perfil/perfis/$pid/pedidos", ['email' => 'leo@exemplo.test', 'kind' => 'transfer']);
        preg_match('~(/perfil-convite/[A-Za-z0-9_-]+)~', $ana->mail->last()['text'], $m);
        $this->assertContains('Entrar com o outro e-mail', $ana->get($m[1])->body);
        $leo = $this->browser('Leo', $ana);
        $leo->post($m[1]);
        $this->assertSame('Leo aceitou receber o perfil de Léo', $this->database->scalar('SELECT title FROM notifications WHERE account_id = ?', [$this->accountId('Ana')]));
        $ana->post("/meu-perfil/perfis/$pid/pedidos/" . (int) $this->database->scalar("SELECT id FROM profile_requests WHERE status = 'accepted'") . '/confirmar');
        $this->assertSame(200, $leo->get("/familia/grupos/$gid")->status, 'continua no grupo em que a lista já estava');
        $this->assertSame('Sua lista agora é sua', $this->database->scalar('SELECT title FROM notifications WHERE account_id = ?', [$this->accountId('Leo')]));
    }

    public function testGroupNeverStaysWithoutOwnerWhenOwnerDeletesAccount(): void
    {
        $ana = $this->makeAccount('Ana');
        $caio = $this->makeAccount('Caio');
        $bia = $this->makeAccount('Bia');
        $gid = $this->makeGroup($ana, [$caio, $bia]);
        $this->database->run("UPDATE memberships SET role = 'admin' WHERE account_id = ?", [$bia]);
        $this->browser('Ana')->post('/meu-perfil/excluir', ['confirm' => 'excluir']);
        $this->assertSame('owner', $this->database->scalar('SELECT role FROM memberships WHERE group_id = ? AND account_id = ?', [$gid, $bia]));
        $this->assertSame('member', $this->database->scalar('SELECT role FROM memberships WHERE group_id = ? AND account_id = ?', [$gid, $caio]));
    }

    public function testReauthCodeCanBeResentAndExpiredCodeStartsOver(): void
    {
        $this->makeAccount('Ana');
        $b = $this->browser('Ana');
        $this->database->run('UPDATE sessions SET reauth_at = UTC_TIMESTAMP(6) - INTERVAL 1 DAY');
        foreach (['/meu-perfil/excluir', '/meu-perfil/email'] as $url) {
            $this->database->run("DELETE FROM auth_challenges WHERE purpose = 'reauth'");
            $b->post("$url/confirmar");
            $page = $b->get($url)->body;
            $this->assertContains('Reenviar código', $page);
            $this->assertContains('Cancelar', $page);
            $this->assertContains('Código incorreto', $b->post("$url/confirmar/codigo", ['code' => $b->lastCode('ana@exemplo.test') === '000000' ? '111111' : '000000'])->body);
            $this->database->run('UPDATE auth_challenges SET expires_at = UTC_TIMESTAMP(6) - INTERVAL 1 SECOND');
            $late = $b->post("$url/confirmar/codigo", ['code' => '123456'])->body;
            $this->assertContains('Enviar código', $late);
            $this->assertNotContains('name="code"', $late);
        }
    }

    public function testDeleteBlockersLinkToWhereTheyAreSolved(): void
    {
        $gid = $this->makeGroup($this->makeAccount('Ana'), [$this->makeAccount('Bia')]);
        $this->assertContains("/familia/grupos/$gid#membros", $this->browser('Ana')->get('/meu-perfil/excluir')->body);
    }
}

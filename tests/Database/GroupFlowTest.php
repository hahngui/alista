<?php
declare(strict_types=1);

namespace Tests\Database;

use Tests\DatabaseTestCase;
use Tests\Support\Browser;

/** Grupos, convites e participação (PRD 3.3, 20.3; CA-01, CA-05). */
final class GroupFlowTest extends DatabaseTestCase
{
    public function setUp(): void
    {
        parent::setUp();
        $_SESSION = [];
    }

    /** Cria grupo pela tela e devolve [browser do dono, id do grupo, URL do convite]. */
    private function ownerWithInvite(): array
    {
        $this->makeAccount('Ana');
        $ana = new Browser($this->database);
        $ana->login('ana@exemplo.test');
        $res = $ana->post('/familia/grupos', ['name' => 'Família Souza']);
        $gid = (int) substr($res->headers['Location'], strlen('/familia/grupos/'));
        $ana->post("/familia/grupos/$gid/convites");
        $page = $ana->get("/familia/grupos/$gid");
        preg_match('~https://alista\.test(/convite/[A-Za-z0-9_-]+)~', $page->body, $m);
        return [$ana, $gid, $m[1]];
    }

    public function testInviteJoinsRightAwayAndPreservesContext(): void
    {
        [$ana, $gid, $invite] = $this->ownerWithInvite();
        // Bia já tem conta e um desejo publicado antes de entrar (sem grupo nenhum).
        $biaId = $this->makeAccount('Bia');
        $biaProfile = $this->personalProfile($biaId);
        $wish = $this->database->insert("INSERT INTO wishes (profile_id, author_account_id, type, status, title) VALUES (?, ?, 'product', 'active', 'Livro de receitas')", [$biaProfile, $biaId]);
        $bia = new Browser($this->database, $ana->mail, '198.51.100.7');

        // Antes de entrar: só o nome do grupo; página não indexável.
        $page = $bia->get($invite);
        $this->assertSame(200, $page->status);
        $this->assertContains('Família Souza', $page->body);
        $this->assertContains('Entrar no grupo', $page->body);
        $this->assertContains('noindex', $page->body);
        $this->assertNotContains('Ana', $page->body);

        // Verificação do e-mail volta ao convite e entra direto, sem aprovação.
        $res = $bia->login('bia@exemplo.test', 'Bia');
        $this->assertSame($invite, $res->headers['Location']);
        $back = $bia->get($invite);
        $this->assertSame("/familia/grupos/$gid?entrou=1", $back->headers['Location']);
        $this->assertSame('approved', $this->database->scalar('SELECT status FROM memberships WHERE group_id = ? AND account_id = ?', [$gid, $biaId]));
        $this->assertContains('Você entrou em Família Souza', $bia->get("/familia/grupos/$gid?entrou=1")->body);
        $this->assertSame(200, $bia->get("/familia/grupos/$gid")->status);
        $this->assertSame(1, (int) $this->database->scalar('SELECT COUNT(*) FROM group_profiles WHERE group_id = ? AND profile_id = ?', [$gid, $biaProfile]));

        // Os desejos de Bia passam a ser vistos pelo grupo, e Ana é avisada de quem entrou.
        $this->assertSame(1, (int) $this->database->scalar('SELECT COUNT(*) FROM wish_shares WHERE wish_id = ? AND group_id = ?', [$wish, $gid]));
        $this->assertContains('Livro de receitas', $ana->get('/familia/perfis/' . $biaProfile)->body);
        $this->assertSame(1, (int) $this->database->scalar("SELECT COUNT(*) FROM notifications n JOIN accounts a ON a.id = n.account_id WHERE a.email = 'ana@exemplo.test' AND n.category = 'group' AND n.title LIKE 'Bia entrou%'"));
        // Membro não vê e-mail de ninguém.
        $this->assertNotContains('ana@exemplo.test', $bia->get("/familia/grupos/$gid")->body);
    }

    public function testLoggedInMemberJoinsWithOneTap(): void
    {
        [$ana, $gid, $invite] = $this->ownerWithInvite();
        $this->makeAccount('Bia');
        $bia = new Browser($this->database, $ana->mail);
        $bia->login('bia@exemplo.test');
        $this->assertContains('Entrar no grupo', $bia->get($invite)->body);
        $res = $bia->post($invite);
        $this->assertSame("/familia/grupos/$gid?entrou=1", $res->headers['Location']);
        $this->assertSame(200, $bia->get("/familia/grupos/$gid")->status);
    }

    public function testRepeatedOrInvalidInvitationsNeverDuplicateOrGrantAccess(): void
    {
        [$ana, $gid, $invite] = $this->ownerWithInvite();
        $bia = new Browser($this->database, $ana->mail);
        $bia->login('bia@exemplo.test', 'Bia');
        $bia->post($invite);
        $bia->post($invite);
        $this->assertSame(1, (int) $this->database->scalar("SELECT COUNT(*) FROM memberships m JOIN accounts a ON a.id = m.account_id WHERE m.group_id = ? AND a.email = 'bia@exemplo.test'", [$gid]));

        // Vencido e revogado (CA-05).
        $this->database->run('UPDATE invitations SET expires_at = UTC_TIMESTAMP(6) - INTERVAL 1 SECOND');
        $this->assertSame(410, $bia->get($invite)->status);
        $this->database->run('UPDATE invitations SET expires_at = UTC_TIMESTAMP(6) + INTERVAL 1 DAY, revoked_at = UTC_TIMESTAMP(6)');
        $this->assertSame(410, $bia->get($invite)->status);
        $caio = new Browser($this->database, $ana->mail);
        $caio->login('caio@exemplo.test', 'Caio');
        $caio->post($invite);
        $this->assertSame(0, (int) $this->database->scalar("SELECT COUNT(*) FROM memberships m JOIN accounts a ON a.id = m.account_id WHERE a.email = 'caio@exemplo.test'"));
        $this->assertSame(404, $bia->get('/convite/naoexisteestetokenaquinao123')->status);
    }

    public function testEmailInvitationSendsGroupNameAndLinkOnly(): void
    {
        [$ana, $gid] = $this->ownerWithInvite();
        $ana->post("/familia/grupos/$gid/convites", ['email' => 'Tio@Exemplo.test']);
        $m = $ana->mail->last();
        $this->assertSame('tio@exemplo.test', $m['to']);
        $this->assertContains('Família Souza', $m['subject']);
        $this->assertContains('https://alista.test/convite/', $m['text']);
        $this->assertSame('sent', $this->database->scalar('SELECT email_status FROM invitations WHERE email IS NOT NULL'));
    }

    public function testMemberCannotAdministrate(): void
    {
        $ana = $this->makeAccount('Ana');
        $bia = $this->makeAccount('Bia');
        $caio = $this->makeAccount('Caio');
        $gid = $this->makeGroup($ana, [$bia, $caio]);
        $b = new Browser($this->database);
        $b->login('bia@exemplo.test');
        $caioM = (int) $this->database->scalar('SELECT id FROM memberships WHERE account_id = ?', [$caio]);
        $this->assertSame(403, $b->post("/familia/grupos/$gid/membros/$caioM/remover")->status);
        $this->assertSame(403, $b->post("/familia/grupos/$gid/convites")->status);
        $this->assertNotContains('Pedidos de entrada', $b->get("/familia/grupos/$gid")->body);
    }

    public function testAdminLimitsAndOwnerPowers(): void
    {
        $ana = $this->makeAccount('Ana');
        $bia = $this->makeAccount('Bia');
        $caio = $this->makeAccount('Caio');
        $gid = $this->makeGroup($ana, [$bia, $caio]);
        $m = fn (int $acc) => (int) $this->database->scalar('SELECT id FROM memberships WHERE account_id = ? AND group_id = ?', [$acc, $gid]);
        $owner = new Browser($this->database);
        $owner->login('ana@exemplo.test');
        $owner->post("/familia/grupos/$gid/membros/{$m($bia)}/papel", ['role' => 'admin']);
        $this->assertSame('admin', $this->database->scalar('SELECT role FROM memberships WHERE id = ?', [$m($bia)]));

        $admin = new Browser($this->database, $owner->mail);
        $admin->login('bia@exemplo.test');
        $this->assertSame(403, $admin->post("/familia/grupos/$gid/membros/{$m($ana)}/remover")->status, 'admin não remove o responsável');
        $this->assertSame(403, $admin->post("/familia/grupos/$gid/membros/{$m($caio)}/papel", ['role' => 'admin'])->status, 'só o responsável muda papéis');
        $this->assertSame(303, $admin->post("/familia/grupos/$gid/membros/{$m($caio)}/remover")->status);
        $this->assertSame('removed', $this->database->scalar('SELECT status FROM memberships WHERE id = ?', [$m($caio)]));
    }

    public function testLastOwnerMustTransferOrClose(): void
    {
        $ana = $this->makeAccount('Ana');
        $bia = $this->makeAccount('Bia');
        $gid = $this->makeGroup($ana, [$bia]);
        $b = new Browser($this->database);
        $b->login('ana@exemplo.test');
        $b->post("/familia/grupos/$gid/sair");
        $this->assertSame('approved', $this->database->scalar('SELECT status FROM memberships WHERE account_id = ?', [$ana]));
        $biaM = (int) $this->database->scalar('SELECT id FROM memberships WHERE account_id = ?', [$bia]);
        $b->post("/familia/grupos/$gid/membros/$biaM/transferir");
        $this->assertSame('owner', $this->database->scalar('SELECT role FROM memberships WHERE id = ?', [$biaM]));
        $b->post("/familia/grupos/$gid/sair");
        $this->assertSame('left', $this->database->scalar('SELECT status FROM memberships WHERE account_id = ?', [$ana]));
        $this->assertSame(404, $b->get("/familia/grupos/$gid")->status);
    }

    public function testLeavingRemovesSharesOnlyFromThatGroup(): void
    {
        $ana = $this->makeAccount('Ana');
        $bia = $this->makeAccount('Bia');
        $g1 = $this->makeGroup($ana, [$bia]);
        $g2 = $this->makeGroup($ana, [$bia]);
        $biaProfile = $this->personalProfile($bia);
        foreach ([$g1, $g2] as $g) {
            $this->database->run('INSERT INTO group_profiles (group_id, profile_id, added_by) VALUES (?, ?, ?)', [$g, $biaProfile, $bia]);
        }
        $wish = $this->database->insert("INSERT INTO wishes (profile_id, author_account_id, title, status) VALUES (?, ?, 'Livro', 'active')", [$biaProfile, $bia]);
        $this->shareWish($wish, $g1, $bia);
        $this->shareWish($wish, $g2, $bia);
        $b = new Browser($this->database);
        $b->login('bia@exemplo.test');
        $b->post("/familia/grupos/$g1/sair");
        $this->assertSame([$g2], array_map('intval', array_column($this->database->all('SELECT group_id FROM wish_shares WHERE wish_id = ?', [$wish]), 'group_id')));
        $policy = new \App\Policies\ProfilePolicy($this->database);
        $this->assertTrue($policy->canViewAsGiver($ana, $biaProfile), 'acesso legítimo pelo outro grupo continua');
    }

    public function testCloseRevokesInvitesAccessAndShares(): void
    {
        [$ana, $gid, $invite] = $this->ownerWithInvite();
        $anaId = (int) $this->database->scalar("SELECT id FROM accounts WHERE email = 'ana@exemplo.test'");
        $wish = $this->database->insert("INSERT INTO wishes (profile_id, author_account_id, title, status) VALUES (?, ?, 'Livro', 'active')", [$this->personalProfile($anaId), $anaId]);
        $this->shareWish($wish, $gid, $anaId);
        $ana->post("/familia/grupos/$gid/encerrar", ['confirm_name' => 'Outro nome']);
        $this->assertSame('active', $this->database->scalar('SELECT status FROM family_groups WHERE id = ?', [$gid]));
        $ana->post("/familia/grupos/$gid/encerrar", ['confirm_name' => 'Família Souza']);
        $this->assertSame('closed', $this->database->scalar('SELECT status FROM family_groups WHERE id = ?', [$gid]));
        $this->assertSame(0, (int) $this->database->scalar('SELECT COUNT(*) FROM wish_shares WHERE group_id = ?', [$gid]));
        $this->assertSame(410, $ana->get($invite)->status);
        $this->assertSame(404, $ana->get("/familia/grupos/$gid")->status);
    }
}

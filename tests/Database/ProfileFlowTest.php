<?php
declare(strict_types=1);

namespace Tests\Database;

use App\Policies\ProfilePolicy;
use Tests\DatabaseTestCase;
use Tests\Support\Browser;

/** Perfis, preferências, responsáveis e transferência (PRD 7, 10; CA-48, CA-49). */
final class ProfileFlowTest extends DatabaseTestCase
{
    private ProfilePolicy $policy;

    public function setUp(): void
    {
        parent::setUp();
        $_SESSION = [];
        $this->policy = new ProfilePolicy($this->database);
    }

    private function joinGroup(int $groupId, int ...$accounts): void
    {
        foreach ($accounts as $a) {
            $this->database->run('INSERT IGNORE INTO group_profiles (group_id, profile_id, added_by) VALUES (?, ?, ?)', [$groupId, $this->personalProfile($a), $a]);
        }
    }

    public function testGiverVisibilityFollowsApprovedSharedGroups(): void
    {
        $ana = $this->makeAccount('Ana');
        $bia = $this->makeAccount('Bia');
        $caio = $this->makeAccount('Caio');
        $gid = $this->makeGroup($ana, [$bia]);
        $this->joinGroup($gid, $ana, $bia);
        $this->database->run("INSERT INTO memberships (group_id, account_id, status) VALUES (?, ?, 'pending')", [$gid, $caio]);
        $p = $this->personalProfile($bia);
        $this->assertTrue($this->policy->canViewAsGiver($ana, $p));
        $this->assertFalse($this->policy->canViewAsGiver($bia, $p), 'titular nunca é presenteador do próprio perfil');
        $this->assertFalse($this->policy->canViewAsGiver($caio, $p), 'pendente não vê nada');
        $this->assertTrue($this->policy->canManage($bia, $p));
        $this->assertFalse($this->policy->canManage($ana, $p), 'administrador não edita perfil alheio');
        $this->assertSame([$p], array_column($this->policy->giftableProfiles($ana), 'id'));
    }

    public function testPreferencesVisibleOnlyToSharedGroupMembers(): void
    {
        $ana = $this->makeAccount('Ana');
        $bia = $this->makeAccount('Bia');
        $this->makeAccount('Caio');
        $gid = $this->makeGroup($ana, [$bia]);
        $this->joinGroup($gid, $ana, $bia);
        $b = new Browser($this->database);
        $b->login('bia@exemplo.test');
        $p = $this->personalProfile($bia);
        $b->post("/meu-perfil/preferencias/$p", ['likes' => 'Livros de ficção', 'avoid' => '', 'colors' => 'verde', 'notes' => '']);
        $b->post("/meu-perfil/tamanhos/$p", ['item' => 'Camiseta', 'size' => 'M', 'brand' => 'Hering']);
        $a = new Browser($this->database, $b->mail);
        $a->login('ana@exemplo.test');
        $page = $a->get("/familia/perfis/$p");
        $this->assertContains('Livros de ficção', $page->body);
        $this->assertContains('Camiseta', $page->body);
        $this->assertNotContains('bia@exemplo.test', $page->body);
        $c = new Browser($this->database, $b->mail);
        $c->login('caio@exemplo.test');
        $this->assertSame(404, $c->get("/familia/perfis/$p")->status);
        $this->assertSame(403, $c->post("/meu-perfil/preferencias/$p", ['likes' => 'x'])->status);
    }

    public function testManagedProfileLifecycleAndActingAs(): void
    {
        $ana = $this->makeAccount('Ana');
        $b = new Browser($this->database);
        $b->login('ana@exemplo.test');
        $res = $b->post('/meu-perfil/perfis', ['name' => 'Léo', 'birth_day' => '3', 'birth_month' => '5']);
        $pid = (int) substr($res->headers['Location'], strlen('/meu-perfil/perfis/'));
        $this->assertSame('managed', $this->database->scalar('SELECT kind FROM profiles WHERE id = ?', [$pid]));
        $this->assertTrue($this->policy->isManagerOf($ana, $pid));
        // CA-48: na mesma conta, exceção de disponibilidade só no administrado.
        $this->assertTrue($this->policy->canViewAsGiver($ana, $pid));
        $this->assertFalse($this->policy->canViewAsGiver($ana, $this->personalProfile($ana)));

        $b->post('/meu-perfil/perfis/atuar', ['profile_id' => $pid, 'volta' => '/inicio']);
        $this->assertContains('Léo', $b->get('/inicio')->body);
        $this->assertContains('Você está cuidando da lista de', $b->get('/inicio')->body);

        $intruso = $this->makeAccount('Intruso');
        $x = new Browser($this->database, $b->mail);
        $x->login('intruso@exemplo.test');
        $this->assertSame(403, $x->post('/meu-perfil/perfis/atuar', ['profile_id' => $pid])->status);
        $this->assertSame(404, $x->get("/meu-perfil/perfis/$pid")->status);
        $this->assertFalse($this->policy->canViewAsGiver($intruso, $pid));

        $this->assertSame(409, (int) $this->assertThrows(\App\Core\HttpException::class, fn () => (new \App\Services\ProfileService($this->database, $this->policy, $b->app->c->get(\App\Services\Mail\EmailService::class), new \App\Services\Audit($this->database)))->removeManager($ana, $pid, $ana))->status);

        $b->post("/meu-perfil/perfis/$pid/excluir");
        $this->assertSame('deleted', $this->database->scalar('SELECT status FROM profiles WHERE id = ?', [$pid]));
        $this->assertFalse($this->policy->canManage($ana, $pid));
        $this->assertSame(1, (int) $this->database->scalar("SELECT COUNT(*) FROM audit_events WHERE action = 'profile.managed_deleted'"));
    }

    public function testCoManagerNeedsInviteAndAcceptWithMatchingEmail(): void
    {
        $ana = $this->makeAccount('Ana');
        $bia = $this->makeAccount('Bia');
        $this->makeAccount('Caio');
        $gid = $this->makeGroup($ana, [$bia]);
        $b = new Browser($this->database);
        $b->login('ana@exemplo.test');
        $pid = (int) substr($b->post('/meu-perfil/perfis', ['name' => 'Léo'])->headers['Location'], strlen('/meu-perfil/perfis/'));
        $b->post("/familia/grupos/$gid/perfis", ['profile_id' => $pid]);
        $this->assertFalse($this->policy->isManagerOf($bia, $pid), 'participar do grupo não dá papel de responsável');

        $b->post("/meu-perfil/perfis/$pid/pedidos", ['email' => 'bia@exemplo.test', 'kind' => 'co_manager']);
        preg_match('~(/perfil-convite/[A-Za-z0-9_-]+)~', $b->mail->last()['text'], $m);
        $link = $m[1];
        $caio = new Browser($this->database, $b->mail);
        $caio->login('caio@exemplo.test');
        $this->assertSame(403, $caio->post($link)->status);
        $bb = new Browser($this->database, $b->mail);
        $bb->login('bia@exemplo.test');
        $bb->post($link);
        $this->assertTrue($this->policy->isManagerOf($bia, $pid));
        $this->assertSame(1, (int) $this->database->scalar("SELECT COUNT(*) FROM audit_events WHERE action = 'profile.manager_added'"));
        $this->assertSame(410, $bb->get($link)->status, 'link usado não vale de novo');
    }

    public function testTransferToOwnAccountAppliesPersonalPrivacy(): void
    {
        $ana = $this->makeAccount('Ana');
        $tio = $this->makeAccount('Tio');
        $b = new Browser($this->database);
        $b->login('ana@exemplo.test');
        $pid = (int) substr($b->post('/meu-perfil/perfis', ['name' => 'Léo'])->headers['Location'], strlen('/meu-perfil/perfis/'));
        $wish = $this->database->insert("INSERT INTO wishes (profile_id, author_account_id, title, status) VALUES (?, ?, 'Bola', 'active')", [$pid, $ana]);
        $this->database->run('INSERT INTO wish_units (wish_id, seq) VALUES (?, 1)', [$wish]);
        $this->reserveUnit((int) $this->database->scalar('SELECT id FROM wish_units WHERE wish_id = ?', [$wish]), $tio);

        $b->post("/meu-perfil/perfis/$pid/pedidos", ['email' => 'leo@exemplo.test', 'kind' => 'transfer']);
        preg_match('~(/perfil-convite/[A-Za-z0-9_-]+)~', $b->mail->last()['text'], $m);
        $leo = new Browser($this->database, $b->mail);
        $leo->get($m[1]);
        $this->assertSame($m[1], $leo->login('leo@exemplo.test', 'Léo')->headers['Location']);
        $leo->post($m[1]);
        $leoId = (int) $this->database->scalar("SELECT id FROM accounts WHERE email = 'leo@exemplo.test'");
        $this->assertSame('managed', $this->database->scalar('SELECT kind FROM profiles WHERE id = ?', [$pid]), 'só muda após confirmação do responsável');

        $req = (int) $this->database->scalar("SELECT id FROM profile_requests WHERE status = 'accepted'");
        $b->post("/meu-perfil/perfis/$pid/pedidos/$req/confirmar");
        $p = $this->database->one('SELECT kind, account_id FROM profiles WHERE id = ?', [$pid]);
        $this->assertSame('personal', $p['kind']);
        $this->assertSame($leoId, (int) $p['account_id']);
        $this->assertSame($pid, $this->personalProfile($leoId));
        // CA-49: novo titular sob a regra de surpresa; antigo responsável perde a gestão.
        $this->assertFalse($this->policy->canViewAsGiver($leoId, $pid));
        $this->assertFalse((new \App\Policies\WishPolicy($this->database))->canViewAsGiver($leoId, $wish));
        $this->assertFalse($this->policy->canManage($ana, $pid));
        $this->assertTrue($this->policy->canManage($leoId, $pid));
        $this->assertSame(1, (int) $this->database->scalar("SELECT COUNT(*) FROM audit_events WHERE action = 'profile.transferred'"));
    }

    public function testTransferRefusedWhenTargetAlreadyHasAList(): void
    {
        $ana = $this->makeAccount('Ana');
        $leo = $this->makeAccount('Leo');
        $this->database->insert("INSERT INTO wishes (profile_id, author_account_id, title) VALUES (?, ?, 'Já tenho')", [$this->personalProfile($leo), $leo]);
        $b = new Browser($this->database);
        $b->login('ana@exemplo.test');
        $pid = (int) substr($b->post('/meu-perfil/perfis', ['name' => 'Léo'])->headers['Location'], strlen('/meu-perfil/perfis/'));
        $b->post("/meu-perfil/perfis/$pid/pedidos", ['email' => 'leo@exemplo.test', 'kind' => 'transfer']);
        preg_match('~(/perfil-convite/[A-Za-z0-9_-]+)~', $b->mail->last()['text'], $m);
        $l = new Browser($this->database, $b->mail);
        $l->login('leo@exemplo.test');
        $l->post($m[1]);
        $req = (int) $this->database->scalar("SELECT id FROM profile_requests WHERE status = 'accepted'");
        $b->post("/meu-perfil/perfis/$pid/pedidos/$req/confirmar");
        $this->assertSame('managed', $this->database->scalar('SELECT kind FROM profiles WHERE id = ?', [$pid]));
        $this->assertTrue($this->policy->isManagerOf($ana, $pid));
    }

    public function testBasicsValidationAndBirthdayWithoutYear(): void
    {
        $id = $this->makeAccount('Ana');
        $b = new Browser($this->database);
        $b->login('ana@exemplo.test');
        $b->post('/meu-perfil', ['name' => 'Ana Souza', 'birth_day' => '31', 'birth_month' => '2']);
        $this->assertSame('Ana', $this->database->scalar('SELECT display_name FROM accounts WHERE id = ?', [$id]));
        $b->post('/meu-perfil', ['name' => 'Ana Souza', 'birth_day' => '29', 'birth_month' => '2']);
        $p = $this->database->one("SELECT display_name, birth_day, birth_month FROM profiles WHERE account_id = ? AND kind = 'personal'", [$id]);
        $this->assertSame(['display_name' => 'Ana Souza', 'birth_day' => 29, 'birth_month' => 2], $p);
        $this->assertContains('Ana Souza', $b->get('/meu-perfil')->body);
    }

    /** Tela "Sobre": tudo num envio só; o que não veio fica como está; aniversário pela metade não apaga o anterior. */
    public function testAboutSavesEverythingAtOnceAndKeepsWhatWasNotSent(): void
    {
        $id = $this->makeAccount('Ana');
        $p = $this->personalProfile($id);
        $b = new Browser($this->database);
        $b->login('ana@exemplo.test');
        $json = ['accept' => 'application/json'];

        $res = $b->request('POST', "/meu-perfil/sobre/$p", ['name' => 'Ana Souza', 'birth_day' => '7', 'birth_month' => '9', 'likes' => 'café', 'avoid' => '', 'colors' => 'verde', 'notes' => ''], $json);
        $this->assertSame(200, $res->status);
        $out = json_decode($res->body, true);
        $this->assertSame(['ok' => true, 'name' => 'Ana Souza', 'birthday' => '7 de setembro'], $out);
        $this->assertSame('Ana Souza', $this->database->scalar('SELECT display_name FROM accounts WHERE id = ?', [$id]));
        $this->assertSame(['likes' => 'café', 'colors' => 'verde'], $this->database->one('SELECT likes, colors FROM profile_preferences WHERE profile_id = ?', [$p]));

        // Só os gostos (o salvamento automático tira o aniversário incompleto): nome e aniversário continuam.
        $b->request('POST', "/meu-perfil/sobre/$p", ['likes' => 'café e plantas'], $json);
        $row = $this->database->one('SELECT display_name, birth_day, birth_month FROM profiles WHERE id = ?', [$p]);
        $this->assertSame(['display_name' => 'Ana Souza', 'birth_day' => 7, 'birth_month' => 9], $row);
        $this->assertSame(['likes' => 'café e plantas', 'colors' => 'verde'], $this->database->one('SELECT likes, colors FROM profile_preferences WHERE profile_id = ?', [$p]));

        // Aniversário inválido enviado: nada é gravado, nem os gostos do mesmo envio.
        $res = $b->request('POST', "/meu-perfil/sobre/$p", ['birth_day' => '31', 'birth_month' => '2', 'likes' => 'outra coisa'], $json);
        $this->assertSame(422, $res->status);
        $this->assertSame('café e plantas', $this->database->scalar('SELECT likes FROM profile_preferences WHERE profile_id = ?', [$p]));

        // Sem JavaScript: o botão Salvar manda tudo e volta para a tela.
        $res = $b->post("/meu-perfil/sobre/$p", ['name' => 'Ana', 'birth_day' => '', 'birth_month' => '', 'likes' => '', 'avoid' => 'lã', 'colors' => '', 'notes' => '']);
        $this->assertSame('/meu-perfil#sobre', $res->headers['Location']);
        $this->assertSame(null, $this->database->scalar('SELECT birth_day FROM profiles WHERE id = ?', [$p]));
        $this->assertSame(['likes' => null, 'avoid' => 'lã'], $this->database->one('SELECT likes, avoid FROM profile_preferences WHERE profile_id = ?', [$p]));

        // Perfil de outra pessoa: recusado.
        $bia = $this->makeAccount('Bia');
        $res = $b->request('POST', '/meu-perfil/sobre/' . $this->personalProfile($bia), ['likes' => 'x'], $json);
        $this->assertSame(403, $res->status);
    }

    public function testAboutWorksForManagedProfileAndSizesAnswerJson(): void
    {
        $this->makeAccount('Ana');
        $b = new Browser($this->database);
        $b->login('ana@exemplo.test');
        $json = ['accept' => 'application/json'];
        $pid = (int) substr($b->post('/meu-perfil/perfis', ['name' => 'Léo'])->headers['Location'], strlen('/meu-perfil/perfis/'));

        $b->request('POST', "/meu-perfil/sobre/$pid", ['name' => 'Léo', 'birth_day' => '3', 'birth_month' => '5', 'likes' => 'dinossauros'], $json);
        $this->assertSame(['birth_day' => 3, 'birth_month' => 5], $this->database->one('SELECT birth_day, birth_month FROM profiles WHERE id = ?', [$pid]));
        $this->assertContains('dinossauros', $b->get("/meu-perfil/perfis/$pid")->body);

        $res = $b->request('POST', "/meu-perfil/tamanhos/$pid", ['item' => 'Camiseta', 'size' => '6', 'brand' => ''], $json);
        $size = json_decode($res->body, true)['size'];
        $this->assertSame('Camiseta', $size['item']);
        $this->assertSame("/meu-perfil/tamanhos/$pid/{$size['id']}/remover", $size['remove']);
        $res = $b->request('POST', "/meu-perfil/tamanhos/$pid", ['item' => '', 'size' => '6'], $json);
        $this->assertSame(422, $res->status);
        $res = $b->request('POST', $size['remove'], [], $json);
        $this->assertSame(['ok' => true], json_decode($res->body, true));
        $this->assertSame(0, (int) $this->database->scalar('SELECT COUNT(*) FROM profile_sizes WHERE profile_id = ?', [$pid]));
    }
}

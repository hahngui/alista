<?php
declare(strict_types=1);

namespace Tests\Database;

use Tests\DatabaseTestCase;
use Tests\Support\Browser;

/** Entrada, sessão e retomada pela pilha HTTP (PRD 4.2, 4.3, 18.2; CA-01, CA-02, CA-04). */
final class AuthFlowTest extends DatabaseTestCase
{
    public function setUp(): void
    {
        parent::setUp();
        $_SESSION = [];
    }

    public function testProtectedPageRedirectsToLoginKeepingDestination(): void
    {
        $b = new Browser($this->database);
        $res = $b->get('/familia');
        $this->assertSame(303, $res->status);
        $this->assertSame('/entrar?volta=%2Ffamilia', $res->headers['Location']);
        $this->assertContains('Entre para continuar', $b->get('/entrar?volta=%2Ffamilia')->body);
    }

    public function testSignupFlowCreatesAccountAndPersonalProfileAndReturns(): void
    {
        $b = new Browser($this->database);
        $b->get('/entrar?volta=%2Ffamilia');
        $res = $b->post('/entrar', ['email' => 'Nova@Exemplo.test']);
        $this->assertSame('/entrar/codigo', $res->headers['Location']);
        $this->assertContains('nova@exemplo.test', $b->get('/entrar/codigo')->body);
        $res = $b->post('/entrar/codigo', ['code' => $b->lastCode('nova@exemplo.test')]);
        $this->assertSame('/entrar/nome', $res->headers['Location']);
        $this->assertSame(422, $b->post('/entrar/nome', ['name' => 'A'])->status);
        $res = $b->post('/entrar/nome', ['name' => 'Nova Pessoa']);
        $this->assertSame('/familia', $res->headers['Location']);
        $acc = $this->database->one("SELECT id, email_verified_at FROM accounts WHERE email = 'nova@exemplo.test'");
        $this->assertTrue($acc['email_verified_at'] !== null);
        $this->assertSame(1, (int) $this->database->scalar("SELECT COUNT(*) FROM profiles WHERE kind = 'personal' AND account_id = ?", [$acc['id']]));
        $page = $b->get('/familia');
        $this->assertSame(200, $page->status);
        $this->assertContains('Você ainda não está em um grupo', $page->body);
    }

    public function testExistingAccountGoesStraightIn(): void
    {
        $this->makeAccount('Bia');
        $b = new Browser($this->database);
        $res = $b->login('bia@exemplo.test');
        $this->assertSame('/inicio', $res->headers['Location']);
        $this->assertContains('Olá, Bia', $b->get('/inicio')->body);
        $this->assertSame('/inicio', $b->get('/')->headers['Location']);
    }

    public function testWrongCodeShowsRemainingAttemptsWithoutRevealingAccount(): void
    {
        $b = new Browser($this->database);
        $b->post('/entrar', ['email' => 'x@exemplo.test']);
        $code = $b->lastCode('x@exemplo.test');
        $res = $b->post('/entrar/codigo', ['code' => $code === '123456' ? '654321' : '123456']);
        $this->assertSame(422, $res->status);
        $this->assertContains('Você tem mais 4 tentativas', $res->body);
    }

    public function testSessionRotatesAndIsBoundToDatabaseRow(): void
    {
        $this->makeAccount('Bia');
        $b = new Browser($this->database);
        $b->login('bia@exemplo.test');
        $s = $b->sessionData();
        $this->assertTrue(isset($s['_auth']['sid'], $s['_auth']['token']));
        $row = $this->database->one('SELECT token_hash, expires_at > UTC_TIMESTAMP(6) + INTERVAL 399 DAY AS long_enough FROM sessions WHERE id = ?', [$s['_auth']['sid']]);
        $this->assertSame(hash('sha256', hex2bin($s['_auth']['token']), true), $row['token_hash']);
        $this->assertSame(1, (int) $row['long_enough']);
    }

    private static function remember(): string
    {
        return (string) self::testConfig()->get('session.name', 'alista') . '_lembrar';
    }

    public function testRememberCookieKeepsPhoneLoggedInAfterSessionIsLost(): void
    {
        $this->makeAccount('Bia');
        $b = new Browser($this->database);
        $b->login('bia@exemplo.test');
        $sid = $b->sessionData()['_auth']['sid'];
        $this->assertSame($sid . '.' . $b->sessionData()['_auth']['token'], $b->cookies[self::remember()] ?? null);

        $b->loseSession();
        $page = $b->get('/inicio');
        $this->assertSame(200, $page->status);
        $this->assertContains('Olá, Bia', $page->body);
        $this->assertSame($sid, $b->sessionData()['_auth']['sid']);
        $this->assertSame(1, (int) $this->database->scalar('SELECT COUNT(*) FROM sessions'));
    }

    public function testRememberCookieDiesWithLogoutRevokeAndTampering(): void
    {
        $this->makeAccount('Bia');
        $b = new Browser($this->database);
        $b->login('bia@exemplo.test');
        $cookie = $b->cookies[self::remember()];

        // Adulterado: não entra e o cookie é apagado.
        $b->cookies[self::remember()] = preg_replace('/.$/', $cookie[-1] === '0' ? '1' : '0', $cookie);
        $b->loseSession();
        $this->assertSame(303, $b->get('/inicio')->status);
        $this->assertTrue(!isset($b->cookies[self::remember()]));

        // Aparelho encerrado em outro lugar: o cookie deixa de valer.
        $b->cookies[self::remember()] = $cookie;
        $this->database->run("UPDATE sessions SET revoked_at = UTC_TIMESTAMP(6) WHERE id = ?", [(int) explode('.', $cookie)[0]]);
        $this->assertSame(303, $b->get('/inicio')->status);
        $this->assertTrue(!isset($b->cookies[self::remember()]));

        // Sair apaga o cookie.
        $this->database->run('UPDATE auth_challenges SET created_at = created_at - INTERVAL 61 SECOND');
        $b->login('bia@exemplo.test');
        $this->assertTrue(isset($b->cookies[self::remember()]));
        $b->post('/sair');
        $this->assertTrue(!isset($b->cookies[self::remember()]));
        $b->loseSession();
        $this->assertSame(303, $b->get('/inicio')->status);
    }

    public function testRevokeAllDevicesEndsOtherSessionsImmediately(): void
    {
        $this->makeAccount('Bia');
        $phone = new Browser($this->database);
        $laptop = new Browser($this->database, $phone->mail);
        $phone->login('bia@exemplo.test');
        $this->database->run('UPDATE auth_challenges SET created_at = created_at - INTERVAL 61 SECOND');
        $laptop->login('bia@exemplo.test');
        $this->assertSame(200, $phone->get('/meu-perfil/sessoes')->status);
        $this->assertContains('(este aparelho)', $laptop->get('/meu-perfil/sessoes')->body);
        $laptop->post('/meu-perfil/sessoes/encerrar-todas');
        $this->assertSame(303, $phone->get('/inicio')->status, 'CA-04: sessão anterior não autoriza mais');
        $this->assertSame(200, $laptop->get('/inicio')->status);
    }

    public function testIdleAndAbsoluteLimitsAreCheckedOnServer(): void
    {
        $this->makeAccount('Bia');
        $b = new Browser($this->database);
        $b->login('bia@exemplo.test');
        $this->database->run('UPDATE sessions SET last_seen_at = UTC_TIMESTAMP(6) - INTERVAL 181 DAY');
        $this->assertSame(303, $b->get('/inicio')->status);
        $this->assertSame('idle', $this->database->scalar('SELECT revoked_reason FROM sessions'));

        $b2 = new Browser($this->database, $b->mail);
        $this->database->run('UPDATE auth_challenges SET created_at = created_at - INTERVAL 61 SECOND');
        $b2->login('bia@exemplo.test');
        $this->database->run('UPDATE sessions SET expires_at = UTC_TIMESTAMP(6) - INTERVAL 1 SECOND WHERE revoked_at IS NULL');
        $this->assertSame(303, $b2->get('/inicio')->status);
    }

    public function testDeletedAccountLosesAccess(): void
    {
        $id = $this->makeAccount('Bia');
        $b = new Browser($this->database);
        $b->login('bia@exemplo.test');
        $this->database->run("UPDATE accounts SET status = 'deleted' WHERE id = ?", [$id]);
        $this->assertSame(303, $b->get('/inicio')->status);
    }

    public function testLogoutRevokesSession(): void
    {
        $this->makeAccount('Bia');
        $b = new Browser($this->database);
        $b->login('bia@exemplo.test');
        $this->assertSame('/', $b->post('/sair')->headers['Location']);
        $this->assertSame('logout', $this->database->scalar('SELECT revoked_reason FROM sessions'));
        $this->assertSame(303, $b->get('/inicio')->status);
    }

    public function testOpenRedirectIsBlocked(): void
    {
        $this->makeAccount('Bia');
        $b = new Browser($this->database);
        $b->get('/entrar?volta=%2F%2Fevil.example');
        $this->assertSame('/inicio', $b->login('bia@exemplo.test')->headers['Location']);
    }

    public function testEmailChangeRequiresReauthAndVerification(): void
    {
        $id = $this->makeAccount('Bia');
        $b = new Browser($this->database);
        $other = new Browser($this->database, $b->mail);
        $b->login('bia@exemplo.test');
        $this->database->run('UPDATE auth_challenges SET created_at = created_at - INTERVAL 61 SECOND');
        $other->login('bia@exemplo.test');
        $this->database->run('UPDATE sessions SET reauth_at = NULL');
        // Sem revalidação recente não deixa pedir.
        $b->post('/meu-perfil/email', ['email' => 'nova@exemplo.test']);
        $this->assertSame(0, (int) $this->database->scalar("SELECT COUNT(*) FROM auth_challenges WHERE purpose = 'email_change'"));
        $b->post('/meu-perfil/email/confirmar');
        $b->post('/meu-perfil/email/confirmar/codigo', ['code' => $b->lastCode('bia@exemplo.test')]);
        $b->post('/meu-perfil/email', ['email' => 'nova@exemplo.test']);
        $b->post('/meu-perfil/email/codigo', ['code' => $b->lastCode('nova@exemplo.test')]);
        $this->assertSame('nova@exemplo.test', $this->database->scalar('SELECT email FROM accounts WHERE id = ?', [$id]));
        $this->assertSame('O e-mail da sua conta mudou', $b->mail->last()['subject']);
        $this->assertSame('bia@exemplo.test', $b->mail->last()['to']);
        $this->assertSame(303, $other->get('/inicio')->status, 'outras sessões revogadas');
        $this->assertSame(200, $b->get('/inicio')->status);
    }

    public function testEmailOfAnotherAccountIsNotMerged(): void
    {
        $this->makeAccount('Bia');
        $this->makeAccount('Caio');
        $b = new Browser($this->database);
        $b->login('bia@exemplo.test');
        $b->post('/meu-perfil/email', ['email' => 'caio@exemplo.test']);
        $this->assertSame(0, (int) $this->database->scalar("SELECT COUNT(*) FROM auth_challenges WHERE purpose = 'email_change'"));
    }
}

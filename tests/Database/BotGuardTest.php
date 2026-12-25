<?php
declare(strict_types=1);

namespace Tests\Database;

use App\Core\Response;
use App\Services\AuthCodeService;
use App\Services\BotGuard;
use Tests\DatabaseTestCase;
use Tests\Support\Browser;

/** Robôs pedindo códigos para e-mails de terceiros (dez/2026): nada sai sem prova de navegador ou soma certa. */
final class BotGuardTest extends DatabaseTestCase
{
    public function setUp(): void
    {
        parent::setUp();
        $_SESSION = [];
    }

    private static function seal(Response $page): string
    {
        preg_match('/name="selo" value="([^"]+)"/', $page->body, $m);
        return $m[1];
    }

    private static function sum(Response $page): string
    {
        $n = array_flip([1 => 'um', 'dois', 'três', 'quatro', 'cinco', 'seis', 'sete', 'oito', 'nove']);
        if (!preg_match('/Quanto é (\S+) mais (\S+)\?/u', $page->body, $m)) {
            throw new \RuntimeException('A página não pediu a soma');
        }
        return (string) ($n[$m[1]] + $n[$m[2]]);
    }

    private function blocks(string $reason): int
    {
        return (int) $this->database->scalar('SELECT COALESCE(SUM(n), 0) FROM bot_blocks WHERE reason = ?', [$reason]);
    }

    private function unused(string $email, int $n, int $minutesAgo = 30): void
    {
        for ($i = 0; $i < $n; $i++) {
            $this->database->run(
                "INSERT INTO auth_challenges (purpose, email, code_hash, nonce, expires_at, created_at) VALUES ('login', ?, 'x', REPEAT('n', 16), UTC_TIMESTAMP(6), UTC_TIMESTAMP(6) - INTERVAL ? MINUTE)",
                [str_replace('#', (string) $i, $email), $minutesAgo],
            );
        }
    }

    public function testPlainBotGetsTheSumAndNoEmailIsSent(): void
    {
        $b = new Browser($this->database);
        $seal = self::seal($b->get('/entrar'));
        $res = $b->post('/entrar', ['email' => 'vitima@exemplo.test', 'selo' => $seal]);
        $this->assertSame(422, $res->status);
        $this->assertContains('não é um robô', $res->body);
        $this->assertSame([], $b->mail->sent);
        $this->assertSame(1, $this->blocks('rapido'));
        $this->assertSame(0, (int) $this->database->scalar('SELECT COUNT(*) FROM auth_challenges'));
    }

    public function testEachSignalIsCaught(): void
    {
        $b = new Browser($this->database);
        $b->get('/entrar');
        $issue = fn (int $age): string => $b->app->c->get(BotGuard::class)->issue(time() - $age);
        $cases = [
            'armadilha' => Browser::proof($issue(5)) + ['site' => 'http://spam.example'],
            'navegador' => ['selo' => $issue(5), 'prova' => ''],
            'rapido' => Browser::proof($issue(0)),
            'selo' => Browser::proof(preg_replace('/^\d+/', (string) (time() - 60), $issue(5))),
        ];
        foreach ($cases as $reason => $body) {
            $this->assertSame(422, $b->post('/entrar', $body + ['email' => 'v@exemplo.test'])->status, $reason);
            $this->assertSame(1, $this->blocks($reason), $reason);
        }
        $b->post('/entrar', Browser::proof($issue(BotGuard::TTL + 5)) + ['email' => 'v@exemplo.test']);
        $this->assertSame(2, $this->blocks('selo'));
        $this->assertSame([], $b->mail->sent);
    }

    public function testSealBelongsToOneSessionAndHasLimitedUses(): void
    {
        $a = new Browser($this->database);
        $a->get('/entrar');
        $proof = Browser::proof($a->app->c->get(BotGuard::class)->issue(time() - 5));
        $other = new Browser($this->database);
        $other->get('/entrar');
        $this->assertSame(422, $other->post('/entrar', $proof + ['email' => 'x@exemplo.test'])->status);
        for ($i = 0; $i < BotGuard::MAX_USES; $i++) {
            $this->assertSame(303, $a->post('/entrar', $proof + ['email' => "p$i@exemplo.test"])->status);
        }
        $this->assertSame(422, $a->post('/entrar', $proof + ['email' => 'mais@exemplo.test'])->status);
    }

    public function testPersonWithoutJavascriptEntersWithTheSum(): void
    {
        $b = new Browser($this->database);
        $page = $b->post('/entrar', ['email' => 'ana@exemplo.test', 'selo' => self::seal($b->get('/entrar'))]);
        $this->assertContains('value="ana@exemplo.test"', $page->body);
        $wrong = $b->post('/entrar', ['email' => 'ana@exemplo.test', 'selo' => self::seal($page), 'soma' => '99']);
        $this->assertSame(422, $wrong->status);
        $this->assertContains('A resposta não confere', $wrong->body);
        $answer = ['email' => 'ana@exemplo.test', 'selo' => self::seal($wrong), 'soma' => ' ' . self::sum($wrong)];
        $this->assertSame('/entrar/codigo', $b->post('/entrar', $answer)->headers['Location']);
        $this->assertSame(1, count($b->mail->sent));
        // A mesma resposta não serve para um segundo e-mail.
        $this->assertSame(422, $b->post('/entrar', ['email' => 'outra@exemplo.test'] + $answer)->status);
    }

    public function testRepeatedUnusedCodesAskTheSumWithoutRevealingAccount(): void
    {
        $this->makeAccount('Bia');
        $this->unused('bia@exemplo.test', BotGuard::EMAIL_UNCONFIRMED);
        $this->unused('ninguem@exemplo.test', BotGuard::EMAIL_UNCONFIRMED);
        foreach (['bia@exemplo.test', 'ninguem@exemplo.test'] as $email) {
            $b = new Browser($this->database);
            $page = $b->post('/entrar', ['email' => $email]);
            $this->assertSame(422, $page->status);
            $this->assertSame('/entrar/codigo', $b->post('/entrar', ['email' => $email, 'soma' => self::sum($page)])->headers['Location']);
        }
    }

    public function testResendAfterRepeatedCodesGoesBackToTheSum(): void
    {
        $b = new Browser($this->database);
        $b->post('/entrar', ['email' => 'ana@exemplo.test']);
        $this->unused('ana@exemplo.test', 2);
        $this->assertSame('/entrar', $b->post('/entrar/reenviar')->headers['Location']);
        self::sum($b->get('/entrar'));
        $this->assertSame(1, count($b->mail->sent));
    }

    public function testDailyLimitOfUnusedCodesPerAddress(): void
    {
        $this->unused('ana@exemplo.test', AuthCodeService::MAX_UNUSED_EMAIL_DAY, 300);
        $b = new Browser($this->database);
        $page = $b->post('/entrar', ['email' => 'ana@exemplo.test']);
        $res = $b->post('/entrar', ['email' => 'ana@exemplo.test', 'soma' => self::sum($page)]);
        $this->assertContains('Tente de novo mais tarde', $res->body);
        $this->assertSame([], $b->mail->sent);
    }

    public function testWaveAsksEveryoneExceptInvitedPeople(): void
    {
        $calm = new Browser($this->database);
        $this->unused('v#@exemplo.test', BotGuard::WAVE_UNCONFIRMED - 1);
        $this->assertFalse(str_contains($calm->get('/entrar')->body, 'Quanto é'));
        $this->unused('w#@exemplo.test', 1);
        self::sum($calm->get('/entrar'));

        $owner = $this->makeAccount('Bia');
        $group = $this->makeGroup($owner);
        $token = \App\Core\Secrets::token();
        $this->database->run('INSERT INTO invitations (group_id, token_hash, created_by, expires_at) VALUES (?, ?, ?, UTC_TIMESTAMP(6) + INTERVAL 1 DAY)', [$group, \App\Core\Secrets::tokenHash($token), $owner]);
        $guest = new Browser($this->database);
        $guest->get('/convite/' . $token);
        $this->assertFalse(str_contains($guest->get('/entrar')->body, 'Quanto é'));
        $this->assertSame('/entrar/codigo', $guest->post('/entrar', ['email' => 'convidada@exemplo.test'])->headers['Location']);
    }

    public function testIpv6NetworkCountsAsOne(): void
    {
        $s = (new Browser($this->database))->app->c->get(AuthCodeService::class);
        $this->assertSame($s->ipHash('2001:db8:1:2::1'), $s->ipHash('2001:db8:1:2:ffff::9'));
        $this->assertFalse($s->ipHash('2001:db8:1:2::1') === $s->ipHash('2001:db8:1:3::1'));
        $this->assertFalse($s->ipHash('203.0.113.1') === $s->ipHash('203.0.113.2'));
        $this->assertFalse($s->ipHash('::ffff:203.0.113.1') === $s->ipHash('::ffff:203.0.113.2'));
    }
}

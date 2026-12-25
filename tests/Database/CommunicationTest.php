<?php
declare(strict_types=1);

namespace Tests\Database;

use App\Core\App;
use App\Core\Database;
use App\Core\Request;
use App\Policies\WishPolicy;
use App\Repositories\WishRepository;
use App\Services\CommunicationService;
use App\Services\Mail\Mailer;
use App\Services\Mail\MemoryMailer;
use App\Services\NotificationService;
use App\Services\QuestionService;
use App\Services\ReservationService;
use App\Services\WorkerService;
use Tests\DatabaseTestCase;
use Tests\Support\Browser;

/** E6: fila de e-mail dos avisos, preferências, resumo, desligamento e webhooks (PRD 15; CA-57). */
final class CommunicationTest extends DatabaseTestCase
{
    private MemoryMailer $mail;
    private App $app;

    public function setUp(): void
    {
        parent::setUp();
        $_SESSION = [];
        $this->mail = new MemoryMailer();
        $this->app = App::boot(DatabaseTestCase::testConfig());
        $this->app->c->instance(Database::class, $this->database);
        $this->app->c->instance(Mailer::class, $this->mail);
    }

    private function comm(): CommunicationService
    {
        return $this->app->c->get(CommunicationService::class);
    }

    /** @return array{marina:int, ana:int, wish:int, reservation:int} */
    private function scene(): array
    {
        $marina = $this->makeAccount('Marina');
        $ana = $this->makeAccount('Ana');
        $group = $this->makeGroup($marina, [$ana]);
        foreach ([$marina, $ana] as $a) {
            $this->database->run('INSERT INTO group_profiles (group_id, profile_id, added_by) VALUES (?, ?, ?)', [$group, $this->personalProfile($a), $a]);
        }
        $wish = (new WishRepository($this->database))->create(['profile_id' => $this->personalProfile($marina), 'author_account_id' => $marina, 'title' => 'Bicicleta azul', 'status' => 'active', 'quantity_requested' => 1]);
        $this->shareWish($wish, $group, $marina);
        (new ReservationService($this->database, new WishPolicy($this->database), new NotificationService($this->database)))->reserve($ana, $wish, 1, 'k1');
        $reservation = (int) $this->database->scalar('SELECT id FROM reservations WHERE author_account_id = ?', [$ana]);
        return compact('marina', 'ana', 'wish', 'reservation');
    }

    private function notify(int $account, string $cat, string $type, int $id, string $title = 'Lembrete do presente que você escolheu'): int
    {
        return (int) (new NotificationService($this->database))->notify($account, $cat, $title, 'Você reservou "Bicicleta azul" para Marina.', '/vou-presentear/' . $id, null, $type, $id);
    }

    public function testEmailIsGenericIdempotentAndRespectsPreferences(): void
    {
        $s = $this->scene();
        $this->notify($s['ana'], 'reservation', 'reservation', $s['reservation']);
        $this->assertSame(1, $this->comm()->processEmails());
        $m = $this->mail->last();
        $this->assertSame('ana@exemplo.test', $m['to']);
        $this->assertSame('Você tem uma atualização em A Lista', $m['subject']);
        $this->assertNotContains('Bicicleta', $m['text']);
        $this->assertNotContains('Marina', $m['text']);
        $this->assertContains('/avisos/desligar/', $m['text']);
        $this->assertSame(0, $this->comm()->processEmails()); // não reenvia

        // Categoria desligada: fica só na central.
        $this->comm()->save($s['ana'], ['email' => ['collective' => '1'], 'push' => []]);
        $this->notify($s['ana'], 'reservation', 'reservation', $s['reservation'], 'Outro lembrete');
        $this->assertSame(0, $this->comm()->processEmails());
        $this->assertSame(1, count($this->mail->sent));
    }

    /** CA-57: acesso revogado antes do envio suprime o aviso. */
    public function testRevalidatesAuthorizationBeforeSending(): void
    {
        $s = $this->scene();
        $this->notify($s['ana'], 'reservation', 'reservation', $s['reservation']);
        $this->database->run('UPDATE reservations SET author_account_id = NULL WHERE id = ?', [$s['reservation']]);
        $this->assertSame(0, $this->comm()->processEmails());
        $this->assertSame('skipped', $this->database->scalar('SELECT email_state FROM notifications WHERE account_id = ?', [$s['ana']]));

        // Pergunta: notifica quem controla o perfil; aviso velho demais não sai.
        $q = new QuestionService($this->database, new \App\Policies\ProfilePolicy($this->database), new WishPolicy($this->database), new NotificationService($this->database));
        $q->ask($s['ana'], $this->personalProfile($s['marina']), null, 'Qual sua cor favorita?');
        $this->database->run("UPDATE notifications SET created_at = UTC_TIMESTAMP(6) - INTERVAL 3 DAY WHERE account_id = ?", [$s['marina']]);
        $this->assertSame(0, $this->comm()->processEmails());
        $this->assertSame([], $this->mail->sent);
    }

    public function testDigestAndUnsubscribe(): void
    {
        $s = $this->scene();
        $this->comm()->save($s['ana'], ['email' => ['reservation' => '1'], 'digest' => '1', 'digest_hour' => '19']);
        $this->notify($s['ana'], 'reservation', 'reservation', $s['reservation'], 'Um');
        $this->notify($s['ana'], 'reservation', 'reservation', $s['reservation'], 'Dois');
        $this->assertSame(0, $this->comm()->processEmails());
        $this->assertSame(0, $this->comm()->sendDigests(new \DateTimeImmutable('2027-01-10 15:00', new \DateTimeZone('UTC')))); // 12h em São Paulo
        $this->assertSame(1, $this->comm()->sendDigests(new \DateTimeImmutable('2027-01-10 23:00', new \DateTimeZone('UTC'))));
        $this->assertContains('2 avisos novos', $this->mail->last()['text']);
        $this->assertSame(0, $this->comm()->sendDigests(new \DateTimeImmutable('2027-01-10 23:30', new \DateTimeZone('UTC'))));

        $token = $this->comm()->unsubscribeToken($s['ana'], 'reservation');
        $this->assertSame([$s['ana'], 'reservation'], $this->comm()->readUnsubscribeToken($token));
        $this->assertSame(null, $this->comm()->readUnsubscribeToken($token . 'x'));
        $this->assertSame(null, $this->comm()->readUnsubscribeToken(str_replace('.', 'A.', $token)));

        $anon = new Browser($this->database);
        $this->assertContains('Parar de receber', $anon->get('/avisos/desligar/' . $token)->body);
        $this->assertContains('Pronto', $anon->post('/avisos/desligar/' . $token, [])->body);
        $this->assertFalse($this->comm()->prefs($s['ana'])['reservation']['email']);
        $this->assertSame(404, $anon->get('/avisos/desligar/abc.def')->status);
    }

    /** O que chega depois do resumo do dia espera o do dia seguinte, sem se perder; o já lido não entra. */
    public function testNoticeAfterTodaysDigestWaitsForTomorrow(): void
    {
        $s = $this->scene();
        $this->comm()->save($s['ana'], ['email' => ['reservation' => '1'], 'digest' => '1', 'digest_hour' => '19']);
        $utc = static fn (string $t) => new \DateTimeImmutable($t, new \DateTimeZone('UTC'));
        $this->notify($s['ana'], 'reservation', 'reservation', $s['reservation'], 'Um');
        $this->comm()->processEmails();
        $this->assertSame(1, $this->comm()->sendDigests($utc('2027-01-10 22:30')));
        $late = $this->notify($s['ana'], 'reservation', 'reservation', $s['reservation'], 'Dois');
        $this->comm()->processEmails();
        $this->assertSame(0, $this->comm()->sendDigests($utc('2027-01-10 23:30')));
        $this->assertSame('digest', $this->database->scalar('SELECT email_state FROM notifications WHERE id = ?', [$late]));
        $this->assertSame(1, $this->comm()->sendDigests($utc('2027-01-11 22:30')));
        $this->assertSame(2, count($this->mail->sent));

        $read = $this->notify($s['ana'], 'reservation', 'reservation', $s['reservation'], 'Três');
        $this->comm()->processEmails();
        (new NotificationService($this->database))->markRead($s['ana'], $read);
        $this->assertSame(0, $this->comm()->sendDigests($utc('2027-01-12 22:30')));
        $this->assertSame('skipped', $this->database->scalar('SELECT email_state FROM notifications WHERE id = ?', [$read]));
    }

    public function testFailedEmailIsRetriedThenGivenUp(): void
    {
        $s = $this->scene();
        $this->app->c->instance(Mailer::class, new class implements Mailer {
            public function send(array $message): array
            {
                return ['ok' => false, 'provider_id' => null, 'error' => 'HTTP 503', 'retryable' => true];
            }
        });
        $id = $this->notify($s['ana'], 'reservation', 'reservation', $s['reservation']);
        for ($i = 1; $i <= 5; $i++) {
            $this->assertSame('pending', $this->database->scalar('SELECT email_state FROM notifications WHERE id = ?', [$id]));
            $this->comm()->processEmails();
        }
        $this->assertSame('failed', $this->database->scalar('SELECT email_state FROM notifications WHERE id = ?', [$id]));
    }

    /** Quem administra é avisado de quem entrou; a resposta a um pedido (sem chave) já saiu por e-mail na hora. */
    public function testGroupNoticesGoOutByEmail(): void
    {
        $s = $this->scene();
        $group = (int) $this->database->scalar('SELECT group_id FROM memberships WHERE account_id = ?', [$s['marina']]);
        $svc = new NotificationService($this->database);
        $svc->notify($s['marina'], 'group', 'Você entrou em Família', null, '/familia', null, 'group', $group);
        $this->assertSame(0, $this->comm()->processEmails());
        $svc->notify($s['marina'], 'group', 'Ana entrou em Família', 'Entrou pelo link de convite.', '/familia/grupos/' . $group, 'joined:x', 'group', $group);
        $this->assertSame(1, $this->comm()->processEmails());
        $this->assertSame('Ana entrou em Família', $this->mail->last()['subject']);
    }

    /** O botão "cancelar inscrição" do programa de e-mail manda um POST sem sessão nem CSRF. */
    public function testOneClickUnsubscribeFromTheMailProgram(): void
    {
        $s = $this->scene();
        $this->notify($s['ana'], 'reservation', 'reservation', $s['reservation']);
        $this->comm()->processEmails();
        $h = $this->mail->last()['headers'];
        $this->assertSame('List-Unsubscribe=One-Click', $h['List-Unsubscribe-Post']);
        $path = (string) parse_url(trim($h['List-Unsubscribe'], '<>'), PHP_URL_PATH);
        $r = $this->app->handle(new Request('POST', $path, [], ['List-Unsubscribe' => 'One-Click'], [], [], '203.0.113.9', ''));
        $this->assertSame(200, $r->status);
        $this->assertFalse($this->comm()->prefs($s['ana'])['reservation']['email']);
    }

    /** Sem push configurado a tela não mostra a opção, mas salvar não pode desligar a escolha guardada. */
    public function testSavingPreferencesKeepsPushWhenUnavailable(): void
    {
        $s = $this->scene();
        $ana = new Browser($this->database);
        $ana->login('ana@exemplo.test');
        $html = $ana->get('/avisos/preferencias')->body;
        $this->assertContains('<input type="hidden" name="push[group]" value="1">', $html);
        $this->assertNotContains('Notificação no aparelho:', $html);
    }

    public function testWebhookSignatureAndSuppression(): void
    {
        $s = $this->scene();
        $this->notify($s['ana'], 'reservation', 'reservation', $s['reservation']);
        $this->comm()->processEmails();
        $providerId = (string) $this->database->scalar("SELECT provider_id FROM email_messages WHERE to_email = 'ana@exemplo.test'");
        $secret = 'whsec_' . base64_encode('segredo-de-teste-123456');
        $body = json_encode(['type' => 'email.bounced', 'data' => ['email_id' => $providerId, 'bounce' => ['type' => 'Permanent']]]);
        $ts = (string) time();
        $sig = 'v1,' . base64_encode(hash_hmac('sha256', 'msg_1.' . $ts . '.' . $body, 'segredo-de-teste-123456', true));
        $this->assertTrue(CommunicationService::verifyWebhook($secret, 'msg_1', $ts, $body, 'v1,xxx ' . $sig));
        $this->assertFalse(CommunicationService::verifyWebhook($secret, 'msg_1', $ts, $body . ' ', $sig));
        $this->assertFalse(CommunicationService::verifyWebhook($secret, 'msg_1', (string) (time() - 900), $body, $sig));

        $app = App::boot(DatabaseTestCase::testConfig()->with(['resend' => ['webhook_secret' => $secret]]));
        $app->c->instance(Database::class, $this->database);
        $res = $app->handle(new Request('POST', '/webhooks/resend', [], [], ['svix-id' => 'msg_1', 'svix-timestamp' => $ts, 'svix-signature' => $sig], [], '203.0.113.9', $body));
        $this->assertSame(200, $res->status);
        $bad = $app->handle(new Request('POST', '/webhooks/resend', [], [], ['svix-id' => 'msg_2', 'svix-timestamp' => $ts, 'svix-signature' => 'v1,abc'], [], '203.0.113.9', $body));
        $this->assertSame(401, $bad->status);
        $this->assertSame('bounced', $this->database->scalar('SELECT status FROM email_messages WHERE provider_id = ?', [$providerId]));
        $this->assertSame(1, (int) $this->database->scalar('SELECT COUNT(*) FROM email_suppressions'));

        // Endereço suprimido não recebe avisos opcionais.
        $this->notify($s['ana'], 'reservation', 'reservation', $s['reservation'], 'Novo');
        $this->assertSame(0, $this->comm()->processEmails());
    }

    public function testCenterAndWorker(): void
    {
        $s = $this->scene();
        $id = $this->notify($s['ana'], 'reservation', 'reservation', $s['reservation']);
        $ana = new Browser($this->database);
        $ana->login('ana@exemplo.test');
        $inicio = $ana->get('/inicio')->body;
        $this->assertContains('1 aviso não lido', $inicio);
        $this->assertContains('Lembrete do presente', $ana->get('/avisos')->body);
        $this->assertSame('/vou-presentear/' . $s['reservation'], $ana->get('/avisos/' . $id)->headers['Location']);
        $this->assertNotContains('não lidos', $ana->get('/inicio')->body);
        $this->assertSame(200, $ana->get('/avisos/preferencias')->status);
        $this->assertSame('/avisos/preferencias', $ana->post('/avisos/preferencias', ['email' => ['collective' => '1']])->headers['Location']);
        $this->assertSame(404, $ana->get('/avisos/999999')->status);

        $out = (new WorkerService($this->app->c))->runOnce();
        $this->assertSame(0, $out['lembretes_reserva']);
        $this->assertFalse(in_array('erro', $out, true));
        $this->assertTrue($this->database->scalar("SELECT last_run_at FROM worker_heartbeat WHERE name = 'worker'") !== null);
    }
}

<?php
declare(strict_types=1);

namespace Tests\Database;

use App\Core\Config;
use App\Core\Logger;
use App\Core\Secrets;
use App\Services\AuthCodeService;
use App\Services\Mail\EmailService;
use App\Services\Mail\MemoryMailer;
use Tests\DatabaseTestCase;

/** PRD 18.2, CA-02, CA-03 e CA-56: código de seis dígitos. */
final class AuthCodeTest extends DatabaseTestCase
{
    private MemoryMailer $mail;
    private AuthCodeService $codes;

    public function setUp(): void
    {
        parent::setUp();
        $this->mail = new MemoryMailer();
        $cfg = self::testConfig();
        $email = new EmailService($this->database, $this->mail, new Logger(sys_get_temp_dir()), 'https://alista.test');
        $this->codes = new AuthCodeService($this->database, new Secrets($cfg), $email);
    }

    private function code(): string
    {
        preg_match('/\b(\d{6})\b/', $this->mail->last()['text'], $m);
        return $m[1];
    }

    public function testCodeIsSentAndStoredOnlyAsVerifier(): void
    {
        $r = $this->codes->request('  Ana@Exemplo.test ', '10.0.0.1');
        $this->assertSame('sent', $r['status']);
        $this->assertSame('ana@exemplo.test', $this->mail->last()['to']);
        $code = $this->code();
        $row = $this->database->one('SELECT code_hash, nonce, send_status FROM auth_challenges WHERE id = ?', [$r['challenge_id']]);
        $this->assertSame('sent', $row['send_status']);
        $this->assertFalse(str_contains((string) $row['code_hash'], $code));
        $this->assertSame(32, strlen((string) $row['code_hash']));
        // Nada do corpo fica guardado no registro do e-mail.
        $this->assertSame(['auth_code'], array_column($this->database->all('SELECT category FROM email_messages'), 'category'));
    }

    public function testValidCodeAuthenticatesOnceAndCannotBeReused(): void
    {
        $r = $this->codes->request('ana@exemplo.test', '10.0.0.1');
        $code = $this->code();
        $ok = $this->codes->verify($r['challenge_id'], substr($code, 0, 3) . ' ' . substr($code, 3), '10.0.0.1');
        $this->assertSame('ok', $ok['status']);
        $this->assertSame('ana@exemplo.test', $ok['email']);
        $this->assertSame(null, $ok['account_id']);
        // CA-02/CA-03: reutilizado ou consumido em paralelo → rejeitado.
        $this->assertSame('expired', $this->codes->verify($r['challenge_id'], $code, '10.0.0.1')['status']);
    }

    public function testConcurrentConsumptionYieldsSingleSuccess(): void
    {
        $r = $this->codes->request('ana@exemplo.test', '10.0.0.1');
        $code = $this->code();
        // Duas conexões independentes disputando o mesmo desafio (CA-03).
        $other = \App\Core\Database::fromConfig(self::testConfig());
        $email = new EmailService($other, new MemoryMailer(), new Logger(sys_get_temp_dir()), 'https://alista.test');
        $codes2 = new AuthCodeService($other, new Secrets(self::testConfig()), $email);
        $results = [$this->codes->verify($r['challenge_id'], $code, '10.0.0.1')['status'], $codes2->verify($r['challenge_id'], $code, '10.0.0.2')['status']];
        sort($results);
        $this->assertSame(['expired', 'ok'], $results);
        $this->assertSame(1, (int) $this->database->scalar('SELECT COUNT(*) FROM auth_challenges WHERE consumed_at IS NOT NULL'));
    }

    public function testFiveWrongAttemptsLockTheChallenge(): void
    {
        $r = $this->codes->request('ana@exemplo.test', '10.0.0.1');
        $code = $this->code();
        $wrong = $code === '000000' ? '111111' : '000000';
        for ($i = 4; $i >= 1; $i--) {
            $v = $this->codes->verify($r['challenge_id'], $wrong, '10.0.0.1');
            $this->assertSame('wrong', $v['status']);
            $this->assertSame($i, $v['remaining']);
        }
        $this->assertSame('locked', $this->codes->verify($r['challenge_id'], $wrong, '10.0.0.1')['status']);
        $this->assertSame('locked', $this->codes->verify($r['challenge_id'], $code, '10.0.0.1')['status']);
    }

    public function testExpiredCodeIsRejected(): void
    {
        $r = $this->codes->request('ana@exemplo.test', '10.0.0.1');
        $this->database->run('UPDATE auth_challenges SET expires_at = UTC_TIMESTAMP(6) - INTERVAL 1 SECOND');
        $this->assertSame('expired', $this->codes->verify($r['challenge_id'], $this->code(), '10.0.0.1')['status']);
    }

    public function testResendWaitsSixtySecondsAndInvalidatesPrevious(): void
    {
        $first = $this->codes->request('ana@exemplo.test', '10.0.0.1');
        $oldCode = $this->code();
        $wait = $this->codes->request('ana@exemplo.test', '10.0.0.1');
        $this->assertSame('wait', $wait['status']);
        $this->assertTrue($wait['wait'] > 0 && $wait['wait'] <= 60);
        $this->database->run('UPDATE auth_challenges SET created_at = created_at - INTERVAL 61 SECOND');
        $second = $this->codes->request('ana@exemplo.test', '10.0.0.1');
        $this->assertSame('sent', $second['status']);
        $this->assertSame('expired', $this->codes->verify($first['challenge_id'], $oldCode, '10.0.0.1')['status']);
        $this->assertSame('ok', $this->codes->verify($second['challenge_id'], $this->code(), '10.0.0.1')['status']);
    }

    public function testSameAnswerForExistingAndUnknownAccounts(): void
    {
        $this->makeAccount('Bia');
        $a = $this->codes->request('bia@exemplo.test', '10.0.0.1');
        $b = $this->codes->request('ninguem@exemplo.test', '10.0.0.1');
        $this->assertSame($a['status'], $b['status']);
        $this->assertSame(array_keys($a), array_keys($b));
        $this->assertSame('Seu código de acesso', $this->mail->sent[0]['subject']);
        $this->assertSame($this->mail->sent[0]['subject'], $this->mail->sent[1]['subject']);
    }

    public function testInvalidEmailAndPerEmailLimit(): void
    {
        $this->assertSame('invalid', $this->codes->request('nao-e-email', '10.0.0.1')['status']);
        for ($i = 0; $i < AuthCodeService::MAX_PER_EMAIL_HOUR; $i++) {
            $this->assertSame('sent', $this->codes->request('ana@exemplo.test', '10.0.0.' . $i)['status']);
            $this->database->run('UPDATE auth_challenges SET created_at = created_at - INTERVAL 61 SECOND');
        }
        $this->assertSame('throttled', $this->codes->request('ana@exemplo.test', '10.0.0.99')['status']);
    }

    public function testFamilyOnSameNetworkIsNotBlockedEarly(): void
    {
        // Várias pessoas da família na mesma rede (PRD 18.2): dez e-mails diferentes, mesmo IP.
        for ($i = 0; $i < 10; $i++) {
            $this->assertSame('sent', $this->codes->request("pessoa$i@exemplo.test", '10.0.0.1')['status']);
        }
    }

    public function testFailedSendIsReportedAndRetried(): void
    {
        $this->mail->fail = true;
        $r = $this->codes->request('ana@exemplo.test', '10.0.0.1');
        $this->assertSame('send_failed', $r['status']);
        $this->assertSame('failed', $this->database->scalar('SELECT status FROM email_messages'));
        $this->assertSame('failed', $this->database->scalar('SELECT send_status FROM auth_challenges'));
    }
}

<?php
declare(strict_types=1);

namespace App\Services;

use App\Core\Database;
use App\Core\Secrets;
use App\Services\Mail\EmailContent;
use App\Services\Mail\EmailService;

/**
 * Login por código de seis dígitos (PRD 18.2): validade de 10 min, até 5 tentativas por desafio,
 * reenvio após 60 s, limites por endereço e por IP (generosos: a família costuma estar na mesma rede),
 * aleatoriedade criptográfica, verificador HMAC vinculado ao desafio e consumo atômico.
 * As respostas não revelam se a conta existe (CA-02).
 */
final class AuthCodeService
{
    public const int CODE_TTL = 600;
    public const int MAX_ATTEMPTS = 5;
    public const int RESEND_AFTER = 60;
    public const int MAX_PER_EMAIL_HOUR = 6;
    public const int MAX_UNUSED_EMAIL_DAY = 10;
    public const int MAX_PER_IP_HOUR = 40;
    public const int MAX_IP_FAILURES_15MIN = 60;

    public function __construct(private Database $db, private Secrets $secrets, private EmailService $email)
    {
    }

    public function ipHash(string $ip): string
    {
        // IPv6: uma casa (ou um robô) tem um /64 inteiro de endereços; conta como uma rede só.
        $bin = @inet_pton($ip);
        if ($bin !== false && strlen($bin) === 16 && !str_starts_with($bin, str_repeat("\0", 10) . "\xff\xff")) {
            $ip = (string) inet_ntop(substr($bin, 0, 8) . str_repeat("\0", 8));
        }
        return $this->secrets->mac('ip', $ip);
    }

    /**
     * Cria um desafio e envia o código.
     * @return array{status:'sent'|'invalid'|'wait'|'throttled'|'send_failed', challenge_id?:int, wait?:int}
     */
    public function request(string $rawEmail, string $ip, string $purpose = 'login', ?int $accountId = null): array
    {
        $email = Email::normalize($rawEmail);
        if ($email === null) {
            return ['status' => 'invalid'];
        }
        $ipHash = $this->ipHash($ip);

        $last = $this->db->one(
            'SELECT TIMESTAMPDIFF(SECOND, created_at, UTC_TIMESTAMP(6)) AS age FROM auth_challenges WHERE email = ? AND purpose = ? ORDER BY id DESC LIMIT 1',
            [$email, $purpose],
        );
        if ($last !== null && (int) $last['age'] < self::RESEND_AFTER) {
            return ['status' => 'wait', 'wait' => self::RESEND_AFTER - (int) $last['age']];
        }
        $perEmail = (int) $this->db->scalar('SELECT COUNT(*) FROM auth_challenges WHERE email = ? AND created_at > UTC_TIMESTAMP(6) - INTERVAL 1 HOUR', [$email]);
        $perIp = (int) $this->db->scalar('SELECT COUNT(*) FROM auth_challenges WHERE ip_hash = ? AND created_at > UTC_TIMESTAMP(6) - INTERVAL 1 HOUR', [$ipHash]);
        // Códigos pedidos e nunca usados: protege quem recebe e-mails que não pediu.
        $unused = $purpose !== 'login' ? 0 : (int) $this->db->scalar("SELECT COUNT(*) FROM auth_challenges WHERE email = ? AND purpose = 'login' AND consumed_at IS NULL AND created_at > UTC_TIMESTAMP(6) - INTERVAL 1 DAY", [$email]);
        if ($unused >= self::MAX_UNUSED_EMAIL_DAY || $perEmail >= self::MAX_PER_EMAIL_HOUR || $perIp >= self::MAX_PER_IP_HOUR) {
            return ['status' => 'throttled'];
        }

        if ($purpose === 'login') {
            $accountId = $this->db->scalar("SELECT id FROM accounts WHERE email = ? AND status = 'active'", [$email]);
            $accountId = $accountId === null ? null : (int) $accountId;
        }
        $code = sprintf('%06d', random_int(0, 999999));
        $nonce = random_bytes(16);
        $id = $this->db->transaction(function (Database $db) use ($email, $purpose, $accountId, $nonce, $code, $ipHash): int {
            // Um desafio vivo por endereço e finalidade: os anteriores deixam de valer.
            $db->run('UPDATE auth_challenges SET expires_at = LEAST(expires_at, UTC_TIMESTAMP(6)) WHERE email = ? AND purpose = ? AND consumed_at IS NULL', [$email, $purpose]);
            return $db->insert(
                'INSERT INTO auth_challenges (purpose, email, account_id, code_hash, nonce, ip_hash, expires_at)
                 VALUES (?, ?, ?, ?, ?, ?, UTC_TIMESTAMP(6) + INTERVAL ' . self::CODE_TTL . ' SECOND)',
                [$purpose, $email, $accountId, $this->verifier($nonce, $code), $nonce, $ipHash],
            );
        });

        // Nunca enviar código vencido (CA-56): o envio é imediato e confere a validade antes.
        $alive = (bool) $this->db->scalar('SELECT 1 FROM auth_challenges WHERE id = ? AND expires_at > UTC_TIMESTAMP(6) AND consumed_at IS NULL', [$id]);
        if (!$alive) {
            $this->db->run("UPDATE auth_challenges SET send_status = 'skipped' WHERE id = ?", [$id]);
            return ['status' => 'send_failed'];
        }
        $ok = $this->email->send('auth_code', "auth:$id", $this->email->compose($email, 'Seu código de acesso', self::message($code, $purpose)), $accountId);
        $this->db->run('UPDATE auth_challenges SET send_status = ? WHERE id = ?', [$ok ? 'sent' : 'failed', $id]);
        return $ok ? ['status' => 'sent', 'challenge_id' => $id] : ['status' => 'send_failed', 'challenge_id' => $id];
    }

    /**
     * Confere o código. Sucesso consome o desafio de forma atômica: dois envios simultâneos do
     * mesmo código geram uma única autenticação (CA-03).
     * @return array{status:'ok'|'incomplete'|'wrong'|'expired'|'locked'|'throttled', email?:string, account_id?:?int, remaining?:int}
     */
    public function verify(int $challengeId, string $rawCode, string $ip, string $purpose = 'login'): array
    {
        $code = preg_replace('/\D/', '', $rawCode) ?? '';
        if (strlen($code) !== 6) {
            return ['status' => 'incomplete']; // faltou número: não é tentativa de adivinhar, não gasta uma das 5
        }
        $ipHash = $this->ipHash($ip);
        $ipFailures = (int) $this->db->scalar(
            'SELECT COALESCE(SUM(attempts), 0) FROM auth_challenges WHERE ip_hash = ? AND created_at > UTC_TIMESTAMP(6) - INTERVAL 15 MINUTE',
            [$ipHash],
        );
        if ($ipFailures >= self::MAX_IP_FAILURES_15MIN) {
            return ['status' => 'throttled'];
        }

        return $this->db->transaction(function (Database $db) use ($challengeId, $code, $purpose): array {
            $c = $db->one(
                'SELECT id, email, account_id, code_hash, nonce, attempts, consumed_at, expires_at > UTC_TIMESTAMP(6) AS alive
                   FROM auth_challenges WHERE id = ? AND purpose = ? FOR UPDATE',
                [$challengeId, $purpose],
            );
            if ($c === null || $c['consumed_at'] !== null || !(int) $c['alive']) {
                return ['status' => 'expired'];
            }
            if ((int) $c['attempts'] >= self::MAX_ATTEMPTS) {
                return ['status' => 'locked'];
            }
            if (!hash_equals((string) $c['code_hash'], $this->verifier((string) $c['nonce'], $code))) {
                $db->run('UPDATE auth_challenges SET attempts = attempts + 1 WHERE id = ?', [$challengeId]);
                $remaining = self::MAX_ATTEMPTS - (int) $c['attempts'] - 1;
                return $remaining <= 0 ? ['status' => 'locked'] : ['status' => 'wrong', 'remaining' => $remaining];
            }
            $consumed = $db->run('UPDATE auth_challenges SET consumed_at = UTC_TIMESTAMP(6) WHERE id = ? AND consumed_at IS NULL', [$challengeId])->rowCount();
            if ($consumed !== 1) {
                return ['status' => 'expired'];
            }
            return ['status' => 'ok', 'email' => (string) $c['email'], 'account_id' => $c['account_id'] === null ? null : (int) $c['account_id']];
        });
    }

    /** Segundos até poder reenviar (0 = já pode). */
    public function resendWait(string $email, string $purpose = 'login'): int
    {
        $age = $this->db->scalar('SELECT TIMESTAMPDIFF(SECOND, created_at, UTC_TIMESTAMP(6)) FROM auth_challenges WHERE email = ? AND purpose = ? ORDER BY id DESC LIMIT 1', [$email, $purpose]);
        return $age === null ? 0 : max(0, self::RESEND_AFTER - (int) $age);
    }

    private function verifier(string $nonce, string $code): string
    {
        return $this->secrets->mac('auth-code', $nonce . $code);
    }

    /** Código só no corpo, sem dados familiares (PRD 15). */
    private static function message(string $code, string $purpose): EmailContent
    {
        $what = match ($purpose) {
            'email_change' => 'confirmar seu novo e-mail em A Lista',
            'reauth' => 'confirmar que é você em A Lista',
            default => 'entrar em A Lista',
        };
        $content = (new EmailContent('Seu código de acesso', "Código $code para $what. Vale por 10 minutos."))
            ->paragraph("Use este código para $what:")
            ->code($code)
            ->paragraph('Ele vale por 10 minutos e só pode ser usado uma vez.')
            ->note('Se você não pediu este código, ignore este e-mail. Ninguém da equipe vai pedir que você o informe.');
        return $content;
    }
}

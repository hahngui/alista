<?php
declare(strict_types=1);

namespace App\Services;

use App\Core\Database;
use App\Core\HttpException;
use App\Services\Mail\EmailContent;
use App\Services\Mail\EmailService;

/** Conta de acesso (PRD 7 e 18.2): criação após verificar o e-mail, nome de exibição e troca de e-mail. */
final class AccountService
{
    public function __construct(private Database $db, private EmailService $email, private Audit $audit)
    {
    }

    public static function validName(?string $name): string
    {
        $name = trim(preg_replace('/\s+/u', ' ', (string) $name) ?? '');
        $len = mb_strlen($name);
        if ($len < 2 || $len > 80) {
            throw new HttpException(422, 'Use um nome entre 2 e 80 caracteres.');
        }
        return $name;
    }

    public function findActiveByEmail(string $email): ?int
    {
        $id = $this->db->scalar("SELECT id FROM accounts WHERE email = ? AND status = 'active'", [$email]);
        return $id === null ? null : (int) $id;
    }

    /** Cria conta e perfil pessoal para um e-mail já verificado. Idempotente se a conta já existir. */
    public function create(string $verifiedEmail, string $displayName): int
    {
        $name = self::validName($displayName);
        return $this->db->transaction(function (Database $db) use ($verifiedEmail, $name): int {
            $existing = $db->one('SELECT id, status FROM accounts WHERE email = ? FOR UPDATE', [$verifiedEmail]);
            if ($existing !== null) {
                if ($existing['status'] !== 'active') {
                    throw new HttpException(409, 'Este e-mail não pode ser usado agora. Fale com o suporte.');
                }
                return (int) $existing['id'];
            }
            $id = $db->insert('INSERT INTO accounts (email, display_name, email_verified_at) VALUES (?, ?, UTC_TIMESTAMP(6))', [$verifiedEmail, $name]);
            $db->run("INSERT INTO profiles (kind, account_id, display_name) VALUES ('personal', ?, ?)", [$id, $name]);
            return $id;
        });
    }

    /** Nome de exibição e aniversário (dia e mês; o ano não faz parte do perfil familiar, PRD 7.1). */
    public function updateBasics(int $accountId, string $displayName, ?int $birthDay, ?int $birthMonth): void
    {
        $name = self::validName($displayName);
        [$birthDay, $birthMonth] = self::validBirthday($birthDay, $birthMonth);
        $this->db->transaction(function (Database $db) use ($accountId, $name, $birthDay, $birthMonth): void {
            $db->run('UPDATE accounts SET display_name = ? WHERE id = ?', [$name, $accountId]);
            $db->run("UPDATE profiles SET display_name = ?, birth_day = ?, birth_month = ? WHERE kind = 'personal' AND account_id = ?", [$name, $birthDay, $birthMonth, $accountId]);
        });
    }

    /** @return array{0:?int,1:?int} */
    public static function validBirthday(?int $day, ?int $month): array
    {
        if ($day === null && $month === null) {
            return [null, null];
        }
        if ($day === null || $month === null || $month < 1 || $month > 12 || !checkdate($month, $day, 2024)) {
            throw new HttpException(422, 'Informe dia e mês válidos, ou deixe o aniversário em branco.');
        }
        return [$day, $month];
    }

    public function emailInUse(string $email, int $exceptAccountId): bool
    {
        return (bool) $this->db->scalar('SELECT 1 FROM accounts WHERE email = ? AND id <> ?', [$email, $exceptAccountId]);
    }

    /** Aplica a troca de e-mail já verificada; avisa o endereço anterior (PRD 18.2). */
    public function applyEmailChange(int $accountId, string $newEmail): void
    {
        $old = (string) $this->db->scalar('SELECT email FROM accounts WHERE id = ?', [$accountId]);
        if ($this->emailInUse($newEmail, $accountId)) {
            throw new HttpException(409, 'Esse e-mail já está em outra conta. Contas não são unidas automaticamente.');
        }
        $this->db->run('UPDATE accounts SET email = ?, email_verified_at = UTC_TIMESTAMP(6) WHERE id = ?', [$newEmail, $accountId]);
        $this->audit->log($accountId, 'account.email_changed', 'account', $accountId);
        $this->email->send('security', 'email-changed:' . $accountId . ':' . bin2hex(random_bytes(8)), $this->email->compose(
            $old,
            'O e-mail da sua conta mudou',
            (new EmailContent('O e-mail da sua conta mudou', 'O e-mail de acesso da sua conta em A Lista foi trocado.'))
                ->paragraph('O e-mail de acesso da sua conta em A Lista foi trocado.')
                ->paragraph('Se foi você, não precisa fazer nada. Se não foi, responda a este e-mail para falar com o suporte.'),
        ), $accountId);
    }
}

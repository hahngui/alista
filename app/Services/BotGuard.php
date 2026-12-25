<?php
declare(strict_types=1);

namespace App\Services;

use App\Core\Database;
use App\Core\Request;
use App\Core\Secrets;
use App\Core\Session;

/**
 * Proteção contra robôs no pedido de código (/entrar). O abuso real (dez/2026) eram robôs pedindo códigos
 * para e-mails de terceiros, devagar e sem repetir muito, então limite por IP não basta.
 *
 * Pessoas não percebem nada: o navegador resolve uma conta pequena (public/entrar.js) enquanto o e-mail é
 * digitado. Quem falha em qualquer sinal não é barrado: responde a uma soma simples. A soma também aparece
 * quando o mesmo e-mail pede vários códigos sem usar nenhum, ou quando há uma onda de códigos não usados.
 * Nada aqui depende de a conta existir (CA-02).
 */
final class BotGuard
{
    public const string TRAP = 'site';          // campo escondido: gente não vê, robô preenche
    public const int POW_BITS = 12;
    public const int MIN_SECONDS = 2;
    public const int TTL = 43200;
    public const int MAX_USES = 3;              // corrigir o e-mail e reenviar sem recarregar
    public const int EMAIL_UNCONFIRMED = 3;     // códigos não usados em 24 h para o mesmo e-mail
    public const int WAVE_UNCONFIRMED = 8;      // idem, no site todo
    private const string QUESTION = '_bot_question';
    private const string USED = '_bot_used';
    private const array NUMBERS = [1 => 'um', 'dois', 'três', 'quatro', 'cinco', 'seis', 'sete', 'oito', 'nove'];

    public function __construct(private Database $db, private Secrets $secrets, private Session $session)
    {
    }

    /** Selo do formulário: hora de emissão assinada e presa a esta sessão. */
    public function issue(?int $at = null): string
    {
        $body = ($at ?? time()) . '.' . bin2hex(random_bytes(8));
        return $body . '.' . $this->sign($body);
    }

    /** Cria (ou troca) a soma e devolve a pergunta. */
    public function ask(): string
    {
        [$a, $b] = [random_int(1, 9), random_int(1, 9)];
        $this->session->set(self::QUESTION, $a + $b);
        return 'Quanto é ' . self::NUMBERS[$a] . ' mais ' . self::NUMBERS[$b] . '?';
    }

    /** @return string|null motivo para pedir a soma, ou null se o pedido pode seguir */
    public function check(Request $request, string $email, bool $invited): ?string
    {
        $answer = $request->input('soma');
        $expected = $this->session->get(self::QUESTION);
        if (is_string($answer) && $expected !== null) {
            $this->session->forget(self::QUESTION); // cada pergunta vale uma resposta
            return trim($answer) === (string) $expected ? null : $this->blocked('soma');
        }
        $reason = $this->signal($request) ?? $this->mustAsk($email, $invited);
        return $reason === null ? null : $this->blocked($reason);
    }

    /** A soma é necessária mesmo com o navegador em ordem? */
    public function mustAsk(?string $email, bool $invited): ?string
    {
        if ($email !== null && $this->emailRepeats($email)) {
            return 'repetido';
        }
        // Quem chegou por um convite válido não paga pela onda.
        return !$invited && $this->wave() ? 'onda' : null;
    }

    public function emailRepeats(string $email): bool
    {
        return (int) $this->db->scalar(
            "SELECT COUNT(*) FROM auth_challenges WHERE email = ? AND purpose = 'login' AND consumed_at IS NULL AND created_at > UTC_TIMESTAMP(6) - INTERVAL 1 DAY",
            [$email],
        ) >= self::EMAIL_UNCONFIRMED;
    }

    private function wave(): bool
    {
        $r = $this->db->one(
            "SELECT COALESCE(SUM(consumed_at IS NULL), 0) AS unused, COALESCE(SUM(consumed_at IS NOT NULL), 0) AS used FROM auth_challenges
              WHERE purpose = 'login' AND created_at BETWEEN UTC_TIMESTAMP(6) - INTERVAL 1 DAY AND UTC_TIMESTAMP(6) - INTERVAL 10 MINUTE",
        );
        return (int) $r['unused'] >= self::WAVE_UNCONFIRMED && (int) $r['unused'] > 2 * (int) $r['used'];
    }

    private function signal(Request $request): ?string
    {
        if ($request->input(self::TRAP, '') !== '') {
            return 'armadilha';
        }
        $token = $request->input('selo');
        $parts = is_string($token) ? explode('.', $token) : [];
        if (count($parts) !== 3 || !hash_equals($this->sign($parts[0] . '.' . $parts[1]), $parts[2])) {
            return 'selo';
        }
        $age = time() - (int) $parts[0];
        $used = (array) $this->session->get(self::USED, []);
        $uses = (int) ($used[$parts[1]] ?? 0);
        if ($age > self::TTL || $uses >= self::MAX_USES) {
            return 'selo';
        }
        if ($age < self::MIN_SECONDS) {
            return 'rapido';
        }
        $n = $request->input('prova');
        if (!is_string($n) || !ctype_digit($n) || strlen($n) > 12 || !self::proves($token, $n)) {
            return 'navegador';
        }
        unset($used[$parts[1]]);
        $used[$parts[1]] = $uses + 1;
        $this->session->set(self::USED, array_slice($used, -20, null, true));
        return null;
    }

    /** SHA-256 de "selo:n" começa com POW_BITS bits zero. Mesma conta em public/entrar.js. */
    public static function proves(string $token, string $n): bool
    {
        $head = unpack('N', hash('sha256', $token . ':' . $n, true))[1];
        return $head >> (32 - self::POW_BITS) === 0;
    }

    private function sign(string $body): string
    {
        return bin2hex($this->secrets->mac('bot-guard', $this->session->csrfToken() . "\0" . $body));
    }

    private function blocked(string $reason): string
    {
        $this->db->run('INSERT INTO bot_blocks (day, reason, n) VALUES (UTC_DATE(), ?, 1) ON DUPLICATE KEY UPDATE n = n + 1', [$reason]);
        return $reason;
    }
}

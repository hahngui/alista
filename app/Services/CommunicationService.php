<?php
declare(strict_types=1);

namespace App\Services;

use App\Core\Database;
use App\Core\Logger;
use App\Core\Secrets;
use App\Policies\GroupPolicy;
use App\Policies\ProfilePolicy;
use App\Policies\WishPolicy;
use App\Services\Mail\EmailContent;
use App\Services\Mail\EmailService;

/**
 * Entrega dos avisos por e-mail (PRD 15). A central é a fonte; esta fila persistente decide e envia.
 * - Preferência por categoria e canal, resumo diário e desligamento simples por link assinado.
 * - Revalida a autorização na hora de enviar (sair do grupo ou do coletivo cancela avisos antigos).
 * - Assunto e prévia genéricos quando o tema pode estragar a surpresa; o detalhe só aparece após entrar.
 * - Chave de idempotência por aviso, guardada em email_messages além das 24 h do Resend.
 */
final class CommunicationService
{
    /** Categorias que a pessoa controla. Segurança e código de acesso não estão aqui: sempre vão. */
    public const array CATEGORIES = [
        'reservation' => ['Presentes que você escolheu', 'Lembretes e mudanças nos desejos que você reservou.'],
        'collective' => ['Presentes coletivos', 'Convites, contribuições e mudanças de situação.'],
        'exchange' => ['Amigo-secreto', 'Convites e aviso de sorteio, sem o nome do sorteado.'],
        'question' => ['Perguntas', 'Perguntas recebidas e respostas às suas.'],
        'occasion' => ['Datas e lembretes', 'Aniversários e ocasiões que você ativou.'],
        'price' => ['Preços', 'Alertas dos preços que você acompanha por e-mail.'],
        'group' => ['Grupos', 'Quando alguém entra no seu grupo ou aceita cuidar de uma lista com você.'],
    ];

    /** Temas em que o assunto do e-mail nunca descreve o conteúdo. */
    private const array GENERIC = ['reservation', 'collective', 'exchange', 'question', 'price'];

    public const int MAX_AGE_HOURS = 48;

    /** Tentativas de um mesmo e-mail antes de desistir (uma por passada do worker). */
    private const int MAX_ATTEMPTS = 5;

    /** Falhas seguidas que encerram a passada: o provedor deve estar fora do ar. */
    private const int STOP_AFTER_FAILURES = 3;

    public function __construct(
        private Database $db,
        private EmailService $email,
        private Secrets $secrets,
        private ProfilePolicy $profiles,
        private WishPolicy $wishes,
        private GroupPolicy $groups,
        private Logger $logger,
    ) {
    }

    /** @return array<string,array{email:bool,push:bool}> */
    public function prefs(int $accountId): array
    {
        $out = [];
        foreach (self::CATEGORIES as $cat => $_) {
            $out[$cat] = ['email' => true, 'push' => true];
        }
        foreach ($this->db->all('SELECT category, email, push FROM notification_prefs WHERE account_id = ?', [$accountId]) as $r) {
            if (isset($out[$r['category']])) {
                $out[$r['category']] = ['email' => (bool) $r['email'], 'push' => (bool) $r['push']];
            }
        }
        return $out;
    }

    /** @return array{email_digest:bool,digest_hour:int,emails_off:bool} */
    public function settings(int $accountId): array
    {
        $r = $this->db->one('SELECT email_digest, digest_hour, emails_off FROM comm_settings WHERE account_id = ?', [$accountId]);
        return ['email_digest' => (bool) ($r['email_digest'] ?? false), 'digest_hour' => (int) ($r['digest_hour'] ?? 19), 'emails_off' => (bool) ($r['emails_off'] ?? false)];
    }

    public function save(int $accountId, array $in): void
    {
        $email = (array) ($in['email'] ?? []);
        $push = (array) ($in['push'] ?? []);
        $this->db->transaction(function () use ($accountId, $email, $push, $in): void {
            foreach (self::CATEGORIES as $cat => $_) {
                $this->db->run(
                    'INSERT INTO notification_prefs (account_id, category, email, push) VALUES (?, ?, ?, ?) ON DUPLICATE KEY UPDATE email = VALUES(email), push = VALUES(push)',
                    [$accountId, $cat, !empty($email[$cat]) ? 1 : 0, !empty($push[$cat]) ? 1 : 0],
                );
            }
            $this->db->run(
                'INSERT INTO comm_settings (account_id, email_digest, digest_hour, emails_off) VALUES (?, ?, ?, ?)
                 ON DUPLICATE KEY UPDATE email_digest = VALUES(email_digest), digest_hour = VALUES(digest_hour), emails_off = VALUES(emails_off)',
                [$accountId, !empty($in['digest']) ? 1 : 0, max(0, min(23, (int) ($in['digest_hour'] ?? $this->settings($accountId)['digest_hour']))), !empty($in['emails_off']) ? 1 : 0],
            );
        });
    }

    public function disableCategory(int $accountId, string $category): void
    {
        if ($category === 'all') {
            $this->db->run('INSERT INTO comm_settings (account_id, emails_off) VALUES (?, 1) ON DUPLICATE KEY UPDATE emails_off = 1', [$accountId]);
            return;
        }
        if (!isset(self::CATEGORIES[$category])) {
            return;
        }
        $push = $this->prefs($accountId)[$category]['push'];
        $this->db->run('INSERT INTO notification_prefs (account_id, category, email, push) VALUES (?, ?, 0, ?) ON DUPLICATE KEY UPDATE email = 0', [$accountId, $category, $push ? 1 : 0]);
    }

    /** Link de desligamento sem login (assinado, sem expiração; só desliga). */
    public function unsubscribeToken(int $accountId, string $category): string
    {
        $payload = $accountId . '.' . $category;
        return rtrim(strtr(base64_encode($payload), '+/', '-_'), '=') . '.' . bin2hex(substr($this->secrets->mac('unsubscribe', $payload), 0, 16));
    }

    /** @return array{0:int,1:string}|null */
    public function readUnsubscribeToken(string $token): ?array
    {
        $parts = explode('.', $token);
        if (count($parts) !== 2) {
            return null;
        }
        $payload = (string) base64_decode(strtr($parts[0], '-_', '+/'), true);
        if (!preg_match('/^(\d+)\.([a-z]+)$/', $payload, $m)) {
            return null;
        }
        $expected = bin2hex(substr($this->secrets->mac('unsubscribe', $payload), 0, 16));
        if (!hash_equals($expected, $parts[1]) || ($m[2] !== 'all' && !isset(self::CATEGORIES[$m[2]]))) {
            return null;
        }
        return [(int) $m[1], $m[2]];
    }

    /**
     * Processa a fila de e-mails dos avisos. Retorna quantos foram enviados.
     * Avisos antigos demais não saem (nunca mandar algo atrasado e fora de contexto).
     */
    public function processEmails(int $limit = 50): int
    {
        $this->db->run("UPDATE notifications SET email_state = 'skipped' WHERE email_state = 'pending' AND created_at < UTC_TIMESTAMP(6) - INTERVAL " . self::MAX_AGE_HOURS . ' HOUR');
        $rows = $this->db->all(
            "SELECT n.*, a.email, a.status AS account_status, a.display_name FROM notifications n JOIN accounts a ON a.id = n.account_id
              WHERE n.email_state = 'pending' ORDER BY n.id LIMIT " . max(1, $limit),
        );
        $sent = 0;
        $failures = 0;
        foreach ($rows as $n) {
            $decision = $this->decide($n);
            if ($decision !== 'send') {
                $this->db->run('UPDATE notifications SET email_state = ? WHERE id = ?', [$decision, $n['id']]);
                continue;
            }
            $ok = $this->email->send('notice_' . $n['category'], 'notice:' . $n['id'], $this->message($n), (int) $n['account_id']);
            if ($ok) {
                $this->db->run("UPDATE notifications SET email_state = 'sent' WHERE id = ?", [$n['id']]);
                $sent++;
                $failures = 0;
                continue;
            }
            // Falha passageira continua na fila para a próxima passada, sem insistir para sempre.
            $tries = (int) $this->db->scalar('SELECT attempts FROM email_messages WHERE idempotency_key = ?', ['notice:' . $n['id']]);
            if ($tries >= self::MAX_ATTEMPTS) {
                $this->db->run("UPDATE notifications SET email_state = 'failed' WHERE id = ?", [$n['id']]);
            }
            if (++$failures >= self::STOP_AFTER_FAILURES) {
                break;
            }
        }
        return $sent;
    }

    /** @return 'send'|'skipped'|'digest' */
    public function decide(array $n): string
    {
        $accountId = (int) $n['account_id'];
        $cat = (string) $n['category'];
        if (($n['account_status'] ?? 'active') !== 'active' || !isset(self::CATEGORIES[$cat]) || $this->suppressed((string) ($n['email'] ?? ''))) {
            return 'skipped';
        }
        // Já leu na central: o e-mail só repetiria.
        if (($n['read_at'] ?? null) !== null) {
            return 'skipped';
        }
        if (self::sentDirectly($n)) {
            return 'skipped';
        }
        $settings = $this->settings($accountId);
        if ($cat === 'price') {
            // Preço: o canal é escolhido em cada acompanhamento.
            $channel = $this->db->scalar('SELECT channel FROM price_watches WHERE id = ? AND account_id = ?', [(int) $n['subject_id'], $accountId]);
            if ($channel !== 'email') {
                return 'skipped';
            }
        } elseif ($settings['emails_off'] || !$this->prefs($accountId)[$cat]['email']) {
            return 'skipped';
        }
        if (!$this->stillAllowed($n)) {
            return 'skipped';
        }
        return $settings['email_digest'] && $cat !== 'exchange' ? 'digest' : 'send';
    }

    /** Resposta a um pedido de entrada: GroupService já manda o e-mail na hora e grava o aviso sem chave. */
    public static function sentDirectly(array $n): bool
    {
        return (string) $n['category'] === 'group' && ($n['dedupe_key'] ?? null) === null;
    }

    /** Revalida a autorização no momento do envio (PRD 15.1, CA-57). */
    public function stillAllowed(array $n): bool
    {
        $a = (int) $n['account_id'];
        $id = $n['subject_id'] !== null ? (int) $n['subject_id'] : null;
        return match ((string) $n['subject_type']) {
            'reservation' => (bool) $this->db->scalar("SELECT 1 FROM reservations WHERE id = ? AND author_account_id = ?", [$id, $a]),
            'gift_pool' => (bool) $this->db->scalar("SELECT 1 FROM pool_members WHERE pool_id = ? AND account_id = ? AND status IN ('coordinator','invited','joined','withdrawn')", [$id, $a]),
            'exchange' => $this->exchangeAllowed($a, (int) $id),
            'question' => $this->questionAllowed($a, (int) $id),
            'idea' => (bool) $this->db->scalar(
                'SELECT 1 FROM ideas i WHERE i.id = ? AND (i.owner_account_id = ? OR EXISTS (SELECT 1 FROM idea_collaborators c WHERE c.idea_id = i.id AND c.account_id = ?))',
                [$id, $a, $a],
            ) && !$this->profiles->isOwnPersonal($a, (int) $this->db->scalar('SELECT recipient_profile_id FROM ideas WHERE id = ?', [$id])),
            'price_watch' => (bool) $this->db->scalar(
                'SELECT 1 FROM price_watches pw JOIN offers o ON o.id = pw.offer_id WHERE pw.id = ? AND pw.account_id = ? AND pw.active = 1', [$id, $a],
            ) && $this->priceAllowed($a, (int) $id),
            'group' => $id === null || $this->groups->role($a, $id) !== null,
            default => true,
        };
    }

    private function exchangeAllowed(int $accountId, int $exchangeId): bool
    {
        $x = $this->db->one("SELECT organizer_account_id, status FROM exchanges WHERE id = ?", [$exchangeId]);
        if ($x === null) {
            return false;
        }
        if ((int) $x['organizer_account_id'] === $accountId) {
            return true;
        }
        foreach ($this->db->all('SELECT profile_id FROM exchange_participants WHERE exchange_id = ?', [$exchangeId]) as $p) {
            if ($this->profiles->canManage($accountId, (int) $p['profile_id'])) {
                return true;
            }
        }
        return false;
    }

    private function questionAllowed(int $accountId, int $questionId): bool
    {
        $q = $this->db->one('SELECT profile_id, author_account_id FROM questions WHERE id = ?', [$questionId]);
        return $q !== null && ((int) $q['author_account_id'] === $accountId || $this->profiles->canManage($accountId, (int) $q['profile_id']));
    }

    private function priceAllowed(int $accountId, int $watchId): bool
    {
        $wish = (int) $this->db->scalar('SELECT o.wish_id FROM price_watches pw JOIN offers o ON o.id = pw.offer_id WHERE pw.id = ?', [$watchId]);
        return $this->wishes->canManageWish($accountId, $wish) || $this->wishes->canViewAsGiver($accountId, $wish);
    }

    private function suppressed(string $email): bool
    {
        return $email === '' || (bool) $this->db->scalar('SELECT 1 FROM email_suppressions WHERE email_hash = ?', [hash('sha256', mb_strtolower(trim($email)), true)]);
    }

    /** @return array{to:string,subject:string,text:string,headers:array<string,string>} */
    public function message(array $n): array
    {
        $cat = (string) $n['category'];
        $generic = in_array($cat, self::GENERIC, true);
        $subject = $generic ? 'Você tem uma atualização em A Lista' : (string) $n['title'];
        $open = $this->email->appUrl('/avisos/' . (int) $n['id']);
        if ($generic) {
            $content = (new EmailContent('Há uma novidade para você', 'Os detalhes só aparecem depois de entrar.'))
                ->paragraph('Olá! Há uma novidade para você em A Lista.')
                ->paragraph('Por cuidado com as surpresas, os detalhes só aparecem depois de entrar.');
        } else {
            $content = new EmailContent((string) $n['title'], $n['body'] ? mb_substr((string) $n['body'], 0, 120) : null);
            if ($n['body']) {
                $content->paragraph((string) $n['body']);
            }
        }
        $stop = $this->email->appUrl('/avisos/desligar/' . $this->unsubscribeToken((int) $n['account_id'], $cat));
        $content->button('Abrir o aviso', $open)
            ->footerNote('Você recebe este e-mail pelas suas preferências de avisos em A Lista.')
            ->footerLink('Não receber mais este tipo de e-mail', $stop)
            ->footerLink('Preferências', $this->email->appUrl('/avisos/preferencias'));
        return $this->email->compose((string) $n['email'], $subject, $content) + ['headers' => self::unsubscribeHeaders($stop)];
    }

    /** Botão "Cancelar inscrição" do próprio Gmail e afins (RFC 8058): um toque desliga, sem denúncia de spam. */
    private static function unsubscribeHeaders(string $url): array
    {
        return ['List-Unsubscribe' => '<' . $url . '>', 'List-Unsubscribe-Post' => 'List-Unsubscribe=One-Click'];
    }

    /** Resumo diário dos avisos marcados para resumo, no horário da conta. */
    public function sendDigests(?\DateTimeImmutable $nowUtc = null): int
    {
        $sent = 0;
        // O que a pessoa já leu, ou de quem pausou os e-mails, não entra no resumo.
        $this->db->run("UPDATE notifications n LEFT JOIN comm_settings s ON s.account_id = n.account_id SET n.email_state = 'skipped'
            WHERE n.email_state = 'digest' AND (n.read_at IS NOT NULL OR s.emails_off = 1)");
        $rows = $this->db->all(
            "SELECT n.account_id, COUNT(*) AS total, MAX(n.id) AS last_id, a.email, a.timezone, a.status FROM notifications n JOIN accounts a ON a.id = n.account_id
              WHERE n.email_state = 'digest' GROUP BY n.account_id, a.email, a.timezone, a.status",
        );
        foreach ($rows as $r) {
            $accountId = (int) $r['account_id'];
            $local = OccasionService::localToday((string) $r['timezone'], $nowUtc);
            if ($r['status'] !== 'active' || (int) $local->format('G') < $this->settings($accountId)['digest_hour']) {
                continue;
            }
            // Um resumo por dia: o que chegou depois do resumo de hoje espera o de amanhã.
            $key = 'digest:' . $accountId . ':' . $local->format('Y-m-d');
            if ($this->db->scalar("SELECT 1 FROM email_messages WHERE idempotency_key = ? AND status NOT IN ('pending','failed')", [$key])) {
                continue;
            }
            $stop = $this->email->appUrl('/avisos/desligar/' . $this->unsubscribeToken($accountId, 'all'));
            $cats = array_column($this->db->all("SELECT DISTINCT category FROM notifications WHERE account_id = ? AND email_state = 'digest' AND id <= ?", [$accountId, (int) $r['last_id']]), 'category');
            $labels = array_map(static fn ($c) => self::CATEGORIES[$c][0] ?? $c, $cats);
            $count = (int) $r['total'] . ((int) $r['total'] === 1 ? ' aviso novo' : ' avisos novos');
            $content = (new EmailContent('Seu resumo do dia', "Você tem $count em A Lista."))
                ->paragraph("Olá! Você tem $count em A Lista: " . implode(', ', $labels) . '.')
                ->button('Abrir avisos', $this->email->appUrl('/avisos'))
                ->footerNote('Você recebe este resumo pelas suas preferências de avisos em A Lista.')
                ->footerLink('Não receber mais e-mails de avisos', $stop)
                ->footerLink('Preferências', $this->email->appUrl('/avisos/preferencias'));
            $ok = $this->email->send('digest', $key, $this->email->compose((string) $r['email'], 'Seu resumo de A Lista', $content) + ['headers' => self::unsubscribeHeaders($stop)], $accountId);
            if ($ok) {
                $this->db->run("UPDATE notifications SET email_state = 'sent' WHERE account_id = ? AND email_state = 'digest' AND id <= ?", [$accountId, (int) $r['last_id']]);
                $sent++;
            }
        }
        return $sent;
    }

    /**
     * Webhook do Resend, já com assinatura verificada. Atualiza o status por provider_id e suprime
     * endereços com rejeição definitiva ou reclamação. Idempotente pelo svix-id.
     */
    public function handleWebhook(string $webhookId, array $event): void
    {
        $type = (string) ($event['type'] ?? '');
        $providerId = (string) ($event['data']['email_id'] ?? '');
        $fresh = $this->db->run('INSERT IGNORE INTO email_events (webhook_id, provider_id, type) VALUES (?, ?, ?)', [mb_substr($webhookId, 0, 100), $providerId ?: null, mb_substr($type, 0, 40)])->rowCount();
        if ($fresh === 0 || $providerId === '') {
            return;
        }
        $status = match ($type) {
            'email.delivered' => 'delivered',
            'email.bounced' => 'bounced',
            'email.complained' => 'complained',
            'email.failed' => 'failed',
            'email.suppressed' => 'suppressed',
            default => null,
        };
        if ($status === null) {
            return;
        }
        $this->db->run('UPDATE email_messages SET status = ?, last_error = ? WHERE provider_id = ?', [$status, in_array($status, ['bounced', 'failed', 'suppressed'], true) ? mb_substr($type, 0, 100) : null, $providerId]);
        $bounceType = (string) ($event['data']['bounce']['type'] ?? '');
        if ($status === 'complained' || ($status === 'bounced' && strcasecmp($bounceType, 'Permanent') === 0)) {
            $to = (string) $this->db->scalar('SELECT to_email FROM email_messages WHERE provider_id = ?', [$providerId]);
            if ($to !== '') {
                $this->db->run('INSERT IGNORE INTO email_suppressions (email_hash, reason) VALUES (?, ?)', [hash('sha256', mb_strtolower(trim($to)), true), $status]);
            }
        }
    }

    /**
     * Verificação de assinatura dos webhooks (Svix): HMAC-SHA256 de "id.timestamp.corpo" com o segredo whsec_.
     * Rejeita carimbo fora de 5 minutos.
     */
    public static function verifyWebhook(string $secret, string $id, string $timestamp, string $body, string $signatures, ?int $now = null): bool
    {
        if ($secret === '' || $id === '' || !ctype_digit($timestamp) || abs(($now ?? time()) - (int) $timestamp) > 300) {
            return false;
        }
        $key = base64_decode(str_starts_with($secret, 'whsec_') ? substr($secret, 6) : $secret, true);
        if ($key === false) {
            return false;
        }
        $expected = base64_encode(hash_hmac('sha256', $id . '.' . $timestamp . '.' . $body, $key, true));
        foreach (preg_split('/\s+/', trim($signatures)) ?: [] as $sig) {
            [$ver, $val] = array_pad(explode(',', $sig, 2), 2, '');
            if ($ver === 'v1' && hash_equals($expected, $val)) {
                return true;
            }
        }
        return false;
    }
}

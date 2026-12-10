<?php
declare(strict_types=1);

namespace App\Services;

use App\Core\Database;
use App\Core\HttpException;
use App\Core\Logger;
use App\Services\Push\WebPush;

/**
 * Notificações no aparelho (PRD 15.2; CA-71, CA-72). Adesão explícita por aparelho; o conteúdo é sempre genérico
 * (sem nome de presente, sorteado ou doador) e o clique abre um endereço interno que exige entrar.
 */
final class PushService
{
    /** Serviços de push aceitos (evita que o servidor faça POST para qualquer endereço). */
    private const array HOST_SUFFIXES = ['googleapis.com', 'mozilla.com', 'push.apple.com', 'notify.windows.com'];

    /** Push atrasado demais perde o sentido; a central continua com o aviso. */
    public const int MAX_AGE_HOURS = 24;

    private const array BODIES = [
        'reservation' => 'Há uma novidade sobre um presente que você vai dar.',
        'collective' => 'Há uma novidade num presente coletivo.',
        'exchange' => 'Há uma novidade no amigo-secreto.',
        'question' => 'Há uma novidade nas perguntas.',
        'occasion' => 'Tem data especial chegando.',
        'price' => 'Um preço que você acompanha mudou.',
        'group' => 'Há um pedido no seu grupo.',
    ];

    public function __construct(private Database $db, private CommunicationService $comm, private WebPush $push, private Logger $logger)
    {
    }

    public function enabled(): bool
    {
        return $this->push->configured();
    }

    public static function endpointAllowed(string $url): bool
    {
        $p = parse_url($url);
        if (($p['scheme'] ?? '') !== 'https' || !isset($p['host']) || isset($p['user']) || isset($p['port']) || strlen($url) > 1000) {
            return false;
        }
        $host = strtolower($p['host']);
        foreach (self::HOST_SUFFIXES as $s) {
            if ($host === $s || str_ends_with($host, '.' . $s)) {
                return true;
            }
        }
        return false;
    }

    /** Ativa o push neste aparelho. Se o aparelho estava com outra conta, passa a ser só desta (CA-72). */
    public function subscribe(int $accountId, ?int $sessionId, string $endpoint, string $p256dh, string $auth, ?string $label): void
    {
        if (!self::endpointAllowed($endpoint)) {
            throw new HttpException(422, 'Este navegador usa um serviço de notificação que não reconhecemos.');
        }
        $key = WebPush::b64d($p256dh);
        if (strlen($key) !== 65 || $key[0] !== "\x04" || strlen(WebPush::b64d($auth)) !== 16) {
            throw new HttpException(422, 'Não conseguimos ativar neste aparelho.');
        }
        $this->db->run(
            'INSERT INTO push_subscriptions (account_id, session_id, endpoint, endpoint_hash, p256dh, auth, label) VALUES (?, ?, ?, ?, ?, ?, ?)
             ON DUPLICATE KEY UPDATE account_id = VALUES(account_id), session_id = VALUES(session_id), endpoint = VALUES(endpoint),
               p256dh = VALUES(p256dh), auth = VALUES(auth), label = VALUES(label), failures = 0',
            [$accountId, $sessionId, $endpoint, hash('sha256', $endpoint, true), $p256dh, $auth, $label === null ? null : mb_substr($label, 0, 120)],
        );
    }

    public function isActive(int $accountId, string $endpoint): bool
    {
        return (bool) $this->db->scalar('SELECT 1 FROM push_subscriptions WHERE endpoint_hash = ? AND account_id = ?', [hash('sha256', $endpoint, true), $accountId]);
    }

    public function unsubscribe(int $accountId, string $endpoint): void
    {
        $this->db->run('DELETE FROM push_subscriptions WHERE endpoint_hash = ? AND account_id = ?', [hash('sha256', $endpoint, true), $accountId]);
    }

    public function removeDevice(int $accountId, int $id): void
    {
        $this->db->run('DELETE FROM push_subscriptions WHERE id = ? AND account_id = ?', [$id, $accountId]);
    }

    /** Envia os avisos pendentes. Retorna quantos avisos chegaram a pelo menos um aparelho. */
    public function processPending(int $limit = 100): int
    {
        $this->db->run("UPDATE notifications SET push_state = 'skipped' WHERE push_state = 'pending' AND created_at < UTC_TIMESTAMP(6) - INTERVAL " . self::MAX_AGE_HOURS . ' HOUR');
        if (!$this->enabled()) {
            $this->db->run("UPDATE notifications SET push_state = 'skipped' WHERE push_state = 'pending'");
            return 0;
        }
        $rows = $this->db->all(
            "SELECT n.*, a.status AS account_status FROM notifications n JOIN accounts a ON a.id = n.account_id
              WHERE n.push_state = 'pending' ORDER BY n.id LIMIT " . max(1, $limit),
        );
        $sent = 0;
        foreach ($rows as $n) {
            $devices = $this->allowed($n) ? $this->db->all('SELECT id, endpoint, p256dh, auth FROM push_subscriptions WHERE account_id = ?', [(int) $n['account_id']]) : [];
            $ok = false;
            foreach ($devices as $d) {
                $ok = $this->deliver($d, $this->payload($n)) || $ok;
            }
            $this->db->run('UPDATE notifications SET push_state = ? WHERE id = ?', [$ok ? 'sent' : 'skipped', $n['id']]);
            $sent += $ok ? 1 : 0;
        }
        return $sent;
    }

    private function allowed(array $n): bool
    {
        $cat = (string) $n['category'];
        if (($n['account_status'] ?? 'active') !== 'active' || !isset(CommunicationService::CATEGORIES[$cat])) {
            return false;
        }
        if (!$this->comm->prefs((int) $n['account_id'])[$cat]['push']) {
            return false;
        }
        if ($cat === 'group' && !str_starts_with((string) $n['dedupe_key'], 'join-request:')) {
            return false;
        }
        return $this->comm->stillAllowed($n);
    }

    /** Conteúdo genérico: nada de presente, pessoa ou valor; o destino exige autenticação. */
    public function payload(array $n): string
    {
        return (string) json_encode([
            'title' => 'A Lista',
            'body' => self::BODIES[(string) $n['category']] ?? 'Você tem um aviso em A Lista.',
            'url' => '/avisos/' . (int) $n['id'],
            'tag' => 'aviso-' . (int) $n['id'],
        ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    }

    private function deliver(array $d, string $payload): bool
    {
        try {
            $status = $this->push->send((string) $d['endpoint'], (string) $d['p256dh'], (string) $d['auth'], $payload, self::MAX_AGE_HOURS * 3600);
        } catch (\Throwable $e) {
            $this->logger->warning('Push falhou', ['type' => $e::class]);
            $status = 0;
        }
        if ($status >= 200 && $status < 300) {
            $this->db->run('UPDATE push_subscriptions SET failures = 0, last_ok_at = UTC_TIMESTAMP(6) WHERE id = ?', [$d['id']]);
            return true;
        }
        if (in_array($status, [404, 410], true)) {
            $this->db->run('DELETE FROM push_subscriptions WHERE id = ?', [$d['id']]);
        } else {
            $this->db->run('UPDATE push_subscriptions SET failures = failures + 1 WHERE id = ?', [$d['id']]);
            $this->db->run('DELETE FROM push_subscriptions WHERE id = ? AND failures >= 10', [$d['id']]);
        }
        return false;
    }
}

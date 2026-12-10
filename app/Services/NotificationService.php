<?php
declare(strict_types=1);

namespace App\Services;

use App\Core\Database;

/**
 * Central de avisos (PRD 15.2). Cada aviso é privado da conta destinatária e deduplicado
 * por chave. Avisos que tocam surpresas usam título genérico; o detalhe só aparece depois
 * de autenticar, no destino do link, que revalida a permissão.
 * E-mail e push são enfileirados pela E6 a partir daqui (CommunicationService).
 */
class NotificationService
{
    /** @var list<callable(int,array):void> ouvintes (fila de e-mail/push) */
    private array $listeners = [];

    public function __construct(private Database $db)
    {
    }

    public function listen(callable $fn): void
    {
        $this->listeners[] = $fn;
    }

    public function notify(int $accountId, string $category, string $title, ?string $body = null, ?string $link = null, ?string $dedupeKey = null, ?string $subjectType = null, ?int $subjectId = null): ?int
    {
        if ($link !== null && !str_starts_with($link, '/')) {
            $link = null; // só caminhos internos
        }
        $this->db->run(
            'INSERT IGNORE INTO notifications (account_id, category, title, body, link, subject_type, subject_id, dedupe_key) VALUES (?, ?, ?, ?, ?, ?, ?, ?)',
            [$accountId, $category, mb_substr($title, 0, 160), $body !== null ? mb_substr($body, 0, 600) : null, $link, $subjectType, $subjectId, $dedupeKey],
        );
        $id = (int) $this->db->pdo()->lastInsertId();
        if ($id === 0) {
            return null; // já existia: deduplicado
        }
        $n = ['id' => $id, 'category' => $category, 'title' => $title, 'body' => $body, 'link' => $link, 'dedupe_key' => $dedupeKey];
        foreach ($this->listeners as $fn) {
            $fn($accountId, $n);
        }
        return $id;
    }

    /** @return list<array> */
    public function inbox(int $accountId, int $limit = 50, int $offset = 0): array
    {
        return $this->db->all(
            'SELECT id, category, title, body, link, read_at, created_at FROM notifications WHERE account_id = ? ORDER BY created_at DESC, id DESC LIMIT ? OFFSET ?',
            [$accountId, $limit, $offset],
        );
    }

    public function unreadCount(int $accountId): int
    {
        return (int) $this->db->scalar('SELECT COUNT(*) FROM notifications WHERE account_id = ? AND read_at IS NULL', [$accountId]);
    }

    public function markRead(int $accountId, ?int $id = null): void
    {
        if ($id === null) {
            $this->db->run('UPDATE notifications SET read_at = UTC_TIMESTAMP(6) WHERE account_id = ? AND read_at IS NULL', [$accountId]);
        } else {
            $this->db->run('UPDATE notifications SET read_at = COALESCE(read_at, UTC_TIMESTAMP(6)) WHERE account_id = ? AND id = ?', [$accountId, $id]);
        }
    }

    public function find(int $accountId, int $id): ?array
    {
        return $this->db->one('SELECT * FROM notifications WHERE account_id = ? AND id = ?', [$accountId, $id]);
    }
}

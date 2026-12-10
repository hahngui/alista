<?php
declare(strict_types=1);

namespace App\Services;

use App\Core\Database;

/** Registro de eventos sensíveis (responsáveis, papéis, encerramentos). Sem conteúdo privado (PRD 20.2). */
final class Audit
{
    public function __construct(private Database $db)
    {
    }

    /** @param array<string,scalar|null> $meta */
    public function log(?int $actor, string $action, string $subjectType, ?int $subjectId, array $meta = []): void
    {
        $this->db->run(
            'INSERT INTO audit_events (actor_account_id, action, subject_type, subject_id, meta) VALUES (?, ?, ?, ?, ?)',
            [$actor, $action, $subjectType, $subjectId, $meta === [] ? null : json_encode($meta, JSON_UNESCAPED_UNICODE)],
        );
    }
}

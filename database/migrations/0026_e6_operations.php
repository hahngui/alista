<?php
// E6, operação: batimento do worker (painel) e registro de exclusões de conta,
// para reaplicar exclusões antes de reabrir um ambiente restaurado de backup (PRD 20.3).
return [
    <<<'SQL'
    CREATE TABLE worker_heartbeat (
        name        VARCHAR(40) NOT NULL PRIMARY KEY,
        last_run_at DATETIME(6) NOT NULL,
        result      VARCHAR(1000) NULL COMMENT 'Contagens por tarefa, sem conteúdo'
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
    SQL,
    <<<'SQL'
    CREATE TABLE account_deletions (
        account_id   BIGINT UNSIGNED NOT NULL PRIMARY KEY COMMENT 'Sem FK: sobrevive para reaplicar após restauração',
        requested_at DATETIME(6) NOT NULL DEFAULT CURRENT_TIMESTAMP(6),
        completed_at DATETIME(6) NULL
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci COMMENT='Exclusões a reaplicar depois de restaurar backup'
    SQL,
];

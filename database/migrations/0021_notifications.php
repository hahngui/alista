<?php
// PRD 15 e 15.2: central de avisos privada. Conteúdo genérico desde a origem quando o
// aviso pode estragar uma surpresa; o link sempre exige autenticação e revalida permissão.
return [
    <<<'SQL'
    CREATE TABLE notifications (
        id           BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
        account_id   BIGINT UNSIGNED NOT NULL,
        category     ENUM('security','group','reservation','collective','exchange','question','occasion','price','account','system') NOT NULL,
        title        VARCHAR(160) NOT NULL,
        body         VARCHAR(600) NULL,
        link         VARCHAR(300) NULL COMMENT 'Caminho interno; nunca URL externa',
        subject_type VARCHAR(40) NULL,
        subject_id   BIGINT UNSIGNED NULL,
        dedupe_key   VARCHAR(160) NULL,
        read_at      DATETIME(6) NULL,
        created_at   DATETIME(6) NOT NULL DEFAULT CURRENT_TIMESTAMP(6),
        UNIQUE KEY uq_notifications_dedupe (account_id, dedupe_key),
        KEY ix_notifications_inbox (account_id, read_at, created_at),
        CONSTRAINT fk_notifications_account FOREIGN KEY (account_id) REFERENCES accounts (id)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
    SQL,
];

<?php
// PRD 19.1, domínio Operação.
return [
    <<<'SQL'
    CREATE TABLE idempotency_keys (
        id            BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
        account_id    BIGINT UNSIGNED NOT NULL,
        scope         VARCHAR(60) NOT NULL,
        key_hash      BINARY(32) NOT NULL,
        status        ENUM('processing','done') NOT NULL DEFAULT 'processing',
        response_code SMALLINT UNSIGNED NULL,
        response_body MEDIUMTEXT NULL,
        created_at    DATETIME(6) NOT NULL DEFAULT CURRENT_TIMESTAMP(6),
        UNIQUE KEY uq_idempotency (account_id, scope, key_hash),
        KEY ix_idempotency_created (created_at)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
    SQL,
    <<<'SQL'
    CREATE TABLE jobs (
        id           BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
        queue        VARCHAR(40) NOT NULL,
        payload      LONGTEXT NOT NULL CHECK (JSON_VALID(payload)),
        status       ENUM('pending','running','done','failed') NOT NULL DEFAULT 'pending',
        attempts     SMALLINT UNSIGNED NOT NULL DEFAULT 0,
        available_at DATETIME(6) NOT NULL DEFAULT CURRENT_TIMESTAMP(6),
        locked_at    DATETIME(6) NULL,
        locked_by    VARCHAR(64) NULL,
        last_error   VARCHAR(1000) NULL,
        created_at   DATETIME(6) NOT NULL DEFAULT CURRENT_TIMESTAMP(6),
        finished_at  DATETIME(6) NULL,
        KEY ix_jobs_pick (queue, status, available_at)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
    SQL,
    <<<'SQL'
    CREATE TABLE audit_events (
        id               BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
        actor_account_id BIGINT UNSIGNED NULL,
        action           VARCHAR(60) NOT NULL,
        subject_type     VARCHAR(40) NOT NULL,
        subject_id       BIGINT UNSIGNED NULL,
        meta             LONGTEXT NULL CHECK (meta IS NULL OR JSON_VALID(meta)),
        created_at       DATETIME(6) NOT NULL DEFAULT CURRENT_TIMESTAMP(6),
        KEY ix_audit_subject (subject_type, subject_id),
        KEY ix_audit_created (created_at)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci COMMENT='Sem conteúdo privado completo (PRD 20.2)'
    SQL,
];

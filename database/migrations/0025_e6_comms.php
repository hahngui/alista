<?php
// E6, comunicação: fila de e-mail a partir da central de avisos, preferências por categoria e canal,
// resumo diário, assinaturas de push e eventos de webhook do Resend (PRD 15).
return [
    <<<'SQL'
    ALTER TABLE notifications
      ADD COLUMN email_state ENUM('pending','sent','skipped','digest','failed') NOT NULL DEFAULT 'pending' AFTER dedupe_key,
      ADD COLUMN push_state ENUM('pending','sent','skipped') NOT NULL DEFAULT 'pending' AFTER email_state,
      ADD KEY ix_notifications_email (email_state, created_at),
      ADD KEY ix_notifications_push (push_state, created_at)
    SQL,
    <<<'SQL'
    CREATE TABLE notification_prefs (
        account_id BIGINT UNSIGNED NOT NULL,
        category   VARCHAR(20) NOT NULL,
        email      TINYINT(1) NOT NULL DEFAULT 1,
        push       TINYINT(1) NOT NULL DEFAULT 1,
        PRIMARY KEY (account_id, category),
        CONSTRAINT fk_np_account FOREIGN KEY (account_id) REFERENCES accounts (id)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci COMMENT='Preferência por categoria e canal'
    SQL,
    <<<'SQL'
    CREATE TABLE comm_settings (
        account_id   BIGINT UNSIGNED NOT NULL PRIMARY KEY,
        email_digest TINYINT(1) NOT NULL DEFAULT 0 COMMENT '1 = avisos opcionais num resumo diário',
        digest_hour  TINYINT UNSIGNED NOT NULL DEFAULT 19,
        emails_off   TINYINT(1) NOT NULL DEFAULT 0 COMMENT 'Desliga todos os opcionais; segurança continua',
        updated_at   DATETIME(6) NOT NULL DEFAULT CURRENT_TIMESTAMP(6) ON UPDATE CURRENT_TIMESTAMP(6),
        CONSTRAINT fk_cs_account FOREIGN KEY (account_id) REFERENCES accounts (id)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
    SQL,
    <<<'SQL'
    CREATE TABLE push_subscriptions (
        id            BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
        account_id    BIGINT UNSIGNED NOT NULL,
        endpoint      VARCHAR(1000) NOT NULL,
        endpoint_hash BINARY(32) NOT NULL,
        p256dh        VARCHAR(200) NOT NULL,
        auth          VARCHAR(100) NOT NULL,
        label         VARCHAR(120) NULL,
        failures      SMALLINT UNSIGNED NOT NULL DEFAULT 0,
        created_at    DATETIME(6) NOT NULL DEFAULT CURRENT_TIMESTAMP(6),
        last_ok_at    DATETIME(6) NULL,
        UNIQUE KEY uq_push_endpoint (endpoint_hash),
        KEY ix_push_account (account_id),
        CONSTRAINT fk_push_account FOREIGN KEY (account_id) REFERENCES accounts (id)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci COMMENT='Web Push por aparelho, com adesão explícita'
    SQL,
    <<<'SQL'
    CREATE TABLE email_events (
        id           BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
        webhook_id   VARCHAR(100) NOT NULL COMMENT 'svix-id, para não processar duas vezes',
        provider_id  VARCHAR(100) NULL,
        type         VARCHAR(40) NOT NULL,
        received_at  DATETIME(6) NOT NULL DEFAULT CURRENT_TIMESTAMP(6),
        UNIQUE KEY uq_email_events (webhook_id),
        KEY ix_email_events_provider (provider_id)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
    SQL,
    <<<'SQL'
    CREATE TABLE email_suppressions (
        email_hash  BINARY(32) NOT NULL PRIMARY KEY,
        reason      ENUM('bounced','complained') NOT NULL,
        created_at  DATETIME(6) NOT NULL DEFAULT CURRENT_TIMESTAMP(6)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci COMMENT='Endereços que rejeitaram ou reclamaram; só opcionais são suprimidos'
    SQL,
];

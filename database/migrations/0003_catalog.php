<?php
// PRD 7, 8.1 e 8.2. content_updated_at é do conteúdo do desejo e nunca muda por
// causa de reserva (PRD 19.1); não existe updated_at automático nesta tabela.
return [
    <<<'SQL'
    CREATE TABLE wishes (
        id                 BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
        profile_id         BIGINT UNSIGNED NOT NULL COMMENT 'Destinatário',
        author_account_id  BIGINT UNSIGNED NOT NULL COMMENT 'Quem cadastrou (titular ou responsável)',
        type               ENUM('product','idea','experience','goal') NOT NULL DEFAULT 'product',
        status             ENUM('draft','active','received','archived') NOT NULL DEFAULT 'draft',
        title              VARCHAR(120) NOT NULL,
        description        TEXT NULL,
        category           VARCHAR(60) NULL,
        quantity_requested SMALLINT UNSIGNED NOT NULL DEFAULT 1,
        quantity_received  SMALLINT UNSIGNED NOT NULL DEFAULT 0,
        variant_size       VARCHAR(120) NULL,
        variant_color      VARCHAR(120) NULL,
        variant_model      VARCHAR(120) NULL,
        alternatives       ENUM('unanswered','exact','similar') NOT NULL DEFAULT 'unanswered',
        is_favorite        TINYINT(1) NOT NULL DEFAULT 0,
        sort_position      INT NULL,
        created_at         DATETIME(6) NOT NULL DEFAULT CURRENT_TIMESTAMP(6),
        content_updated_at DATETIME(6) NOT NULL DEFAULT CURRENT_TIMESTAMP(6),
        archived_at        DATETIME(6) NULL,
        KEY ix_wishes_profile (profile_id, status),
        CONSTRAINT fk_wishes_profile FOREIGN KEY (profile_id) REFERENCES profiles (id),
        CONSTRAINT fk_wishes_author FOREIGN KEY (author_account_id) REFERENCES accounts (id),
        CONSTRAINT ck_wishes_qty CHECK (quantity_requested BETWEEN 1 AND 99 AND quantity_received <= quantity_requested),
        CONSTRAINT ck_wishes_title CHECK (CHAR_LENGTH(title) BETWEEN 2 AND 120),
        CONSTRAINT ck_wishes_desc CHECK (description IS NULL OR CHAR_LENGTH(description) <= 1500)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
    SQL,
    <<<'SQL'
    CREATE TABLE wish_units (
        id                BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
        wish_id           BIGINT UNSIGNED NOT NULL,
        seq               SMALLINT UNSIGNED NOT NULL,
        status            ENUM('active','received','withdrawn') NOT NULL DEFAULT 'active',
        created_at        DATETIME(6) NOT NULL DEFAULT CURRENT_TIMESTAMP(6),
        status_changed_at DATETIME(6) NULL,
        UNIQUE KEY uq_wish_units_seq (wish_id, seq),
        KEY ix_wish_units_status (wish_id, status),
        CONSTRAINT fk_wish_units_wish FOREIGN KEY (wish_id) REFERENCES wishes (id)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
    SQL,
    <<<'SQL'
    CREATE TABLE wish_shares (
        wish_id    BIGINT UNSIGNED NOT NULL,
        group_id   BIGINT UNSIGNED NOT NULL,
        shared_by  BIGINT UNSIGNED NOT NULL,
        created_at DATETIME(6) NOT NULL DEFAULT CURRENT_TIMESTAMP(6),
        PRIMARY KEY (wish_id, group_id),
        KEY ix_wish_shares_group (group_id),
        CONSTRAINT fk_wish_shares_wish FOREIGN KEY (wish_id) REFERENCES wishes (id),
        CONSTRAINT fk_wish_shares_group FOREIGN KEY (group_id) REFERENCES family_groups (id),
        CONSTRAINT fk_wish_shares_by FOREIGN KEY (shared_by) REFERENCES accounts (id)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
    SQL,
];

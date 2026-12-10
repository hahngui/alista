<?php
// E2 — PRD 5, 7 e 19.1: mídia, lojas, ofertas, importação, evidências e uso de provedores.
// Campos manuais, observados e inferidos ficam separados (PRD 19.1).
return [
    <<<'SQL'
    ALTER TABLE wishes
      ADD COLUMN manual_price_cents BIGINT UNSIGNED NULL COMMENT 'Valor confirmado pelo usuário, separado do preço observado na loja',
      ADD COLUMN manual_currency CHAR(3) NULL,
      ADD COLUMN main_media_id BIGINT UNSIGNED NULL,
      ADD COLUMN source_url VARCHAR(2048) NULL,
      ADD COLUMN source_url_hash BINARY(32) NULL,
      ADD COLUMN variant_sku VARCHAR(120) NULL,
      ADD COLUMN user_edited_fields VARCHAR(400) NULL COMMENT 'Lista separada por vírgula; o enriquecimento tardio não sobrescreve',
      ADD COLUMN draft_version INT UNSIGNED NOT NULL DEFAULT 1,
      ADD COLUMN copied_from_wish_id BIGINT UNSIGNED NULL COMMENT 'Quero de novo / copiar: só conteúdo, nunca reservas',
      ADD COLUMN received_at DATETIME(6) NULL,
      ADD KEY ix_wishes_source (profile_id, source_url_hash),
      ADD CONSTRAINT ck_wishes_currency CHECK (manual_currency IS NULL OR manual_currency REGEXP '^[A-Z]{3}$')
    SQL,
    <<<'SQL'
    CREATE TABLE media (
        id               BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
        owner_account_id BIGINT UNSIGNED NOT NULL COMMENT 'Quem enviou ou importou',
        wish_id          BIGINT UNSIGNED NULL,
        role             ENUM('main','gallery','import','avatar') NOT NULL DEFAULT 'gallery',
        position         TINYINT UNSIGNED NOT NULL DEFAULT 0,
        storage_key      VARCHAR(120) NOT NULL COMMENT 'Caminho relativo dentro de paths.private/media',
        mime             ENUM('image/jpeg','image/png','image/webp') NOT NULL,
        width            SMALLINT UNSIGNED NOT NULL,
        height           SMALLINT UNSIGNED NOT NULL,
        bytes            INT UNSIGNED NOT NULL,
        sha256           BINARY(32) NOT NULL,
        source_url       VARCHAR(2048) NULL,
        created_at       DATETIME(6) NOT NULL DEFAULT CURRENT_TIMESTAMP(6),
        deleted_at       DATETIME(6) NULL,
        UNIQUE KEY uq_media_key (storage_key),
        KEY ix_media_wish (wish_id, role, position),
        KEY ix_media_owner (owner_account_id),
        CONSTRAINT fk_media_owner FOREIGN KEY (owner_account_id) REFERENCES accounts (id),
        CONSTRAINT fk_media_wish FOREIGN KEY (wish_id) REFERENCES wishes (id)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci COMMENT='Imagens privadas, servidas por rota autorizada (PRD 20.2)'
    SQL,
    <<<'SQL'
    CREATE TABLE merchants (
        id             BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
        domain         VARCHAR(253) NOT NULL,
        name           VARCHAR(120) NULL,
        is_marketplace TINYINT(1) NOT NULL DEFAULT 0,
        created_at     DATETIME(6) NOT NULL DEFAULT CURRENT_TIMESTAMP(6),
        UNIQUE KEY uq_merchants_domain (domain)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
    SQL,
    <<<'SQL'
    CREATE TABLE offers (
        id                BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
        wish_id           BIGINT UNSIGNED NOT NULL,
        merchant_id       BIGINT UNSIGNED NULL,
        seller_name       VARCHAR(120) NULL COMMENT 'Vendedor dentro de marketplace, quando há evidência',
        url               VARCHAR(2048) NOT NULL,
        url_hash          BINARY(32) NOT NULL,
        variant_label     VARCHAR(200) NULL,
        variant_sku       VARCHAR(120) NULL,
        price_cents       BIGINT UNSIGNED NULL COMMENT 'NULL = sem preço (diferente de zero)',
        currency          CHAR(3) NULL,
        price_kind        ENUM('exact','from','range','unknown','to_check') NOT NULL DEFAULT 'unknown',
        price_condition   ENUM('regular','pix','installments','coupon','subscription','other') NOT NULL DEFAULT 'regular',
        list_price_cents  BIGINT UNSIGNED NULL COMMENT 'Preço antigo riscado',
        price_max_cents   BIGINT UNSIGNED NULL COMMENT 'Teto em faixa de preços',
        installments      VARCHAR(80) NULL COMMENT 'Texto da condição (ex.: 10x de R$ 39,90); nunca usado como total',
        availability      ENUM('in_stock','out_of_stock','preorder','unknown') NOT NULL DEFAULT 'unknown',
        source            ENUM('import','manual','search') NOT NULL DEFAULT 'import',
        is_primary        TINYINT(1) NOT NULL DEFAULT 0,
        to_confirm        TINYINT(1) NOT NULL DEFAULT 0 COMMENT 'Opção de pesquisa ainda não validada',
        observed_at       DATETIME(6) NULL,
        stale_since       DATETIME(6) NULL,
        created_at        DATETIME(6) NOT NULL DEFAULT CURRENT_TIMESTAMP(6),
        KEY ix_offers_wish (wish_id),
        KEY ix_offers_url (url_hash),
        CONSTRAINT fk_offers_wish FOREIGN KEY (wish_id) REFERENCES wishes (id),
        CONSTRAINT fk_offers_merchant FOREIGN KEY (merchant_id) REFERENCES merchants (id),
        CONSTRAINT ck_offers_currency CHECK (currency IS NULL OR currency REGEXP '^[A-Z]{3}$')
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
    SQL,
    <<<'SQL'
    CREATE TABLE offer_observations (
        id           BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
        url_hash     BINARY(32) NOT NULL COMMENT 'Coleta pública compartilhada entre acompanhamentos (PRD 14)',
        variant_key  VARCHAR(160) NOT NULL DEFAULT '',
        observed_at  DATETIME(6) NOT NULL DEFAULT CURRENT_TIMESTAMP(6),
        ok           TINYINT(1) NOT NULL,
        price_cents  BIGINT UNSIGNED NULL,
        currency     CHAR(3) NULL,
        price_kind   ENUM('exact','from','range','unknown','to_check') NOT NULL DEFAULT 'unknown',
        price_condition ENUM('regular','pix','installments','coupon','subscription','other') NOT NULL DEFAULT 'regular',
        availability ENUM('in_stock','out_of_stock','preorder','unknown') NOT NULL DEFAULT 'unknown',
        error_code   VARCHAR(40) NULL,
        KEY ix_obs_url (url_hash, variant_key, observed_at)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
    SQL,
    <<<'SQL'
    CREATE TABLE import_batches (
        id          BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
        account_id  BIGINT UNSIGNED NOT NULL,
        profile_id  BIGINT UNSIGNED NOT NULL,
        created_at  DATETIME(6) NOT NULL DEFAULT CURRENT_TIMESTAMP(6),
        CONSTRAINT fk_ib_account FOREIGN KEY (account_id) REFERENCES accounts (id),
        CONSTRAINT fk_ib_profile FOREIGN KEY (profile_id) REFERENCES profiles (id)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
    SQL,
    <<<'SQL'
    CREATE TABLE import_jobs (
        id              BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
        account_id      BIGINT UNSIGNED NOT NULL COMMENT 'Autor; registros privados do autor (PRD 19.1)',
        profile_id      BIGINT UNSIGNED NOT NULL,
        batch_id        BIGINT UNSIGNED NULL,
        idem_hash       BINARY(32) NOT NULL,
        source          ENUM('url','image','text') NOT NULL,
        input_url       VARCHAR(2048) NULL,
        url_hash        BINARY(32) NULL,
        media_id        BIGINT UNSIGNED NULL,
        wish_id         BIGINT UNSIGNED NULL COMMENT 'Rascunho criado pela importação',
        status          ENUM('pending','fetching','enriching','partial','multiple','done','blocked','failed','cancelled') NOT NULL DEFAULT 'pending',
        version         INT UNSIGNED NOT NULL DEFAULT 1 COMMENT 'Trocar link ou cancelar invalida respostas antigas',
        error_code      VARCHAR(40) NULL,
        extract_method  VARCHAR(40) NULL,
        ai_provider     VARCHAR(20) NULL,
        created_at      DATETIME(6) NOT NULL DEFAULT CURRENT_TIMESTAMP(6),
        updated_at      DATETIME(6) NOT NULL DEFAULT CURRENT_TIMESTAMP(6) ON UPDATE CURRENT_TIMESTAMP(6),
        finished_at     DATETIME(6) NULL,
        UNIQUE KEY uq_import_idem (account_id, idem_hash),
        KEY ix_import_account (account_id, created_at),
        KEY ix_import_batch (batch_id),
        CONSTRAINT fk_ij_account FOREIGN KEY (account_id) REFERENCES accounts (id),
        CONSTRAINT fk_ij_profile FOREIGN KEY (profile_id) REFERENCES profiles (id),
        CONSTRAINT fk_ij_batch FOREIGN KEY (batch_id) REFERENCES import_batches (id),
        CONSTRAINT fk_ij_wish FOREIGN KEY (wish_id) REFERENCES wishes (id),
        CONSTRAINT fk_ij_media FOREIGN KEY (media_id) REFERENCES media (id)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
    SQL,
    <<<'SQL'
    CREATE TABLE import_candidates (
        id         BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
        job_id     BIGINT UNSIGNED NOT NULL,
        position   TINYINT UNSIGNED NOT NULL,
        data       LONGTEXT NOT NULL CHECK (JSON_VALID(data)),
        chosen     TINYINT(1) NOT NULL DEFAULT 0,
        UNIQUE KEY uq_candidate_pos (job_id, position),
        CONSTRAINT fk_ic_job FOREIGN KEY (job_id) REFERENCES import_jobs (id)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
    SQL,
    <<<'SQL'
    CREATE TABLE field_evidence (
        id         BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
        job_id     BIGINT UNSIGNED NOT NULL,
        wish_id    BIGINT UNSIGNED NULL,
        field      VARCHAR(40) NOT NULL,
        value      VARCHAR(2048) NULL,
        method     ENUM('jsonld','microdata','opengraph','meta','html','ai','image_ai','url','user') NOT NULL,
        evidence   VARCHAR(500) NULL COMMENT 'Trecho curto de origem',
        created_at DATETIME(6) NOT NULL DEFAULT CURRENT_TIMESTAMP(6),
        KEY ix_fe_job (job_id),
        KEY ix_fe_wish (wish_id, field),
        CONSTRAINT fk_fe_job FOREIGN KEY (job_id) REFERENCES import_jobs (id),
        CONSTRAINT fk_fe_wish FOREIGN KEY (wish_id) REFERENCES wishes (id)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
    SQL,
    <<<'SQL'
    CREATE TABLE page_cache (
        url_hash    BINARY(32) NOT NULL PRIMARY KEY,
        url         VARCHAR(2048) NOT NULL,
        status      SMALLINT UNSIGNED NOT NULL,
        result      LONGTEXT NULL CHECK (result IS NULL OR JSON_VALID(result)),
        fetched_at  DATETIME(6) NOT NULL DEFAULT CURRENT_TIMESTAMP(6),
        expires_at  DATETIME(6) NOT NULL,
        KEY ix_page_cache_exp (expires_at)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci COMMENT='Só dados públicos extraídos, sem usuário (PRD 6.4)'
    SQL,
    <<<'SQL'
    CREATE TABLE provider_usage (
        id            BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
        provider      VARCHAR(20) NOT NULL,
        operation     VARCHAR(40) NOT NULL,
        account_id    BIGINT UNSIGNED NULL,
        model         VARCHAR(80) NULL,
        ok            TINYINT(1) NOT NULL,
        error_code    VARCHAR(40) NULL,
        input_tokens  INT UNSIGNED NOT NULL DEFAULT 0,
        output_tokens INT UNSIGNED NOT NULL DEFAULT 0,
        cost_micros   BIGINT UNSIGNED NOT NULL DEFAULT 0 COMMENT 'Custo estimado em milionésimos de dólar',
        duration_ms   INT UNSIGNED NOT NULL DEFAULT 0,
        created_at    DATETIME(6) NOT NULL DEFAULT CURRENT_TIMESTAMP(6),
        KEY ix_usage_created (created_at, provider),
        KEY ix_usage_account (account_id, created_at)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci COMMENT='Consumo e disponibilidade sem conteúdo familiar (PRD 6.4)'
    SQL,
];

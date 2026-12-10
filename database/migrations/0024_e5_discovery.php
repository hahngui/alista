<?php
// E5, descoberta e preços: acompanhamento de preços (PRD 14) e pesquisa de opções (PRD 6.3).
// Coletas públicas ficam em offer_observations (por URL e variante), compartilhadas sem identidade.
// O acompanhamento é privado da conta e nunca altera a oferta, o desejo, reservas ou coletivos.
return [
    <<<'SQL'
    CREATE TABLE price_watches (
        id              BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
        account_id      BIGINT UNSIGNED NOT NULL,
        offer_id        BIGINT UNSIGNED NOT NULL,
        mode            ENUM('target','drop','restock') NOT NULL,
        target_cents    BIGINT UNSIGNED NULL,
        drop_percent    TINYINT UNSIGNED NULL,
        baseline_cents  BIGINT UNSIGNED NULL COMMENT 'Preço de referência no momento de criar (queda percentual)',
        currency        CHAR(3) NULL COMMENT 'Moeda preservada: nunca compara moedas diferentes',
        price_condition ENUM('regular','pix','installments','coupon','subscription','other') NOT NULL DEFAULT 'regular',
        channel         ENUM('app','email') NOT NULL DEFAULT 'app',
        active          TINYINT(1) NOT NULL DEFAULT 1,
        last_alert_key  VARCHAR(80) NULL,
        last_alert_at   DATETIME(6) NULL,
        created_at      DATETIME(6) NOT NULL DEFAULT CURRENT_TIMESTAMP(6),
        updated_at      DATETIME(6) NOT NULL DEFAULT CURRENT_TIMESTAMP(6) ON UPDATE CURRENT_TIMESTAMP(6),
        UNIQUE KEY uq_watch (account_id, offer_id),
        KEY ix_watch_offer (offer_id, active),
        CONSTRAINT fk_watch_account FOREIGN KEY (account_id) REFERENCES accounts (id),
        CONSTRAINT fk_watch_offer FOREIGN KEY (offer_id) REFERENCES offers (id),
        CONSTRAINT ck_watch_drop CHECK (drop_percent IS NULL OR drop_percent BETWEEN 1 AND 90)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci COMMENT='Acompanhamento privado de preço (PRD 14)'
    SQL,
    <<<'SQL'
    CREATE TABLE offer_checks (
        url_hash      BINARY(32) NOT NULL,
        variant_key   VARCHAR(160) NOT NULL DEFAULT '',
        url           VARCHAR(2048) NOT NULL,
        next_check_at DATETIME(6) NOT NULL DEFAULT CURRENT_TIMESTAMP(6),
        last_ok_at    DATETIME(6) NULL,
        failures      SMALLINT UNSIGNED NOT NULL DEFAULT 0,
        PRIMARY KEY (url_hash, variant_key),
        KEY ix_checks_due (next_check_at)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci COMMENT='Agenda de consultas por URL e variante'
    SQL,
    <<<'SQL'
    CREATE TABLE offer_searches (
        id          BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
        account_id  BIGINT UNSIGNED NOT NULL,
        wish_id     BIGINT UNSIGNED NOT NULL,
        mode        ENUM('buy','similar') NOT NULL,
        status      ENUM('done','failed') NOT NULL,
        error_code  VARCHAR(40) NULL,
        results     JSON NULL,
        created_at  DATETIME(6) NOT NULL DEFAULT CURRENT_TIMESTAMP(6),
        KEY ix_searches (account_id, wish_id, mode, created_at),
        CONSTRAINT fk_searches_account FOREIGN KEY (account_id) REFERENCES accounts (id),
        CONSTRAINT fk_searches_wish FOREIGN KEY (wish_id) REFERENCES wishes (id)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci COMMENT='Pesquisa de opções, privada de quem pesquisou'
    SQL,
];

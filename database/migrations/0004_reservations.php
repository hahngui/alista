<?php
// PRD 8.3 e 18.3: no máximo um compromisso bloqueante por unidade, garantido pelo banco.
// Autor individual OU coletivo (gift_pool_id entra na E4 com a tabela gift_pools).
return [
    <<<'SQL'
    CREATE TABLE reservation_batches (
        id                BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
        wish_id           BIGINT UNSIGNED NOT NULL,
        author_account_id BIGINT UNSIGNED NULL,
        idempotency_key   CHAR(64) NOT NULL,
        created_at        DATETIME(6) NOT NULL DEFAULT CURRENT_TIMESTAMP(6),
        UNIQUE KEY uq_batches_idem (author_account_id, idempotency_key),
        CONSTRAINT fk_batches_wish FOREIGN KEY (wish_id) REFERENCES wishes (id),
        CONSTRAINT fk_batches_author FOREIGN KEY (author_account_id) REFERENCES accounts (id)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
    SQL,
    <<<'SQL'
    CREATE TABLE reservations (
        id                BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
        wish_unit_id      BIGINT UNSIGNED NOT NULL,
        batch_id          BIGINT UNSIGNED NULL,
        author_account_id BIGINT UNSIGNED NULL COMMENT 'NULL depois da exclusão do autor (compra preservada sem vínculo)',
        gift_pool_id      BIGINT UNSIGNED NULL,
        status            ENUM('reserved','purchased','delivered','released','closed') NOT NULL DEFAULT 'reserved',
        created_at        DATETIME(6) NOT NULL DEFAULT CURRENT_TIMESTAMP(6),
        status_changed_at DATETIME(6) NOT NULL DEFAULT CURRENT_TIMESTAMP(6),
        KEY ix_reservations_author (author_account_id, status),
        KEY ix_reservations_unit (wish_unit_id),
        CONSTRAINT fk_reservations_unit FOREIGN KEY (wish_unit_id) REFERENCES wish_units (id),
        CONSTRAINT fk_reservations_batch FOREIGN KEY (batch_id) REFERENCES reservation_batches (id),
        CONSTRAINT fk_reservations_author FOREIGN KEY (author_account_id) REFERENCES accounts (id)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
    SQL,
    <<<'SQL'
    ALTER TABLE reservations
      ADD COLUMN active_unit_id BIGINT UNSIGNED
        GENERATED ALWAYS AS (
          CASE WHEN status IN ('reserved', 'purchased', 'delivered')
               THEN wish_unit_id ELSE NULL END
        ) PERSISTENT,
      ADD UNIQUE KEY uq_active_reservation_per_unit (active_unit_id)
    SQL,
    <<<'SQL'
    CREATE TABLE reservation_snapshots (
        reservation_id BIGINT UNSIGNED NOT NULL PRIMARY KEY,
        title          VARCHAR(120) NOT NULL,
        variant        VARCHAR(400) NULL,
        recipient_name VARCHAR(80) NOT NULL,
        captured_at    DATETIME(6) NOT NULL DEFAULT CURRENT_TIMESTAMP(6),
        CONSTRAINT fk_snapshots_reservation FOREIGN KEY (reservation_id) REFERENCES reservations (id)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci COMMENT='Registro mínimo privado do autor (PRD 8.4, 8.5, 20.3)'
    SQL,
];

<?php
// Ocasiões, calendário e lembretes (PRD 9, RF-11).
// Datas civis (DATE) sem fuso; o fuso da conta só decide quando o lembrete dispara.
// O vínculo de um compromisso com uma ocasião é privado do autor e não muda nada na lista.
return [
    <<<'SQL'
    CREATE TABLE occasions (
        id               BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
        group_id         BIGINT UNSIGNED NOT NULL,
        name             VARCHAR(120) NOT NULL,
        event_date       DATE NOT NULL,
        yearly           TINYINT(1) NOT NULL DEFAULT 0,
        budget_min_cents INT UNSIGNED NULL,
        budget_max_cents INT UNSIGNED NULL,
        notes            VARCHAR(1000) NULL,
        status           ENUM('active','cancelled') NOT NULL DEFAULT 'active',
        created_by       BIGINT UNSIGNED NOT NULL,
        created_at       DATETIME(6) NOT NULL DEFAULT CURRENT_TIMESTAMP(6),
        updated_at       DATETIME(6) NOT NULL DEFAULT CURRENT_TIMESTAMP(6) ON UPDATE CURRENT_TIMESTAMP(6),
        KEY ix_occasions_group (group_id, status, event_date),
        CONSTRAINT fk_occasions_group FOREIGN KEY (group_id) REFERENCES family_groups (id),
        CONSTRAINT fk_occasions_creator FOREIGN KEY (created_by) REFERENCES accounts (id)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci COMMENT='Ocasiões do grupo (PRD 9)'
    SQL,
    <<<'SQL'
    CREATE TABLE occasion_participants (
        occasion_id BIGINT UNSIGNED NOT NULL,
        profile_id  BIGINT UNSIGNED NOT NULL,
        PRIMARY KEY (occasion_id, profile_id),
        CONSTRAINT fk_op_occasion FOREIGN KEY (occasion_id) REFERENCES occasions (id),
        CONSTRAINT fk_op_profile FOREIGN KEY (profile_id) REFERENCES profiles (id)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
    SQL,
    <<<'SQL'
    CREATE TABLE reminder_settings (
        account_id  BIGINT UNSIGNED NOT NULL PRIMARY KEY,
        birthdays   TINYINT(1) NOT NULL DEFAULT 1,
        occasions   TINYINT(1) NOT NULL DEFAULT 1,
        lead_days   VARCHAR(20) NOT NULL DEFAULT '14,3',
        send_hour   TINYINT UNSIGNED NOT NULL DEFAULT 9,
        updated_at  DATETIME(6) NOT NULL DEFAULT CURRENT_TIMESTAMP(6) ON UPDATE CURRENT_TIMESTAMP(6),
        CONSTRAINT fk_rs_account FOREIGN KEY (account_id) REFERENCES accounts (id),
        CONSTRAINT ck_rs_hour CHECK (send_hour BETWEEN 0 AND 23)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
    SQL,
    <<<'SQL'
    CREATE TABLE reminder_log (
        account_id   BIGINT UNSIGNED NOT NULL,
        subject_key  VARCHAR(60) NOT NULL COMMENT 'birthday:<perfil> ou occasion:<id>',
        occurs_on    DATE NOT NULL,
        lead_days    SMALLINT UNSIGNED NOT NULL,
        sent_at      DATETIME(6) NOT NULL DEFAULT CURRENT_TIMESTAMP(6),
        PRIMARY KEY (account_id, subject_key, occurs_on, lead_days)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci COMMENT='Evita lembrete repetido; nunca retroativo'
    SQL,
    <<<'SQL'
    ALTER TABLE reservations
      ADD COLUMN occasion_id BIGINT UNSIGNED NULL COMMENT 'Vínculo privado do autor' AFTER gift_pool_id,
      ADD CONSTRAINT fk_reservations_occasion FOREIGN KEY (occasion_id) REFERENCES occasions (id)
    SQL,
];

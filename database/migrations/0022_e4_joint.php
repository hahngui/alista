<?php
// E4, organização conjunta: presentes coletivos (PRD 11), amigo-secreto (12),
// perguntas anônimas (13.1) e ideias privadas (13.2).
// O destinatário nunca aparece como participante; a regra vale nas consultas (CollectiveService, IdeaService).
return [
    <<<'SQL'
    CREATE TABLE gift_pools (
        id                     BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
        recipient_profile_id   BIGINT UNSIGNED NOT NULL,
        wish_id                BIGINT UNSIGNED NULL COMMENT 'NULL = objetivo descrito por quem organiza',
        units                  TINYINT UNSIGNED NOT NULL DEFAULT 0,
        title                  VARCHAR(160) NOT NULL,
        description            VARCHAR(1500) NULL,
        reference_offer_id     BIGINT UNSIGNED NULL,
        goal_cents             INT UNSIGNED NOT NULL COMMENT 'Meta sempre em BRL, confirmada pelo coordenador',
        deadline               DATE NULL,
        mode                   ENUM('free','shares') NOT NULL DEFAULT 'free',
        share_cents            INT UNSIGNED NULL,
        instructions           VARCHAR(1000) NULL COMMENT 'Como contribuir (ex.: chave Pix); só participantes veem',
        open_join              TINYINT(1) NOT NULL DEFAULT 0 COMMENT '1 = qualquer familiar autorizado pode entrar',
        coordinator_account_id BIGINT UNSIGNED NOT NULL,
        status                 ENUM('open','committed','purchasing','purchased','delivered','cancelled','closed_changed') NOT NULL DEFAULT 'open',
        needs_resolution       TINYINT(1) NOT NULL DEFAULT 0,
        created_at             DATETIME(6) NOT NULL DEFAULT CURRENT_TIMESTAMP(6),
        updated_at             DATETIME(6) NOT NULL DEFAULT CURRENT_TIMESTAMP(6) ON UPDATE CURRENT_TIMESTAMP(6),
        KEY ix_pools_recipient (recipient_profile_id, status),
        KEY ix_pools_wish (wish_id),
        CONSTRAINT fk_pools_recipient FOREIGN KEY (recipient_profile_id) REFERENCES profiles (id),
        CONSTRAINT fk_pools_wish FOREIGN KEY (wish_id) REFERENCES wishes (id),
        CONSTRAINT fk_pools_coordinator FOREIGN KEY (coordinator_account_id) REFERENCES accounts (id)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
    SQL,
    <<<'SQL'
    CREATE TABLE pool_members (
        id              BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
        pool_id         BIGINT UNSIGNED NOT NULL,
        account_id      BIGINT UNSIGNED NOT NULL,
        status          ENUM('coordinator','invited','joined','withdrawn','declined') NOT NULL,
        pledged_cents   INT UNSIGNED NOT NULL DEFAULT 0,
        shares          TINYINT UNSIGNED NOT NULL DEFAULT 0,
        confirmed_cents INT UNSIGNED NOT NULL DEFAULT 0 COMMENT 'Só o coordenador confirma recebimento',
        confirmed_at    DATETIME(6) NULL,
        disputed_at     DATETIME(6) NULL,
        dispute_note    VARCHAR(500) NULL,
        refund_status   ENUM('none','pending','refunded','agreed') NOT NULL DEFAULT 'none',
        created_at      DATETIME(6) NOT NULL DEFAULT CURRENT_TIMESTAMP(6),
        updated_at      DATETIME(6) NOT NULL DEFAULT CURRENT_TIMESTAMP(6) ON UPDATE CURRENT_TIMESTAMP(6),
        UNIQUE KEY uq_pool_member (pool_id, account_id),
        KEY ix_pool_members_account (account_id, status),
        CONSTRAINT fk_pool_members_pool FOREIGN KEY (pool_id) REFERENCES gift_pools (id),
        CONSTRAINT fk_pool_members_account FOREIGN KEY (account_id) REFERENCES accounts (id)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
    SQL,
    <<<'SQL'
    CREATE TABLE pool_events (
        id           BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
        pool_id      BIGINT UNSIGNED NOT NULL,
        member_id    BIGINT UNSIGNED NULL,
        actor_id     BIGINT UNSIGNED NOT NULL,
        kind         VARCHAR(40) NOT NULL,
        amount_cents INT NULL,
        note         VARCHAR(500) NULL,
        created_at   DATETIME(6) NOT NULL DEFAULT CURRENT_TIMESTAMP(6),
        KEY ix_pool_events (pool_id, id),
        CONSTRAINT fk_pool_events_pool FOREIGN KEY (pool_id) REFERENCES gift_pools (id)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci COMMENT='Rastro de participação, valores e confirmações (PRD 11)'
    SQL,
    <<<'SQL'
    ALTER TABLE reservations
      ADD CONSTRAINT fk_reservations_pool FOREIGN KEY (gift_pool_id) REFERENCES gift_pools (id)
    SQL,
    <<<'SQL'
    CREATE TABLE exchanges (
        id                   BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
        group_id             BIGINT UNSIGNED NOT NULL,
        name                 VARCHAR(120) NOT NULL,
        event_date           DATE NULL,
        budget_min_cents     INT UNSIGNED NULL,
        budget_max_cents     INT UNSIGNED NULL,
        accept_by            DATE NULL,
        rules                VARCHAR(1000) NULL,
        no_reciprocal        TINYINT(1) NOT NULL DEFAULT 0,
        organizer_account_id BIGINT UNSIGNED NOT NULL,
        status               ENUM('inviting','drawn','cancelled') NOT NULL DEFAULT 'inviting',
        draw_version         INT UNSIGNED NOT NULL DEFAULT 0,
        drawn_at             DATETIME(6) NULL,
        created_at           DATETIME(6) NOT NULL DEFAULT CURRENT_TIMESTAMP(6),
        KEY ix_exchanges_group (group_id, status),
        CONSTRAINT fk_exchanges_group FOREIGN KEY (group_id) REFERENCES family_groups (id),
        CONSTRAINT fk_exchanges_organizer FOREIGN KEY (organizer_account_id) REFERENCES accounts (id)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci COMMENT='Amigo-secreto (PRD 12)'
    SQL,
    <<<'SQL'
    CREATE TABLE exchange_participants (
        exchange_id  BIGINT UNSIGNED NOT NULL,
        profile_id   BIGINT UNSIGNED NOT NULL,
        status       ENUM('invited','accepted','declined') NOT NULL DEFAULT 'invited',
        responded_by BIGINT UNSIGNED NULL,
        responded_at DATETIME(6) NULL,
        PRIMARY KEY (exchange_id, profile_id),
        CONSTRAINT fk_exp_exchange FOREIGN KEY (exchange_id) REFERENCES exchanges (id),
        CONSTRAINT fk_exp_profile FOREIGN KEY (profile_id) REFERENCES profiles (id)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
    SQL,
    <<<'SQL'
    CREATE TABLE exchange_exclusions (
        exchange_id         BIGINT UNSIGNED NOT NULL,
        giver_profile_id    BIGINT UNSIGNED NOT NULL,
        receiver_profile_id BIGINT UNSIGNED NOT NULL,
        PRIMARY KEY (exchange_id, giver_profile_id, receiver_profile_id),
        CONSTRAINT fk_exx_exchange FOREIGN KEY (exchange_id) REFERENCES exchanges (id)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
    SQL,
    <<<'SQL'
    CREATE TABLE exchange_assignments (
        id                  BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
        exchange_id         BIGINT UNSIGNED NOT NULL,
        draw_version        INT UNSIGNED NOT NULL,
        giver_profile_id    BIGINT UNSIGNED NOT NULL,
        receiver_profile_id BIGINT UNSIGNED NOT NULL,
        viewed_at           DATETIME(6) NULL,
        invalidated_at      DATETIME(6) NULL,
        UNIQUE KEY uq_exa_giver (exchange_id, draw_version, giver_profile_id),
        UNIQUE KEY uq_exa_receiver (exchange_id, draw_version, receiver_profile_id),
        CONSTRAINT fk_exa_exchange FOREIGN KEY (exchange_id) REFERENCES exchanges (id)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci COMMENT='Cada participante lê só a própria linha'
    SQL,
    <<<'SQL'
    CREATE TABLE questions (
        id                   BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
        profile_id           BIGINT UNSIGNED NOT NULL COMMENT 'Destinatário da pergunta',
        wish_id              BIGINT UNSIGNED NULL,
        author_account_id    BIGINT UNSIGNED NOT NULL COMMENT 'Nunca exposto ao destinatário',
        body                 VARCHAR(500) NOT NULL,
        answer               VARCHAR(1000) NULL,
        answered_by          BIGINT UNSIGNED NULL,
        status               ENUM('open','answered','closed','reported') NOT NULL DEFAULT 'open',
        created_at           DATETIME(6) NOT NULL DEFAULT CURRENT_TIMESTAMP(6),
        answered_at          DATETIME(6) NULL,
        author_seen_at       DATETIME(6) NULL,
        KEY ix_questions_profile (profile_id, status, created_at),
        KEY ix_questions_author (author_account_id, created_at),
        CONSTRAINT fk_questions_profile FOREIGN KEY (profile_id) REFERENCES profiles (id),
        CONSTRAINT fk_questions_wish FOREIGN KEY (wish_id) REFERENCES wishes (id),
        CONSTRAINT fk_questions_author FOREIGN KEY (author_account_id) REFERENCES accounts (id)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci COMMENT='Perguntas anônimas (PRD 13.1)'
    SQL,
    <<<'SQL'
    CREATE TABLE question_blocks (
        profile_id        BIGINT UNSIGNED NOT NULL,
        author_account_id BIGINT UNSIGNED NOT NULL,
        created_at        DATETIME(6) NOT NULL DEFAULT CURRENT_TIMESTAMP(6),
        PRIMARY KEY (profile_id, author_account_id)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci COMMENT='Bloqueio feito a partir de uma pergunta, sem revelar o autor'
    SQL,
    <<<'SQL'
    CREATE TABLE question_reports (
        id          BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
        question_id BIGINT UNSIGNED NOT NULL,
        reporter_id BIGINT UNSIGNED NOT NULL,
        reason      VARCHAR(300) NULL,
        created_at  DATETIME(6) NOT NULL DEFAULT CURRENT_TIMESTAMP(6),
        resolved_at DATETIME(6) NULL,
        CONSTRAINT fk_qr_question FOREIGN KEY (question_id) REFERENCES questions (id)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
    SQL,
    <<<'SQL'
    CREATE TABLE ideas (
        id                   BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
        recipient_profile_id BIGINT UNSIGNED NOT NULL,
        owner_account_id     BIGINT UNSIGNED NOT NULL,
        title                VARCHAR(160) NOT NULL,
        notes                VARCHAR(2000) NULL,
        budget_cents         INT UNSIGNED NULL,
        currency             CHAR(3) NULL,
        buyer_account_id     BIGINT UNSIGNED NULL,
        linked_wish_id       BIGINT UNSIGNED NULL,
        status               ENUM('active','done','archived') NOT NULL DEFAULT 'active',
        created_at           DATETIME(6) NOT NULL DEFAULT CURRENT_TIMESTAMP(6),
        updated_at           DATETIME(6) NOT NULL DEFAULT CURRENT_TIMESTAMP(6) ON UPDATE CURRENT_TIMESTAMP(6),
        KEY ix_ideas_owner (owner_account_id, status),
        KEY ix_ideas_recipient (recipient_profile_id),
        CONSTRAINT fk_ideas_recipient FOREIGN KEY (recipient_profile_id) REFERENCES profiles (id),
        CONSTRAINT fk_ideas_owner FOREIGN KEY (owner_account_id) REFERENCES accounts (id),
        CONSTRAINT fk_ideas_wish FOREIGN KEY (linked_wish_id) REFERENCES wishes (id)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci COMMENT='Ideias privadas para surpreender (PRD 13.2)'
    SQL,
    <<<'SQL'
    CREATE TABLE idea_collaborators (
        idea_id    BIGINT UNSIGNED NOT NULL,
        account_id BIGINT UNSIGNED NOT NULL,
        added_by   BIGINT UNSIGNED NOT NULL,
        created_at DATETIME(6) NOT NULL DEFAULT CURRENT_TIMESTAMP(6),
        PRIMARY KEY (idea_id, account_id),
        CONSTRAINT fk_ic_idea FOREIGN KEY (idea_id) REFERENCES ideas (id)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
    SQL,
    <<<'SQL'
    CREATE TABLE idea_links (
        id         BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
        idea_id    BIGINT UNSIGNED NOT NULL,
        url        VARCHAR(2048) NOT NULL,
        label      VARCHAR(120) NULL,
        added_by   BIGINT UNSIGNED NOT NULL,
        created_at DATETIME(6) NOT NULL DEFAULT CURRENT_TIMESTAMP(6),
        KEY ix_idea_links (idea_id),
        CONSTRAINT fk_il_idea FOREIGN KEY (idea_id) REFERENCES ideas (id)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
    SQL,
    <<<'SQL'
    ALTER TABLE media
      ADD COLUMN idea_id BIGINT UNSIGNED NULL AFTER wish_id,
      ADD KEY ix_media_idea (idea_id),
      ADD CONSTRAINT fk_media_idea FOREIGN KEY (idea_id) REFERENCES ideas (id)
    SQL,
];

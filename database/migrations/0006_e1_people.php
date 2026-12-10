<?php
// E1 (PRD 3, 7, 10, 15, 18.2): ajustes de autenticação, sessões, convites, preferências,
// responsáveis por perfis administrados e registro de e-mails enviados.
return [
    // Verificador vinculado ao desafio: HMAC(chave do app, nonce + código). Estado do envio separado.
    <<<'SQL'
    ALTER TABLE auth_challenges
        ADD COLUMN nonce BINARY(16) NOT NULL AFTER code_hash,
        ADD COLUMN send_status ENUM('pending','sent','failed','skipped') NOT NULL DEFAULT 'pending' AFTER attempts,
        ADD KEY ix_auth_expires (expires_at)
    SQL,
    <<<'SQL'
    ALTER TABLE sessions
        ADD COLUMN ip_hash VARBINARY(32) NULL AFTER user_agent,
        ADD COLUMN expires_at DATETIME(6) NOT NULL DEFAULT '2000-01-01 00:00:00' COMMENT 'Limite absoluto (30 dias)' AFTER reauth_at,
        ADD COLUMN revoked_reason VARCHAR(40) NULL AFTER revoked_at
    SQL,
    <<<'SQL'
    ALTER TABLE invitations
        ADD COLUMN email VARCHAR(254) NULL COMMENT 'Só quando o convite foi enviado por e-mail' AFTER created_by,
        ADD COLUMN email_status ENUM('none','sent','failed') NOT NULL DEFAULT 'none' AFTER email
    SQL,
    <<<'SQL'
    ALTER TABLE memberships
        ADD CONSTRAINT fk_memberships_invitation FOREIGN KEY (invitation_id) REFERENCES invitations (id)
    SQL,
    // PRD 7 e 7.1: preferências opcionais, visíveis só a membros aprovados de grupos em comum.
    <<<'SQL'
    CREATE TABLE profile_preferences (
        profile_id  BIGINT UNSIGNED NOT NULL PRIMARY KEY,
        likes       VARCHAR(1000) NULL,
        avoid       VARCHAR(1000) NULL,
        colors      VARCHAR(300) NULL,
        notes       VARCHAR(1000) NULL,
        updated_at  DATETIME(6) NOT NULL DEFAULT CURRENT_TIMESTAMP(6) ON UPDATE CURRENT_TIMESTAMP(6),
        CONSTRAINT fk_prefs_profile FOREIGN KEY (profile_id) REFERENCES profiles (id)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
    SQL,
    // Tamanhos com contexto de marca e observação, sem inferir medidas ausentes (PRD 7.1).
    <<<'SQL'
    CREATE TABLE profile_sizes (
        id          BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
        profile_id  BIGINT UNSIGNED NOT NULL,
        item        VARCHAR(60) NOT NULL COMMENT 'Ex.: camiseta, calçado',
        size        VARCHAR(30) NOT NULL,
        brand       VARCHAR(60) NULL,
        note        VARCHAR(200) NULL,
        created_at  DATETIME(6) NOT NULL DEFAULT CURRENT_TIMESTAMP(6),
        KEY ix_sizes_profile (profile_id),
        CONSTRAINT fk_sizes_profile FOREIGN KEY (profile_id) REFERENCES profiles (id)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
    SQL,
    // PRD 10: outro responsável depende de convite e aceite; transferência para conta própria
    // exige verificação da conta de destino e confirmação do responsável.
    <<<'SQL'
    CREATE TABLE profile_requests (
        id            BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
        kind          ENUM('co_manager','transfer') NOT NULL,
        profile_id    BIGINT UNSIGNED NOT NULL,
        token_hash    BINARY(32) NOT NULL,
        email         VARCHAR(254) NOT NULL,
        created_by    BIGINT UNSIGNED NOT NULL,
        status        ENUM('pending','accepted','confirmed','revoked','expired') NOT NULL DEFAULT 'pending',
        accepted_by   BIGINT UNSIGNED NULL,
        accepted_at   DATETIME(6) NULL,
        decided_at    DATETIME(6) NULL,
        expires_at    DATETIME(6) NOT NULL,
        created_at    DATETIME(6) NOT NULL DEFAULT CURRENT_TIMESTAMP(6),
        UNIQUE KEY uq_profile_requests_token (token_hash),
        KEY ix_profile_requests_profile (profile_id, status),
        CONSTRAINT fk_pr_profile FOREIGN KEY (profile_id) REFERENCES profiles (id),
        CONSTRAINT fk_pr_creator FOREIGN KEY (created_by) REFERENCES accounts (id),
        CONSTRAINT fk_pr_accepted FOREIGN KEY (accepted_by) REFERENCES accounts (id)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
    SQL,
    // PRD 15.1: deduplicação própria além das 24 h do Resend e acompanhamento do provedor.
    // O corpo nunca é guardado (pode conter código de acesso).
    <<<'SQL'
    CREATE TABLE email_messages (
        id                BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
        idempotency_key   VARCHAR(100) NOT NULL,
        category          VARCHAR(40) NOT NULL,
        to_email          VARCHAR(254) NOT NULL,
        account_id        BIGINT UNSIGNED NULL,
        status            ENUM('pending','accepted','failed','delivered','bounced','complained','suppressed') NOT NULL DEFAULT 'pending',
        provider_id       VARCHAR(100) NULL,
        last_error        VARCHAR(500) NULL,
        attempts          SMALLINT UNSIGNED NOT NULL DEFAULT 0,
        created_at        DATETIME(6) NOT NULL DEFAULT CURRENT_TIMESTAMP(6),
        sent_at           DATETIME(6) NULL,
        updated_at        DATETIME(6) NOT NULL DEFAULT CURRENT_TIMESTAMP(6) ON UPDATE CURRENT_TIMESTAMP(6),
        UNIQUE KEY uq_email_idempotency (idempotency_key),
        KEY ix_email_provider (provider_id),
        KEY ix_email_account (account_id, created_at)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
    SQL,
];

<?php
// PRD 3 e 19.1: conta de acesso separada do perfil destinatário.
return [
    <<<'SQL'
    CREATE TABLE accounts (
        id                BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
        email             VARCHAR(254) NOT NULL,
        email_verified_at DATETIME(6) NULL,
        display_name      VARCHAR(80) NOT NULL,
        timezone          VARCHAR(64) NOT NULL DEFAULT 'America/Sao_Paulo',
        status            ENUM('active','deleting','deleted') NOT NULL DEFAULT 'active',
        created_at        DATETIME(6) NOT NULL DEFAULT CURRENT_TIMESTAMP(6),
        updated_at        DATETIME(6) NOT NULL DEFAULT CURRENT_TIMESTAMP(6) ON UPDATE CURRENT_TIMESTAMP(6),
        UNIQUE KEY uq_accounts_email (email)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
    SQL,
    <<<'SQL'
    CREATE TABLE profiles (
        id                  BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
        kind                ENUM('personal','managed') NOT NULL,
        account_id          BIGINT UNSIGNED NULL COMMENT 'Titular, só em perfil pessoal',
        display_name        VARCHAR(80) NOT NULL,
        birth_month         TINYINT UNSIGNED NULL,
        birth_day           TINYINT UNSIGNED NULL,
        status              ENUM('active','deleted') NOT NULL DEFAULT 'active',
        created_at          DATETIME(6) NOT NULL DEFAULT CURRENT_TIMESTAMP(6),
        updated_at          DATETIME(6) NOT NULL DEFAULT CURRENT_TIMESTAMP(6) ON UPDATE CURRENT_TIMESTAMP(6),
        personal_account_id BIGINT UNSIGNED AS (CASE WHEN kind = 'personal' THEN account_id ELSE NULL END) PERSISTENT,
        UNIQUE KEY uq_one_personal_profile (personal_account_id),
        KEY ix_profiles_account (account_id),
        CONSTRAINT fk_profiles_account FOREIGN KEY (account_id) REFERENCES accounts (id),
        CONSTRAINT ck_profiles_kind CHECK ((kind = 'personal' AND account_id IS NOT NULL) OR (kind = 'managed' AND account_id IS NULL)),
        CONSTRAINT ck_profiles_birth CHECK ((birth_month IS NULL OR birth_month BETWEEN 1 AND 12) AND (birth_day IS NULL OR birth_day BETWEEN 1 AND 31))
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
    SQL,
    <<<'SQL'
    CREATE TABLE profile_managers (
        profile_id BIGINT UNSIGNED NOT NULL,
        account_id BIGINT UNSIGNED NOT NULL,
        role       ENUM('responsible','co_responsible') NOT NULL DEFAULT 'responsible',
        created_at DATETIME(6) NOT NULL DEFAULT CURRENT_TIMESTAMP(6),
        PRIMARY KEY (profile_id, account_id),
        KEY ix_profile_managers_account (account_id),
        CONSTRAINT fk_pm_profile FOREIGN KEY (profile_id) REFERENCES profiles (id),
        CONSTRAINT fk_pm_account FOREIGN KEY (account_id) REFERENCES accounts (id)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
    SQL,
    <<<'SQL'
    CREATE TABLE auth_challenges (
        id           BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
        purpose      ENUM('login','email_change','reauth') NOT NULL DEFAULT 'login',
        email        VARCHAR(254) NOT NULL,
        account_id   BIGINT UNSIGNED NULL,
        code_hash    VARBINARY(64) NOT NULL COMMENT 'Verificador vinculado ao desafio; nunca o código',
        attempts     TINYINT UNSIGNED NOT NULL DEFAULT 0,
        ip_hash      VARBINARY(32) NULL,
        expires_at   DATETIME(6) NOT NULL,
        consumed_at  DATETIME(6) NULL,
        created_at   DATETIME(6) NOT NULL DEFAULT CURRENT_TIMESTAMP(6),
        KEY ix_auth_email_created (email, created_at),
        KEY ix_auth_ip_created (ip_hash, created_at),
        CONSTRAINT fk_auth_account FOREIGN KEY (account_id) REFERENCES accounts (id)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
    SQL,
    <<<'SQL'
    CREATE TABLE sessions (
        id           BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
        account_id   BIGINT UNSIGNED NOT NULL,
        token_hash   BINARY(32) NOT NULL,
        user_agent   VARCHAR(255) NULL,
        created_at   DATETIME(6) NOT NULL DEFAULT CURRENT_TIMESTAMP(6),
        last_seen_at DATETIME(6) NOT NULL DEFAULT CURRENT_TIMESTAMP(6),
        reauth_at    DATETIME(6) NULL,
        revoked_at   DATETIME(6) NULL,
        UNIQUE KEY uq_sessions_token (token_hash),
        KEY ix_sessions_account (account_id, revoked_at),
        CONSTRAINT fk_sessions_account FOREIGN KEY (account_id) REFERENCES accounts (id)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
    SQL,
];

<?php
// PRD 3.3. A tabela se chama family_groups porque GROUPS é palavra reservada no MySQL 8
// e pode virar no MariaDB; evita crase em toda consulta.
return [
    <<<'SQL'
    CREATE TABLE family_groups (
        id                 BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
        name               VARCHAR(80) NOT NULL,
        created_by         BIGINT UNSIGNED NOT NULL,
        status             ENUM('active','closed') NOT NULL DEFAULT 'active',
        created_at         DATETIME(6) NOT NULL DEFAULT CURRENT_TIMESTAMP(6),
        updated_at         DATETIME(6) NOT NULL DEFAULT CURRENT_TIMESTAMP(6) ON UPDATE CURRENT_TIMESTAMP(6),
        closed_at          DATETIME(6) NULL,
        CONSTRAINT fk_groups_creator FOREIGN KEY (created_by) REFERENCES accounts (id)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
    SQL,
    <<<'SQL'
    CREATE TABLE memberships (
        id           BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
        group_id     BIGINT UNSIGNED NOT NULL,
        account_id   BIGINT UNSIGNED NOT NULL,
        role         ENUM('owner','admin','member') NOT NULL DEFAULT 'member',
        status       ENUM('pending','approved','declined','removed','left') NOT NULL DEFAULT 'pending',
        invitation_id BIGINT UNSIGNED NULL,
        requested_at DATETIME(6) NOT NULL DEFAULT CURRENT_TIMESTAMP(6),
        decided_at   DATETIME(6) NULL,
        decided_by   BIGINT UNSIGNED NULL,
        UNIQUE KEY uq_membership (group_id, account_id),
        KEY ix_memberships_account (account_id, status),
        CONSTRAINT fk_memberships_group FOREIGN KEY (group_id) REFERENCES family_groups (id),
        CONSTRAINT fk_memberships_account FOREIGN KEY (account_id) REFERENCES accounts (id)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
    SQL,
    <<<'SQL'
    CREATE TABLE group_profiles (
        group_id   BIGINT UNSIGNED NOT NULL,
        profile_id BIGINT UNSIGNED NOT NULL,
        added_by   BIGINT UNSIGNED NOT NULL,
        created_at DATETIME(6) NOT NULL DEFAULT CURRENT_TIMESTAMP(6),
        PRIMARY KEY (group_id, profile_id),
        KEY ix_group_profiles_profile (profile_id),
        CONSTRAINT fk_gp_group FOREIGN KEY (group_id) REFERENCES family_groups (id),
        CONSTRAINT fk_gp_profile FOREIGN KEY (profile_id) REFERENCES profiles (id)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci COMMENT='Perfis (pessoais e administrados) que participam do grupo como destinatários'
    SQL,
    <<<'SQL'
    CREATE TABLE invitations (
        id          BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
        group_id    BIGINT UNSIGNED NOT NULL,
        token_hash  BINARY(32) NOT NULL COMMENT 'SHA-256 do token; o token só existe no link',
        created_by  BIGINT UNSIGNED NOT NULL,
        expires_at  DATETIME(6) NOT NULL,
        revoked_at  DATETIME(6) NULL,
        created_at  DATETIME(6) NOT NULL DEFAULT CURRENT_TIMESTAMP(6),
        UNIQUE KEY uq_invitations_token (token_hash),
        KEY ix_invitations_group (group_id),
        CONSTRAINT fk_invitations_group FOREIGN KEY (group_id) REFERENCES family_groups (id),
        CONSTRAINT fk_invitations_creator FOREIGN KEY (created_by) REFERENCES accounts (id)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
    SQL,
];

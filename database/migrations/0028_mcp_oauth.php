<?php
// MCP: conexão com assistentes (ChatGPT, Claude) por OAuth 2.1.
// Clientes vêm de registro dinâmico (RFC 7591) ou de documento de metadados (CIMD, client_id é uma URL).
// Tokens e códigos ficam só como hash. Uma "conexão" (grant) por autorização; revogar a conexão mata todos os tokens dela.
return [
    <<<'SQL'
    CREATE TABLE oauth_clients (
        id                 BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
        client_id          VARCHAR(500) NOT NULL COMMENT 'Aleatório (DCR) ou URL do documento (CIMD)',
        kind               ENUM('dcr','cimd') NOT NULL,
        name               VARCHAR(120) NOT NULL,
        redirect_uris      TEXT NOT NULL COMMENT 'JSON: lista exata de URIs aceitas',
        auth_method        ENUM('none','client_secret_post','client_secret_basic') NOT NULL DEFAULT 'none',
        secret_hash        BINARY(32) NULL,
        registered_ip_hash BINARY(32) NULL,
        fetched_at         DATETIME(6) NULL COMMENT 'CIMD: quando o documento foi lido',
        created_at         DATETIME(6) NOT NULL DEFAULT CURRENT_TIMESTAMP(6),
        UNIQUE KEY uq_oauth_clients_client (client_id(255)),
        KEY ix_oauth_clients_ip (registered_ip_hash, created_at)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
    SQL,
    <<<'SQL'
    CREATE TABLE oauth_grants (
        id           BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
        account_id   BIGINT UNSIGNED NOT NULL,
        client_ref   BIGINT UNSIGNED NOT NULL,
        scope        VARCHAR(200) NOT NULL,
        resource     VARCHAR(300) NOT NULL,
        created_at   DATETIME(6) NOT NULL DEFAULT CURRENT_TIMESTAMP(6),
        last_used_at DATETIME(6) NULL,
        revoked_at   DATETIME(6) NULL,
        KEY ix_oauth_grants_account (account_id, revoked_at),
        CONSTRAINT fk_oauth_grants_account FOREIGN KEY (account_id) REFERENCES accounts (id),
        CONSTRAINT fk_oauth_grants_client FOREIGN KEY (client_ref) REFERENCES oauth_clients (id)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
    SQL,
    <<<'SQL'
    CREATE TABLE oauth_codes (
        id             BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
        code_hash      BINARY(32) NOT NULL,
        grant_id       BIGINT UNSIGNED NOT NULL,
        redirect_uri   VARCHAR(1000) NOT NULL,
        code_challenge VARCHAR(128) NOT NULL,
        expires_at     DATETIME(6) NOT NULL,
        used_at        DATETIME(6) NULL,
        UNIQUE KEY uq_oauth_codes_hash (code_hash),
        CONSTRAINT fk_oauth_codes_grant FOREIGN KEY (grant_id) REFERENCES oauth_grants (id)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
    SQL,
    <<<'SQL'
    CREATE TABLE oauth_tokens (
        id         BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
        grant_id   BIGINT UNSIGNED NOT NULL,
        kind       ENUM('access','refresh') NOT NULL,
        token_hash BINARY(32) NOT NULL,
        expires_at DATETIME(6) NOT NULL,
        used_at    DATETIME(6) NULL COMMENT 'refresh: trocado (rotação); reuso revoga a conexão',
        created_at DATETIME(6) NOT NULL DEFAULT CURRENT_TIMESTAMP(6),
        UNIQUE KEY uq_oauth_tokens_hash (token_hash),
        KEY ix_oauth_tokens_grant (grant_id, kind),
        CONSTRAINT fk_oauth_tokens_grant FOREIGN KEY (grant_id) REFERENCES oauth_grants (id)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
    SQL,
];

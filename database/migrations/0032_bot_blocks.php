<?php
// Proteção contra robôs na entrada (25/12/2026): só contagens por dia e motivo, sem e-mail nem IP.
// Aditiva. Reverter: DROP TABLE bot_blocks.
return [
    <<<'SQL'
    CREATE TABLE bot_blocks (
        day    DATE NOT NULL,
        reason VARCHAR(20) NOT NULL,
        n      INT UNSIGNED NOT NULL DEFAULT 0,
        PRIMARY KEY (day, reason)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
    SQL,
];

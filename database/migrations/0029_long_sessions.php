<?php
// Login que dura (11/12/2026): o limite absoluto passou de 30 para 400 dias (config session.absolute_seconds).
// Estende as entradas ainda vivas para ninguém cair no fim dos 30 dias antigos.
return [
    <<<'SQL'
    UPDATE sessions SET expires_at = created_at + INTERVAL 400 DAY
     WHERE revoked_at IS NULL AND expires_at > UTC_TIMESTAMP(6)
    SQL,
];

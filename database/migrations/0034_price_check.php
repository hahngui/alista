<?php
// Até 25/12/2026, preço digitado sem centavos ("300") era gravado como R$ 3,00. Não dá para separar o erro de um preço
// baixo de verdade, então nenhum preço é alterado aqui: os suspeitos só ganham a marca "price_check", que mostra a quem
// cuida da lista o pedido "Confira o preço". A marca sai quando a pessoa confirma o preço ou salva o desejo.
// Suspeito = preço digitado abaixo de R$ 30, em desejo ativo criado antes da correção, diferente do preço lido na loja
// e sem centavos típicos de etiqueta (19,90). Reverter: ALTER TABLE wishes DROP COLUMN price_check.
return [
    <<<'SQL'
    ALTER TABLE wishes ADD COLUMN price_check TINYINT(1) NOT NULL DEFAULT 0 AFTER manual_currency
    SQL,
    <<<'SQL'
    UPDATE wishes w
       SET w.price_check = 1
     WHERE w.status = 'active' AND w.manual_currency = 'BRL' AND w.manual_price_cents BETWEEN 1 AND 2999
       AND w.created_at < '2026-12-25 08:30:00'
       AND NOT (w.manual_price_cents >= 1000 AND MOD(w.manual_price_cents, 100) IN (90, 95, 99))
       AND NOT EXISTS (SELECT 1 FROM offers o WHERE o.wish_id = w.id AND o.price_cents = w.manual_price_cents)
    SQL,
];

<?php
// Revisão de 25/12/2026.
// 1) Desejo com mais de uma loja "principal" aparecia repetido na lista: fica só a mais recente.
// 2) Desejo ativo com link mas sem nenhuma loja (a loja não deixou ler a página, ou o link foi digitado):
//    a família não via o endereço. O link passa a constar em "Onde comprar", sem preço.
return [
    <<<'SQL'
    UPDATE offers o
      JOIN (SELECT wish_id, MAX(id) AS keep_id FROM offers WHERE is_primary = 1 GROUP BY wish_id HAVING COUNT(*) > 1) k ON k.wish_id = o.wish_id
       SET o.is_primary = 0
     WHERE o.is_primary = 1 AND o.id <> k.keep_id
    SQL,
    <<<'SQL'
    INSERT INTO offers (wish_id, url, url_hash, price_kind, source, is_primary)
    SELECT w.id, w.source_url, w.source_url_hash, 'unknown', 'manual', 1
      FROM wishes w
     WHERE w.status = 'active' AND w.source_url IS NOT NULL AND w.source_url_hash IS NOT NULL
       AND NOT EXISTS (SELECT 1 FROM offers o WHERE o.wish_id = w.id)
    SQL,
];

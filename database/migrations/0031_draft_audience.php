<?php
// Auditoria de UX (U02, 19/12/2026): o rascunho lembra a escolha de "quem vai ver" sem compartilhar de verdade.
// NULL = a pessoa ainda não escolheu (a tela usa o padrão: todos os grupos); '' = escolheu nenhum grupo;
// '3,7' = ids escolhidos. Só wish_shares dá acesso; esta coluna nunca é usada para mostrar o desejo a ninguém.
// Aditiva e compatível com o código anterior (que ignora a coluna). Reverter: ALTER TABLE wishes DROP COLUMN draft_groups.
return [
    <<<'SQL'
    ALTER TABLE wishes ADD COLUMN draft_groups VARCHAR(500) NULL DEFAULT NULL AFTER draft_version
    SQL,
];

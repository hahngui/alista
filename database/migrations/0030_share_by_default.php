<?php
// Acesso simples (19/12/2026, pedido de Gui): convite entra direto e desejo aparece para todos os grupos.
// 1) Pedidos de entrada ainda pendentes viram participação aprovada, com o perfil pessoal no grupo.
// 2) Todo desejo ativo passa a ser visto por todos os grupos ativos em que o perfil dele está.
//    Quem quiser esconder de algum grupo desmarca na edição do desejo.
return [
    <<<'SQL'
    UPDATE memberships SET status = 'approved', decided_at = UTC_TIMESTAMP(6)
     WHERE status = 'pending'
    SQL,
    <<<'SQL'
    INSERT IGNORE INTO group_profiles (group_id, profile_id, added_by)
    SELECT m.group_id, p.id, m.account_id
      FROM memberships m
      JOIN profiles p ON p.account_id = m.account_id AND p.kind = 'personal'
     WHERE m.status = 'approved'
    SQL,
    <<<'SQL'
    INSERT IGNORE INTO wish_shares (wish_id, group_id, shared_by)
    SELECT w.id, gp.group_id, COALESCE(w.author_account_id, gp.added_by)
      FROM wishes w
      JOIN group_profiles gp ON gp.profile_id = w.profile_id
      JOIN family_groups g ON g.id = gp.group_id AND g.status = 'active'
     WHERE w.status = 'active'
    SQL,
];

<?php
// E6, push: cada assinatura fica ligada à sessão que a ativou. Ao sair ou desconectar o aparelho,
// a assinatura é apagada e a conta anterior deixa de receber push ali (CA-72).
return [
    <<<'SQL'
    ALTER TABLE push_subscriptions
      ADD COLUMN session_id BIGINT UNSIGNED NULL AFTER account_id,
      ADD KEY ix_push_session (session_id)
    SQL,
];

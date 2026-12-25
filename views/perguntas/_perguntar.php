<?php
/**
 * Formulário de pergunta anônima, usado no desejo e no perfil de um familiar.
 * Variáveis: $askProfileId, $askWishId (ou null), $askName, $askBack, $csrf.
 */
use ALista\UI;
?>
<details class="al-disclosure" id="perguntar">
  <summary><?= UI::icon('message-circle-question', ['size' => 16]) ?> Perguntar sem se identificar</summary>
  <form method="post" action="/perguntas" class="al-form">
    <input type="hidden" name="_csrf" value="<?= $e($csrf) ?>">
    <input type="hidden" name="profile_id" value="<?= (int) $askProfileId ?>">
    <?php if ($askWishId): ?><input type="hidden" name="wish_id" value="<?= (int) $askWishId ?>"><?php endif ?>
    <input type="hidden" name="volta" value="<?= $e($askBack) ?>">
    <?= UI::textArea(['label' => 'Sua pergunta para ' . $askName, 'name' => 'pergunta', 'maxlength' => 500, 'rows' => 3, 'required' => true, 'placeholder' => $askWishId ? 'Ex.: Qual tamanho você usa?' : 'Ex.: Você prefere livro físico ou digital?']) ?>
    <?= UI::privacyNote(['text' => $askName . ' não verá seu nome. Evite se identificar no texto. A resposta chega nos seus avisos.']) ?>
    <?= UI::button(['label' => 'Enviar pergunta', 'type' => 'submit', 'variant' => 'secondary', 'size' => 'compact', 'attrs' => ['data-al-busy' => 'Enviando…']]) ?>
  </form>
</details>

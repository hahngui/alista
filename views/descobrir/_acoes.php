<?php
/** Botões de pesquisa de opções (PRD 6.3). Variáveis: $id (desejo), $allowSimilar, $csrf. */
use ALista\UI;
?>
<div class="al-actions al-actions--wrap">
  <form method="post" action="/desejos/<?= (int) $id ?>/opcoes" class="al-inline-form">
    <input type="hidden" name="_csrf" value="<?= $e($csrf) ?>"><input type="hidden" name="modo" value="buy">
    <?= UI::button(['label' => 'Ver opções de compra', 'type' => 'submit', 'variant' => 'ghost', 'size' => 'compact', 'icon' => 'search', 'attrs' => ['data-al-busy' => 'Pesquisando…']]) ?>
  </form>
  <?php if ($allowSimilar): ?>
  <form method="post" action="/desejos/<?= (int) $id ?>/opcoes" class="al-inline-form">
    <input type="hidden" name="_csrf" value="<?= $e($csrf) ?>"><input type="hidden" name="modo" value="similar">
    <?= UI::button(['label' => 'Encontrar algo parecido', 'type' => 'submit', 'variant' => 'ghost', 'size' => 'compact', 'icon' => 'shuffle', 'attrs' => ['data-al-busy' => 'Pesquisando…']]) ?>
  </form>
  <?php endif ?>
</div>

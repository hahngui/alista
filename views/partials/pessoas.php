<?php
/**
 * Pessoas da família em blocos grandes: um toque abre a lista da pessoa.
 * Variáveis: $people (id, display_name, kind), $volta (tela para o Voltar da lista).
 */
use ALista\UI;
?>
<ul class="al-people">
  <?php foreach ($people as $p): ?>
  <li>
    <a class="al-person" href="/familia/perfis/<?= (int) $p['id'] ?>?volta=<?= $e($volta) ?>">
      <?= UI::avatar(['name' => $p['display_name'], 'decorative' => true, 'size' => 'lg']) ?>
      <span class="al-person__name"><?= $e($p['display_name']) ?></span>
      <span class="al-person__cta">Ver lista <?= UI::icon('chevron-right') ?></span>
    </a>
  </li>
  <?php endforeach ?>
</ul>

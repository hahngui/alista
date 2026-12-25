<?php
/** Nova ideia privada (PRD 13.2). Variáveis: $recipient, $errors, $old, $csrf. */
use ALista\UI;

$v = static fn (string $k, mixed $d = '') => $old[$k] ?? $d;
$err = static fn (string $k): ?string => $errors[$k] ?? null;
?>
<header class="al-page-head">
  <?= UI::button(['label' => $backLabel($recipient['display_name']), 'variant' => 'ghost', 'icon' => 'arrow-left', 'href' => $back('/familia/perfis/' . (int) $recipient['id']), 'class' => 'al-back']) ?>
  <h1 class="al-page-title">Ideia para <?= $e($recipient['display_name']) ?></h1>
</header>
<form method="post" action="/vou-presentear/ideias" class="al-form">
  <input type="hidden" name="_csrf" value="<?= $e($csrf) ?>">
  <input type="hidden" name="profile_id" value="<?= (int) $recipient['id'] ?>">
  <?php require __DIR__ . '/_campos.php'; ?>
  <?= UI::privacyNote(['text' => 'A ideia não entra na lista de ' . $recipient['display_name'] . ' e não muda nada do que aparece lá.']) ?>
  <?= UI::button(['label' => 'Guardar ideia', 'type' => 'submit', 'attrs' => ['data-al-busy' => 'Guardando…']]) ?>
</form>

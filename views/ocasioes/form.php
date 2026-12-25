<?php
/** Criar ou editar ocasião (PRD 9). Variáveis: $action, $occasionId, $groupName, $profiles, $errors, $old, $csrf. */
use ALista\UI;

$v = static fn (string $k, mixed $d = '') => $old[$k] ?? $d;
$err = static fn (string $k): ?string => $errors[$k] ?? null;
$chosen = array_map('intval', (array) $v('participantes', []));
?>
<header class="al-page-head">
  <?= UI::button(['label' => $backLabel($occasionId ? 'Ocasião' : 'Datas'), 'variant' => 'ghost', 'icon' => 'arrow-left', 'href' => $back($occasionId ? '/ocasioes/' . $occasionId : '/ocasioes'), 'class' => 'al-back']) ?>
  <h1 class="al-page-title"><?= $occasionId ? 'Editar ocasião' : 'Nova ocasião' ?></h1>
</header>
<p class="al-section__text">Todo mundo de <?= $e($groupName) ?> vai ver esta data e pode receber lembretes.</p>
<form method="post" action="<?= $e($action) ?>" class="al-form">
  <input type="hidden" name="_csrf" value="<?= $e($csrf) ?>">
  <?= UI::textField(['label' => 'Nome', 'name' => 'name', 'value' => $v('name'), 'maxlength' => 120, 'required' => true, 'error' => $err('name'), 'placeholder' => 'Ex.: Natal na casa da vó']) ?>
  <?= UI::textField(['label' => 'Data', 'name' => 'date', 'mask' => 'data', 'value' => $v('date'), 'required' => true, 'error' => $err('date')]) ?>
  <?= UI::checkbox(['label' => 'Repete todo ano', 'name' => 'yearly', 'checked' => (bool) $v('yearly', false)]) ?>
  <div class="al-form__row" role="group" aria-label="Valor dos presentes">
    <?= UI::textField(['label' => 'Valor de', 'name' => 'budget_min', 'mask' => 'moeda', 'value' => $v('budget_min'), 'optional' => true, 'error' => $err('budget')]) ?>
    <?= UI::textField(['label' => 'Até', 'name' => 'budget_max', 'mask' => 'moeda', 'value' => $v('budget_max'), 'optional' => true]) ?>
  </div>
  <?= UI::textArea(['label' => 'Orientações', 'name' => 'notes', 'value' => $v('notes'), 'maxlength' => 1000, 'rows' => 3, 'optional' => true, 'placeholder' => 'Ex.: Chegar às 19h, cada um leva um prato.']) ?>
  <?php if ($profiles !== []): ?>
  <fieldset class="al-fieldset">
    <legend class="al-label">Quem participa <span class="al-label__opt">(opcional)</span></legend>
    <p class="al-help">A lista de quem você marcar aparece junto da data, para facilitar a escolha.</p>
    <?php foreach ($profiles as $p): ?>
      <?= UI::checkbox(['label' => $p['display_name'], 'name' => 'participantes[]', 'value' => (string) $p['id'], 'checked' => in_array($p['id'], $chosen, true)]) ?>
    <?php endforeach ?>
  </fieldset>
  <?php endif ?>
  <?= UI::button(['label' => $occasionId ? 'Salvar ocasião' : 'Criar ocasião', 'type' => 'submit', 'attrs' => ['data-al-busy' => 'Salvando…']]) ?>
</form>

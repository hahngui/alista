<?php
/** Novo amigo-secreto (PRD 12). Variáveis: $groupId, $profiles [id => nome], $errors, $old, $csrf. */
use ALista\UI;

$v = static fn (string $k, mixed $d = '') => $old[$k] ?? $d;
$err = static fn (string $k): ?string => $errors[$k] ?? null;
// Depois de um erro vale o que a pessoa marcou, mesmo que tenha desmarcado todo mundo.
$chosen = array_map('intval', (array) ($old !== [] ? ($old['perfis'] ?? []) : array_keys($profiles)));
?>
<header class="al-page-head">
  <?= UI::button(['label' => 'Grupo', 'variant' => 'ghost', 'icon' => 'arrow-left', 'href' => $back('/familia/grupos/' . (int) $groupId), 'class' => 'al-back']) ?>
  <h1 class="al-page-title">Novo amigo-secreto</h1>
</header>
<?php if (count($profiles) < 3): ?>
<?= UI::emptyState(['title' => 'Faltam pessoas no grupo.', 'text' => 'O amigo-secreto precisa de pelo menos três. Convide mais gente e volte aqui.', 'action' => ['label' => 'Convidar a família', 'href' => '/familia/grupos/' . (int) $groupId . '#convidar']]) ?>
<?php return; endif ?>
<form method="post" action="/familia/grupos/<?= (int) $groupId ?>/amigo-secreto" class="al-form">
  <input type="hidden" name="_csrf" value="<?= $e($csrf) ?>">
  <?= UI::textField(['label' => 'Nome', 'name' => 'name', 'value' => $v('name'), 'maxlength' => 120, 'required' => true, 'error' => $err('name'), 'placeholder' => 'Amigo-secreto de Natal']) ?>
  <div class="al-form__row">
    <?= UI::textField(['label' => 'Data da troca', 'name' => 'event_date', 'mask' => 'data', 'value' => $v('event_date'), 'optional' => true, 'error' => $err('event_date')]) ?>
    <?= UI::textField(['label' => 'Responder até', 'name' => 'accept_by', 'mask' => 'data', 'value' => $v('accept_by'), 'optional' => true, 'error' => $err('accept_by')]) ?>
  </div>
  <fieldset class="al-form__row">
    <legend class="al-label">Faixa de valor <span class="al-label__opt">(opcional)</span></legend>
    <?= UI::textField(['label' => 'De', 'name' => 'budget_min', 'mask' => 'moeda', 'value' => $v('budget_min')]) ?>
    <?= UI::textField(['label' => 'Até', 'name' => 'budget_max', 'mask' => 'moeda', 'value' => $v('budget_max'), 'error' => $err('budget_max')]) ?>
  </fieldset>
  <?= UI::textArea(['label' => 'Combinados', 'name' => 'rules', 'value' => $v('rules'), 'maxlength' => 1000, 'rows' => 3, 'optional' => true, 'placeholder' => 'Ex.: levar embrulhado, sem vale-presente.']) ?>
  <fieldset class="al-fieldset">
    <legend class="al-label">Quem participa</legend>
    <p class="al-help">Cada pessoa confirma. Quem cuida do perfil de outra pessoa confirma por ela.</p>
    <?php foreach ($profiles as $pid => $name): ?>
      <?= UI::checkbox(['label' => $name, 'name' => 'perfis[]', 'value' => (string) $pid, 'checked' => in_array((int) $pid, $chosen, true)]) ?>
    <?php endforeach ?>
    <?php if ($err('participants')): ?><p class="al-error"><?= UI::icon('circle-alert') ?><span><?= $e($err('participants')) ?></span></p><?php endif ?>
  </fieldset>
  <?= UI::checkbox(['label' => 'Duas pessoas não podem tirar uma à outra', 'name' => 'no_reciprocal', 'checked' => (bool) $v('no_reciprocal', false), 'help' => 'Se Ana tirar Beto, Beto não tira Ana.']) ?>
  <?= UI::privacyNote(['text' => 'Cada pessoa vê só quem tirou. Você vê quem confirmou, mas não quem tirou quem.']) ?>
  <?= UI::button(['label' => 'Criar e convidar', 'type' => 'submit', 'attrs' => ['data-al-busy' => 'Criando…']]) ?>
</form>

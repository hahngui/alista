<?php
/**
 * Novo presente coletivo (PRD 11). O destinatário não vê nada disto.
 * Variáveis: $wish (ou null), $available, $recipient, $errors, $old, $suggested, $csrf.
 */
use ALista\UI;

$v = static fn (string $k, mixed $d = '') => $old[$k] ?? $d;
$err = static fn (string $k): ?string => $errors[$k] ?? null;
?>
<header class="al-page-head">
  <?= UI::button(['label' => 'Voltar', 'variant' => 'ghost', 'icon' => 'arrow-left', 'href' => $back($wish ? '/desejos/' . (int) $wish['id'] : '/familia/perfis/' . (int) $recipient['id']), 'class' => 'al-back']) ?>
  <h1 class="al-page-title">Presente coletivo</h1>
</header>
<p class="al-section__text">Para <strong><?= $e($recipient['display_name']) ?></strong><?= $wish ? ': ' . $e($wish['title']) : '' ?>. Você organiza e convida; o dinheiro é combinado por fora.</p>

<form method="post" action="/coletivos" class="al-form">
  <input type="hidden" name="_csrf" value="<?= $e($csrf) ?>">
  <?php if ($wish): ?>
    <input type="hidden" name="wish_id" value="<?= (int) $wish['id'] ?>">
    <?php if ($available > 1): ?>
      <?= UI::quantityStepper(['label' => 'Quantas unidades o grupo vai dar?', 'name' => 'units', 'value' => (int) $v('units', 1), 'max' => $available, 'error' => $err('units')]) ?>
    <?php else: ?>
      <input type="hidden" name="units" value="1">
    <?php endif ?>
    <?= UI::textField(['label' => 'Nome do coletivo', 'name' => 'title', 'value' => $v('title', $wish['title']), 'maxlength' => 160, 'optional' => true]) ?>
  <?php else: ?>
    <input type="hidden" name="profile_id" value="<?= (int) $recipient['id'] ?>">
    <?= UI::textField(['label' => 'O que vocês vão dar?', 'name' => 'title', 'value' => $v('title'), 'maxlength' => 160, 'required' => true, 'error' => $err('title'), 'placeholder' => 'Ex.: Viagem de aniversário']) ?>
  <?php endif ?>
  <?= UI::textArea(['label' => 'Detalhes', 'name' => 'description', 'value' => $v('description'), 'maxlength' => 1500, 'rows' => 3, 'optional' => true]) ?>
  <div class="al-form__row">
    <?= UI::textField(['label' => 'Meta em reais', 'name' => 'goal', 'mask' => 'moeda', 'value' => $v('goal', $suggested), 'required' => true, 'error' => $err('goal'), 'help' => $suggested !== '' ? 'Sugerida pelo preço. Confira.' : null]) ?>
    <?= UI::textField(['label' => 'Prazo', 'name' => 'deadline', 'mask' => 'data', 'value' => $v('deadline'), 'optional' => true, 'error' => $err('deadline')]) ?>
  </div>
  <?= UI::select(['label' => 'Como contribuir', 'name' => 'mode', 'value' => $v('mode', 'free'), 'options' => ['free' => 'Cada um escolhe o valor', 'shares' => 'Cotas de valor fixo']]) ?>
  <div data-al-show-when="mode" data-al-show-value="shares">
    <?= UI::textField(['label' => 'Valor de cada cota', 'name' => 'share', 'mask' => 'moeda', 'value' => $v('share'), 'error' => $err('share'), 'help' => 'Só para "Cotas de valor fixo". Cada pessoa escolhe quantas cotas quer.']) ?>
  </div>
  <?= UI::textArea(['label' => 'Como pagar', 'name' => 'instructions', 'value' => $v('instructions'), 'maxlength' => 1000, 'rows' => 3, 'optional' => true, 'help' => 'Ex.: chave Pix e até quando pagar. Só quem participa vê.']) ?>
  <?= UI::checkbox(['label' => $wish ? 'Qualquer pessoa da família pode entrar' : 'Quem tiver o link pode entrar', 'name' => 'open_join', 'checked' => (bool) $v('open_join', false), 'help' => ($wish ? 'O convite aparece no desejo, menos para ' . $recipient['display_name'] . '.' : 'Só vale para quem é da família.') . ' Sem marcar, só entra quem você convidar.']) ?>
  <?= UI::privacyNote(['text' => $recipient['display_name'] . ' não vê o coletivo, quem participa nem quanto já foi juntado.']) ?>
  <?= UI::button(['label' => 'Criar coletivo', 'type' => 'submit', 'attrs' => ['data-al-busy' => 'Criando…']]) ?>
</form>

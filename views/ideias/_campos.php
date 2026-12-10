<?php
/** Campos comuns da ideia. Variáveis: $v (valor antigo), $err. */
use ALista\UI;
?>
<?= UI::textField(['label' => 'Qual é a ideia?', 'name' => 'title', 'value' => $v('title'), 'maxlength' => 160, 'required' => true, 'error' => $err('title'), 'placeholder' => 'Ex.: Aula de cerâmica']) ?>
<?= UI::textArea(['label' => 'Notas', 'name' => 'notes', 'value' => $v('notes'), 'maxlength' => 2000, 'rows' => 4, 'optional' => true]) ?>
<div class="al-form__row">
  <?= UI::textField(['label' => 'Orçamento', 'name' => 'budget', 'mask' => 'moeda', 'value' => $v('budget'), 'optional' => true, 'error' => $err('budget'), 'help' => 'Só quem participa da ideia vê.']) ?>
</div>

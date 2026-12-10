<?php
/** Nome e aniversário. Variáveis: $action, $profile, $csrf, $nameLabel. */
use ALista\UI;
use App\Core\Form;
$days = ['' => 'Dia'] + array_combine(range(1, 31), array_map('strval', range(1, 31)));
$months = ['' => 'Mês', 1 => 'janeiro', 'fevereiro', 'março', 'abril', 'maio', 'junho', 'julho', 'agosto', 'setembro', 'outubro', 'novembro', 'dezembro'];
?>
<form method="post" action="<?= $e($action) ?>" class="al-form">
  <?= Form::csrf($csrf) ?>
  <?= UI::textField(['label' => $nameLabel, 'name' => 'name', 'value' => $profile['display_name'], 'maxlength' => 80, 'required' => true]) ?>
  <fieldset class="al-form__row">
    <legend class="al-label">Aniversário <span class="al-label__opt">(opcional, sem o ano)</span></legend>
    <?= UI::select(['label' => 'Dia', 'name' => 'birth_day', 'options' => $days, 'value' => (string) ($profile['birth_day'] ?? '')]) ?>
    <?= UI::select(['label' => 'Mês', 'name' => 'birth_month', 'options' => $months, 'value' => (string) ($profile['birth_month'] ?? '')]) ?>
  </fieldset>
  <?= UI::button(['label' => 'Salvar', 'type' => 'submit', 'variant' => 'secondary']) ?>
</form>

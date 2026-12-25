<?php
/**
 * Conferir um código recebido por e-mail, já dentro da conta (trocar e-mail, excluir conta).
 * Sempre com saída: pedir outro código e cancelar.
 * Variáveis: $csrf, $codeAction, $codeLabel, $codeSubmit, $codeHelp, $error, $wait,
 * $resendAction, $resendFields (campos do reenvio), $cancelAction (POST) ou $cancelHref (link).
 */
use ALista\UI;
use App\Core\Form;
?>
<form method="post" action="<?= $e($codeAction) ?>" class="al-form al-code-form" novalidate>
  <?= Form::csrf($csrf) ?>
  <?= UI::textField(['label' => $codeLabel, 'name' => 'code', 'inputmode' => 'numeric', 'autocomplete' => 'one-time-code', 'maxlength' => 40, 'placeholder' => '000000', 'required' => true, 'error' => $error ?? null, 'help' => $codeHelp ?? 'O código tem 6 números e vale por 10 minutos. Confira também a caixa de spam.', 'attrs' => ['autofocus' => true]]) ?>
  <?= UI::button(['label' => $codeSubmit, 'type' => 'submit', 'attrs' => ['data-al-busy' => 'Conferindo…']]) ?>
</form>
<div class="al-actions al-code-alt">
  <form method="post" action="<?= $e($resendAction) ?>">
    <?= Form::csrf($csrf) ?>
    <?php foreach ($resendFields ?? [] as $k => $v): ?><input type="hidden" name="<?= $e($k) ?>" value="<?= $e($v) ?>"><?php endforeach ?>
    <?= UI::button(['label' => $wait > 0 ? "Reenviar código em {$wait}s" : 'Reenviar código', 'type' => 'submit', 'variant' => 'secondary', 'disabled' => $wait > 0, 'attrs' => ['data-al-countdown' => $wait > 0 ? (string) $wait : null]]) ?>
  </form>
  <?php if (isset($cancelAction)): ?>
  <form method="post" action="<?= $e($cancelAction) ?>"><?= Form::csrf($csrf) ?><?= UI::button(['label' => 'Cancelar', 'type' => 'submit', 'variant' => 'ghost']) ?></form>
  <?php else: ?>
  <?= UI::button(['label' => 'Cancelar', 'variant' => 'ghost', 'href' => $cancelHref]) ?>
  <?php endif ?>
</div>

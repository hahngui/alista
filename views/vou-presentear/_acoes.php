<?php
/**
 * Ações de um compromisso próprio (uma ou mais unidades iguais), usadas em Vou presentear e no detalhe do desejo.
 * Variáveis: $r (com id, status, units), $volta ('' = volta ao desejo), $giftName (nome de quem recebe), $csrfField.
 */
use ALista\UI;

$rid = (int) $r['id'];
$n = (int) ($r['units'] ?? 1);
$bought = $r['status'] === 'purchased';
$common = $csrfField . ($volta !== '' ? '<input type="hidden" name="volta" value="' . $e($volta) . '">' : '');
$all = $n > 1 ? '<input type="hidden" name="quantos" value="' . $n . '">' : '';
[$nextAct, $nextLabel, $nextIcon] = $bought ? ['entreguei', 'Já entreguei', 'package-check'] : ['comprei', 'Já comprei', 'shopping-bag'];
?>
<div class="al-row__actions">
<?php if ($r['status'] === 'delivered'): ?>
  <form method="post" action="/reservas/<?= $rid ?>/comprei" class="al-inline-form"><?= $common . $all ?><input type="hidden" name="desfazer" value="1"><?= UI::button(['label' => 'Ainda não entreguei', 'type' => 'submit', 'variant' => 'ghost', 'size' => 'compact']) ?></form>
<?php else: ?>
  <form method="post" action="/reservas/<?= $rid ?>/<?= $nextAct ?>" class="al-inline-form"><?= $common . $all ?><?= UI::button(['label' => $nextLabel, 'type' => 'submit', 'variant' => 'secondary', 'size' => 'compact', 'icon' => $nextIcon]) ?></form>
  <?php if ($bought): ?>
  <form method="post" action="/reservas/<?= $rid ?>/reservado" class="al-inline-form"><?= $common . $all ?><?= UI::button(['label' => 'Ainda não comprei', 'type' => 'submit', 'variant' => 'ghost', 'size' => 'compact']) ?></form>
  <?php endif ?>
  <?= UI::button(['label' => 'Desistir', 'variant' => 'ghost', 'size' => 'compact', 'attrs' => ['data-al-dialog-open' => 'liberar-' . $rid]]) ?>
  <?= UI::dialog([
      'id' => 'liberar-' . $rid,
      'title' => $bought ? 'Desistir de um presente já comprado?' : 'Desistir deste presente?',
      'text' => $bought
          ? 'Você marcou que já comprou. Se desistir, outra pessoa pode escolher o mesmo e você fica com a compra. Nada é cancelado na loja.'
          : 'O presente volta a ficar disponível para a família. ' . $giftName . ' não fica sabendo.',
      'content' => ($bought ? '<input type="hidden" name="confirmar_comprado" value="1">' : '')
          . ($n > 1 ? UI::quantityStepper(['label' => 'De quantas unidades?', 'name' => 'quantos', 'value' => $n, 'max' => $n]) : ''),
      'action' => '/reservas/' . $rid . '/liberar', 'hidden' => $common,
      'confirm' => ['label' => 'Desistir', 'variant' => $bought ? 'danger' : 'primary'], 'cancelLabel' => 'Voltar',
  ]) ?>
  <?php if ($n > 1): ?>
  <details class="al-disclosure al-disclosure--small">
    <summary><?= $bought ? 'Entreguei só uma parte' : 'Comprei só uma parte' ?></summary>
    <form method="post" action="/reservas/<?= $rid ?>/<?= $nextAct ?>" class="al-form">
      <?= $common ?>
      <?= UI::quantityStepper(['label' => 'Quantas?', 'name' => 'quantos', 'value' => 1, 'max' => $n - 1]) ?>
      <?= UI::button(['label' => 'Salvar', 'type' => 'submit', 'variant' => 'secondary', 'size' => 'compact']) ?>
    </form>
  </details>
  <?php endif ?>
<?php endif ?>
</div>

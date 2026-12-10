<?php
/**
 * Botão "Provocar" + diálogo com frases prontas. Cada frase é um link que abre o WhatsApp com a mensagem e o link.
 * Sem formulário: um toque e a pessoa só escolhe o contato no WhatsApp.
 * Variável: $tease = ['id', 'title', 'text', 'note', 'options' => [['label', 'href']], 'size'?].
 */
use ALista\UI;

if (empty($tease['options'])) {
    return;
}
$dlg = 'provocar-' . $tease['id'];
?>
<?= UI::button(['label' => 'Provocar', 'variant' => 'secondary', 'icon' => 'message-circle', 'size' => $tease['size'] ?? 'md', 'attrs' => ['data-al-dialog-open' => $dlg, 'aria-haspopup' => 'dialog']]) ?>
<dialog class="al-dialog al-tease-dialog" id="<?= $e($dlg) ?>" aria-labelledby="<?= $e($dlg) ?>-titulo" data-al-light-dismiss>
  <div class="al-dialog__body">
    <h2 class="al-dialog__title" id="<?= $e($dlg) ?>-titulo"><?= $e($tease['title']) ?></h2>
    <p class="al-dialog__text"><?= $e($tease['text']) ?></p>
    <ul class="al-tease-options">
      <?php foreach ($tease['options'] as $o): ?>
      <li><a class="al-tease-option" href="<?= $e($o['href']) ?>" target="_blank" rel="noopener noreferrer" data-al-tease><?= UI::icon('message-circle') ?><span><?= $e($o['label']) ?></span></a></li>
      <?php endforeach ?>
    </ul>
    <?php if (!empty($tease['note'])): ?><?= UI::privacyNote(['text' => $tease['note']]) ?><?php endif ?>
  </div>
  <div class="al-dialog__actions">
    <?= UI::button(['label' => 'Fechar', 'variant' => 'secondary', 'attrs' => ['data-al-dialog-close' => 'cancel']]) ?>
  </div>
</dialog>

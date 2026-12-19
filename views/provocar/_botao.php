<?php
/**
 * Botão "Provocar" + diálogo com frases prontas. Cada frase é um link que abre o WhatsApp com a mensagem e o link.
 * Sem formulário: um toque e a pessoa só escolhe o contato no WhatsApp.
 * Variável: $tease = ['id', 'title', 'text', 'scope'?, 'note'?, 'preview'?, 'button'?, 'variant'?, 'options' => [['label', 'href']], 'size'?].
 * U09: o alcance (quem vê o quê, mesmo sem conta) aparece antes das frases; "Ver prévia" usa a mesma página pública.
 */
use ALista\UI;

if (empty($tease['options'])) {
    return;
}
$dlg = 'provocar-' . $tease['id'];
?>
<?= UI::button(['label' => $tease['button'] ?? 'Provocar', 'variant' => $tease['variant'] ?? 'secondary', 'icon' => 'message-circle', 'size' => $tease['size'] ?? 'md', 'attrs' => ['data-al-dialog-open' => $dlg, 'aria-haspopup' => 'dialog']]) ?>
<dialog class="al-dialog al-tease-dialog" id="<?= $e($dlg) ?>" aria-labelledby="<?= $e($dlg) ?>-titulo" data-al-light-dismiss>
  <div class="al-dialog__body">
    <h2 class="al-dialog__title" id="<?= $e($dlg) ?>-titulo"><?= $e($tease['title']) ?></h2>
    <?php if (!empty($tease['scope'])): ?>
      <div class="al-tease-scope"><?= UI::icon('eye') ?><p><?= $e($tease['scope']) ?></p></div>
      <?php if (!empty($tease['preview'])): ?><p><a class="al-link" href="<?= $e($tease['preview']) ?>" target="_blank" rel="noopener">Ver a prévia que a pessoa vai ver</a></p><?php endif ?>
    <?php endif ?>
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

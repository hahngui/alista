<?php
/** Desligar e-mails pelo link do e-mail, sem login (PRD 15.1). Variáveis: $token, $label, $done, $csrf. */
use ALista\UI;
?>
<div class="al-public-narrow">
  <h1 class="al-page-title">Parar e-mails</h1>
  <?php if ($done): ?>
    <?= UI::alert(['tone' => 'success', 'message' => 'Pronto. Você não vai mais receber e-mails de ' . $label . '. Os avisos continuam na central do app.']) ?>
    <p><?= UI::link(['label' => 'Ver todas as preferências', 'href' => '/avisos/preferencias']) ?></p>
  <?php else: ?>
    <p class="al-section__text">Parar de receber e-mails de <?= $e($label) ?>? Os avisos continuam na central do app, e códigos de acesso sempre chegam.</p>
    <form method="post" action="/avisos/desligar/<?= $e($token) ?>" class="al-form">
      <input type="hidden" name="_csrf" value="<?= $e($csrf) ?>">
      <?= UI::button(['label' => 'Parar esses e-mails', 'type' => 'submit']) ?>
    </form>
  <?php endif ?>
</div>

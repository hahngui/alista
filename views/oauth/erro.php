<?php use ALista\UI; ?>
<div class="al-auth">
<?= UI::logo(['layout' => 'horizontal']) ?>
<h1 class="al-auth__title">Não deu para conectar</h1>
<p class="al-auth__text"><?= $e($message) ?></p>
<?= UI::button(['label' => 'Ir para A Lista', 'href' => '/', 'variant' => 'secondary']) ?>
</div>

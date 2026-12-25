<?php use ALista\UI; ?>
<div class="al-auth">
<a class="al-auth__home" href="/" aria-label="A Lista, ir para o início"><?= UI::logo(['layout' => 'horizontal', 'label' => null]) ?></a>
<h1 class="al-auth__title">Não deu para conectar</h1>
<p class="al-auth__text"><?= $e($message) ?></p>
<?= UI::button(['label' => 'Ir para A Lista', 'href' => '/', 'variant' => 'secondary']) ?>
</div>

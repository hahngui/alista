<?php use ALista\UI; ?>
<div class="al-auth">
  <?= UI::logo(['layout' => 'horizontal']) ?>
  <h1 class="al-auth__title">Este desejo não está mais na lista</h1>
  <p class="al-auth__text">Pode ser que já tenha sido recebido ou que a pessoa tenha tirado da lista. Peça um link novo para quem mandou.</p>
  <?= UI::button(['label' => 'Ir para A Lista', 'href' => '/', 'variant' => 'secondary']) ?>
</div>

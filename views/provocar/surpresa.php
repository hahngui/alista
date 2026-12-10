<?php
/** Prévia genérica mandada por quem presenteia: não diz qual presente, nem de qual lista. Variáveis: $loggedIn. */
use ALista\UI;
?>
<div class="al-auth al-tease">
  <?= UI::logo(['layout' => 'horizontal']) ?>
  <p class="al-eyebrow">Surpresa</p>
  <h1 class="al-auth__title">Alguém já escolheu seu presente 🎁</h1>
  <p class="al-auth__text">E não adianta procurar: em A Lista você nunca descobre o que foi escolhido, nem por quem. Aproveite e deixe sua lista em dia, assim a família sempre acerta.</p>
  <?= UI::button(['label' => $loggedIn ? 'Ver minha lista' : 'Fazer minha lista', 'href' => $loggedIn ? '/minha-lista' : '/entrar', 'icon' => 'gift', 'block' => true]) ?>
</div>

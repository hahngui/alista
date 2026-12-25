<?php
/** Prévia genérica mandada por quem presenteia: não diz qual presente, nem de qual lista. Variáveis: $loggedIn. */
use ALista\UI;
?>
<div class="al-auth al-tease">
  <a class="al-auth__home" href="/" aria-label="A Lista, ir para o início"><?= UI::logo(['layout' => 'horizontal', 'label' => null]) ?></a>
  <p class="al-eyebrow">Surpresa</p>
  <h1 class="al-auth__title">Alguém já escolheu seu presente</h1>
  <p class="al-auth__text">E não adianta procurar: em A Lista você nunca descobre o que foi escolhido, nem por quem. Aproveite e deixe sua lista em dia, assim a família sempre acerta.</p>
  <?= UI::button(['label' => $loggedIn ? 'Ver minha lista' : 'Fazer minha lista', 'href' => $loggedIn ? '/minha-lista' : '/entrar', 'icon' => 'gift', 'block' => true]) ?>
</div>

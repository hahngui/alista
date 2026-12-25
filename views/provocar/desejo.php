<?php
/**
 * Prévia pública de um desejo mandado pelo dono (provocação). Só nome, título e foto: nunca reserva, preço ou loja.
 * Variáveis: $wish, $token, $first, $loggedIn.
 */
use ALista\UI;
$volta = '/entrar?volta=' . rawurlencode('/desejos/' . (int) $wish['id']);
?>
<div class="al-auth al-tease">
  <a class="al-auth__home" href="/" aria-label="A Lista, ir para o início"><?= UI::logo(['layout' => 'horizontal', 'label' => null]) ?></a>
  <p class="al-eyebrow">Lista de <?= $e($first) ?></p>
  <div class="al-tease__card">
    <?php if ($wish['media_id'] !== null): ?>
      <img class="al-tease__img" src="/p/<?= $e($token) ?>/imagem" alt="">
    <?php else: ?>
      <div class="al-tease__img al-tease__img--icon"><?= UI::icon('produto-presente', ['size' => 72]) ?></div>
    <?php endif ?>
    <h1 class="al-auth__title"><?= $e($wish['title']) ?></h1>
  </div>
  <?php if ($loggedIn): ?>
    <p class="al-auth__text">Este desejo está num grupo da família de <?= $e($first) ?> do qual você ainda não participa. Peça um convite para <?= $e($first) ?> e depois é só tocar no link de novo.</p>
    <?= UI::button(['label' => 'Ir para o início', 'href' => '/inicio', 'variant' => 'secondary', 'block' => true]) ?>
  <?php else: ?>
    <p class="al-auth__text">Entre para ver os detalhes e dizer que você vai dar este presente. <?= $e($first) ?> nunca fica sabendo quem escolheu.</p>
    <?= UI::button(['label' => 'Quero dar esse presente', 'href' => $volta, 'icon' => 'gift', 'block' => true]) ?>
    <p class="al-auth__text al-tease__small">Ainda não está no grupo da família? Peça um convite para <?= $e($first) ?>.</p>
  <?php endif ?>
</div>

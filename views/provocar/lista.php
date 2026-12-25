<?php
/**
 * Prévia pública da lista mandada pelo dono (provocação). Só títulos e fotos dos desejos compartilhados.
 * Variáveis: $list, $first, $loggedIn.
 */
use ALista\UI;
$volta = '/entrar?volta=' . rawurlencode('/familia/perfis/' . (int) $list['profile_id']);
?>
<div class="al-auth al-tease">
  <a class="al-auth__home" href="/" aria-label="A Lista, ir para o início"><?= UI::logo(['layout' => 'horizontal', 'label' => null]) ?></a>
  <h1 class="al-auth__title">Os presentes que <?= $e($first) ?> quer ganhar</h1>
  <ul class="al-tease__grid">
    <?php foreach ($list['items'] as $it): ?>
    <li>
      <?php if ($it['has_image']): ?>
        <img class="al-tease__img" src="/p/<?= $e($it['token']) ?>/imagem" alt="" loading="lazy">
      <?php else: ?>
        <div class="al-tease__img al-tease__img--icon"><?= UI::icon('produto-presente', ['size' => 48]) ?></div>
      <?php endif ?>
      <span><?= $e($it['title']) ?></span>
    </li>
    <?php endforeach ?>
  </ul>
  <?php if ($list['total'] > count($list['items'])): ?>
    <p class="al-auth__text">E mais <?= (int) ($list['total'] - count($list['items'])) ?> na lista.</p>
  <?php endif ?>
  <?php if ($loggedIn): ?>
    <p class="al-auth__text">Esta lista está num grupo da família de <?= $e($first) ?> do qual você ainda não participa. Peça um convite para <?= $e($first) ?>.</p>
    <?= UI::button(['label' => 'Ir para o início', 'href' => '/inicio', 'variant' => 'secondary', 'block' => true]) ?>
  <?php else: ?>
    <p class="al-auth__text">Entre para escolher um presente. <?= $e($first) ?> nunca fica sabendo quem escolheu o quê.</p>
    <?= UI::button(['label' => 'Escolher um presente', 'href' => $volta, 'icon' => 'gift', 'block' => true]) ?>
    <p class="al-auth__text al-tease__small">Ainda não está no grupo da família? Peça um convite para <?= $e($first) ?>.</p>
  <?php endif ?>
</div>

<?php use ALista\UI; ?>
<h1 class="al-page-title">Família</h1>

<?php foreach ($pending as $g): ?>
<?= UI::alert(['title' => 'Aguardando aprovação', 'message' => 'Seu pedido para entrar em ' . $g['name'] . ' está com os administradores do grupo.']) ?>
<?php endforeach ?>

<section class="al-section" aria-labelledby="grupos">
  <h2 id="grupos">Grupos</h2>
  <?php if ($approved === []): ?>
    <?= UI::emptyState(['title' => 'Você ainda não está em um grupo.', 'text' => 'Crie um grupo e convide sua família pelo link, ou peça a alguém da família um convite.', 'action' => ['label' => 'Criar um grupo', 'href' => '/familia/grupos/novo']]) ?>
  <?php else: ?>
    <?php foreach ($approved as $g): ?>
      <?= UI::groupRow(['name' => $g['name'], 'href' => '/familia/grupos/' . $g['id'], 'meta' => $g['members'] . ((int) $g['members'] === 1 ? ' pessoa' : ' pessoas') . ((int) $g['pending'] > 0 ? ' · ' . $g['pending'] . ' pedido(s) de entrada' : '')]) ?>
    <?php endforeach ?>
    <div class="al-actions"><?= UI::button(['label' => 'Criar outro grupo', 'href' => '/familia/grupos/novo', 'variant' => 'secondary', 'icon' => 'plus']) ?></div>
  <?php endif ?>
</section>

<section class="al-section" aria-labelledby="administrados">
  <h2 id="administrados">Perfis que você organiza</h2>
  <p class="al-section__text">Para quem não tem conta, como uma criança, ou para quem pediu ajuda com a lista.</p>
  <?php if ($managed === []): ?>
    <?= UI::button(['label' => 'Criar perfil administrado', 'href' => '/meu-perfil/perfis#novo', 'variant' => 'secondary', 'icon' => 'plus']) ?>
  <?php else: ?>
    <?php foreach ($managed as $p): ?>
      <?= UI::groupRow(['name' => $p['display_name'], 'href' => '/meu-perfil/perfis/' . $p['id'], 'meta' => 'Perfil administrado']) ?>
    <?php endforeach ?>
  <?php endif ?>
</section>

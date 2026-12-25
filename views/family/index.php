<?php use ALista\UI; ?>
<h1 class="al-page-title">Família</h1>

<?php foreach ($pending as $g): ?>
<?= UI::alert(['title' => 'Aguardando aprovação', 'message' => 'Seu pedido para entrar em ' . $g['name'] . ' está com os administradores do grupo.']) ?>
<?php endforeach ?>

<?php if ($approved === []): ?>
  <?= UI::emptyState(['title' => 'Você ainda não está em um grupo.', 'text' => 'Crie um grupo e mande o convite pelo WhatsApp, ou peça um convite a alguém da família.', 'action' => ['label' => 'Criar um grupo', 'href' => '/familia/grupos/novo', 'icon' => 'plus']]) ?>
<?php else: ?>
<section class="al-section" aria-labelledby="pessoas">
  <h2 id="pessoas">Listas de cada um</h2>
  <?php if ($people === []): ?>
    <p class="al-section__text">Ainda não tem mais ninguém. Mande o convite para a família.</p>
    <?= UI::button(['label' => 'Convidar a família', 'href' => '/familia/grupos/' . (int) $approved[0]['id'] . '#convidar', 'icon' => 'message-circle']) ?>
  <?php else: ?>
    <?php $volta = '/familia'; require __DIR__ . '/../partials/pessoas.php'; ?>
  <?php endif ?>
</section>

<section class="al-section" aria-labelledby="grupos">
  <h2 id="grupos"><?= count($approved) === 1 ? 'Seu grupo' : 'Seus grupos' ?></h2>
  <?php foreach ($approved as $g): ?>
    <?= UI::groupRow(['name' => $g['name'], 'href' => '/familia/grupos/' . $g['id'], 'meta' => $g['members'] . ((int) $g['members'] === 1 ? ' pessoa' : ' pessoas') . ((int) $g['pending'] > 0 ? ' · ' . $g['pending'] . ((int) $g['pending'] === 1 ? ' pedido de entrada' : ' pedidos de entrada') : '') . (in_array($g['role'], ['owner', 'admin'], true) ? ' · convidar, datas, amigo-secreto' : ' · participantes, datas, amigo-secreto')]) ?>
  <?php endforeach ?>
</section>
<?php endif ?>

<details class="al-more-details al-more-details--section">
  <summary>Mais opções</summary>
  <?php if ($approved !== []): ?>
  <p><?= UI::button(['label' => 'Criar outro grupo', 'href' => '/familia/grupos/novo', 'variant' => 'secondary', 'icon' => 'plus']) ?></p>
  <?php endif ?>
  <h3 class="al-subtitle">Perfis que você organiza</h3>
  <p class="al-section__text">Para quem não tem conta, como uma criança ou a vó, você cuida da lista por ela.</p>
  <?php foreach ($managed as $p): ?>
    <?= UI::groupRow(['name' => $p['display_name'], 'href' => '/meu-perfil/perfis/' . $p['id'], 'meta' => 'Lista, gostos e grupos']) ?>
  <?php endforeach ?>
  <p><?= UI::button(['label' => 'Criar perfil para alguém', 'href' => '/meu-perfil/perfis#novo', 'variant' => 'secondary', 'icon' => 'plus']) ?></p>
</details>

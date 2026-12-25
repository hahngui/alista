<?php
/**
 * Ideias para surpreender (PRD 13.2): ficam fora da lista de quem vai receber.
 * Variáveis: $ideas, $people, $csrf.
 */
use ALista\UI;

$byPerson = [];
foreach ($ideas as $i) { $byPerson[(int) $i['recipient_profile_id']][] = $i; }
?>
<header class="al-page-head">
  <?= UI::button(['label' => $archived ? 'Ideias' : 'Vou presentear', 'variant' => 'ghost', 'icon' => 'arrow-left', 'href' => $archived ? '/vou-presentear/ideias' : $back('/vou-presentear'), 'class' => 'al-back']) ?>
</header>
<div class="al-flow">
<h1 class="al-page-title"><?= $archived ? 'Ideias arquivadas' : 'Ideias para surpreender' ?></h1>
<p class="al-section__text"><?= $archived ? 'Abra uma ideia para reabrir.' : 'Guarde ideias de presente que não estão na lista de ninguém. Quem vai receber nunca vê.' ?></p>

<?php if ($ideas === []): ?>
  <?= UI::emptyState($archived ? ['title' => 'Nenhuma ideia arquivada.', 'text' => 'As ideias que você arquivar ficam aqui.'] : ['title' => 'Nenhuma ideia guardada.', 'text' => 'Escolha para quem é a ideia e anote o que pensou, com links, imagens e orçamento.']) ?>
<?php endif ?>
<?php foreach ($byPerson as $rows): $name = $rows[0]['recipient_name']; ?>
<section class="al-section">
  <h2>Para <?= $e($name) ?></h2>
  <ul class="al-rows">
    <?php foreach ($rows as $i): ?>
    <li class="al-row" data-al-href="/vou-presentear/ideias/<?= (int) $i['id'] ?>">
      <div class="al-row__text">
        <a href="/vou-presentear/ideias/<?= (int) $i['id'] ?>"><strong><?= $e($i['title']) ?></strong></a>
        <small><?= $e(implode(' · ', array_filter([
            $i['budget_cents'] !== null ? 'até ' . UI::money((int) $i['budget_cents'] / 100, (string) ($i['currency'] ?: 'BRL')) : null,
            $i['status'] === 'done' ? 'Já dada' : null,
            $i['linked_wish_id'] ? 'Ligada a um desejo da lista' : null,
        ]))) ?></small>
      </div>
    </li>
    <?php endforeach ?>
  </ul>
</section>
<?php endforeach ?>

<?php if ($archivedCount > 0 && !$archived): ?><p><?= UI::link(['label' => 'Ver arquivadas (' . $archivedCount . ')', 'href' => '/vou-presentear/ideias?ver=arquivadas']) ?></p><?php endif ?>
<?php if ($people !== [] && !$archived): ?>
<section class="al-section">
  <h2>Nova ideia para…</h2>
  <ul class="al-rows">
    <?php foreach ($people as $p): ?>
    <li class="al-row">
      <div class="al-row__main"><?= UI::avatar(['name' => $p['display_name'], 'size' => 'sm', 'decorative' => true]) ?><strong><?= $e($p['display_name']) ?></strong></div>
      <?= UI::link(['label' => 'Anotar ideia', 'href' => '/vou-presentear/ideias/nova?perfil=' . (int) $p['id'] . '&volta=/vou-presentear/ideias']) ?>
    </li>
    <?php endforeach ?>
  </ul>
</section>
<?php endif ?>
</div>

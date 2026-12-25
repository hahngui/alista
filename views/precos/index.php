<?php
/** Preços acompanhados (PRD 14). Variáveis: $watches, $csrf. */
use ALista\UI;

$csrfField = '<input type="hidden" name="_csrf" value="' . $e($csrf) . '">';
$fmtDate = static fn (string $d) => date('d/m', strtotime($d . ' UTC'));
?>
<header class="al-page-head">
  <?= UI::button(['label' => 'Meu perfil', 'variant' => 'ghost', 'icon' => 'arrow-left', 'href' => $back('/meu-perfil'), 'class' => 'al-back']) ?>
</header>
<h1 class="al-page-title">Preços acompanhados</h1>
<?php if ($watches === []): ?>
  <?= UI::emptyState(['title' => 'Você não acompanha nenhum preço.', 'text' => 'Em um desejo com loja cadastrada, toque em "Acompanhar preço".']) ?>
<?php endif ?>
<?php foreach ($watches as $w): $wid = (int) $w['id'];
    $points = [];
    foreach (array_reverse($w['history']) as $h) {
        $same = $h['ok'] && $h['price_cents'] !== null && ($w['currency'] === null || $h['currency'] === $w['currency']);
        $points[] = ['date' => $fmtDate((string) $h['observed_at']), 'amount' => $same ? (int) $h['price_cents'] / 100 : null];
    }
    $lastObs = $w['history'][0] ?? null;
    if ($points === [] && $w['offer_cents'] !== null) {
        $points[] = ['date' => 'cadastro', 'amount' => (int) $w['offer_cents'] / 100];
    }
?>
<section class="al-section" id="acompanhamento-<?= $wid ?>">
  <h2><?= $w['has_access'] ? '<a class="al-title-link" href="/desejos/' . (int) $w['wish_id'] . '">' . $e($w['wish_title']) . '</a>' : $e($w['wish_title']) ?></h2>
  <p class="al-section__text">Para <?= $e($w['profile_name']) ?><?= $w['variant_label'] ? ' · ' . $e($w['variant_label']) : '' ?></p>
  <?php if (!$w['has_access']): ?><?= UI::alert(['tone' => 'info', 'message' => 'Você não tem mais acesso a este desejo. Não enviaremos avisos.']) ?><?php endif ?>
  <?= UI::priceHistory([
      'points' => $points, 'currency' => (string) ($w['currency'] ?: ($w['offer_currency'] ?: 'BRL')),
      'store' => $w['merchant_name'] ?: ($w['merchant_domain'] ?: parse_url((string) $w['url'], PHP_URL_HOST)),
      'target' => $w['mode'] === 'target' && $w['target_cents'] !== null ? (int) $w['target_cents'] / 100 : null,
      'checkedAt' => $lastObs ? 'em ' . $fmtDate((string) $lastObs['observed_at']) : null,
      'stale' => $lastObs !== null && !$lastObs['ok'], 'paused' => !$w['active'],
      'unavailable' => $lastObs !== null && $lastObs['ok'] && $lastObs['availability'] === 'out_of_stock',
  ]) ?>
  <p class="al-help"><?= $e(match ($w['mode']) { 'drop' => 'Avisar quando cair ' . (int) $w['drop_percent'] . '%', 'restock' => 'Avisar quando voltar ao estoque', default => 'Avisar quando chegar a ' . UI::money((int) $w['target_cents'] / 100, (string) ($w['currency'] ?: 'BRL')) }) ?><?= $w['channel'] === 'email' ? ', também por e-mail' : '' ?>.</p>
  <div class="al-row__actions">
    <?php if ($w['has_access']): ?><?= UI::button(['label' => 'Mudar aviso', 'variant' => 'ghost', 'size' => 'compact', 'icon' => 'pencil', 'href' => '/precos/novo?oferta=' . (int) $w['offer_id'] . '&volta=/precos']) ?><?php endif ?>
    <?= UI::button(['label' => 'Abrir loja', 'variant' => 'ghost', 'size' => 'compact', 'iconEnd' => 'external-link', 'href' => $w['url'], 'attrs' => ['target' => '_blank', 'rel' => 'noopener noreferrer nofollow']]) ?>
    <form method="post" action="/precos/<?= $wid ?>/<?= $w['active'] ? 'pausar' : 'retomar' ?>" class="al-inline-form"><?= $csrfField ?><?= UI::button(['label' => $w['active'] ? 'Pausar' : 'Retomar', 'type' => 'submit', 'variant' => 'ghost', 'size' => 'compact']) ?></form>
    <form method="post" action="/precos/<?= $wid ?>/remover" class="al-inline-form"><?= $csrfField ?><?= UI::button(['label' => 'Parar de acompanhar', 'type' => 'submit', 'variant' => 'ghost', 'size' => 'compact']) ?></form>
  </div>
</section>
<?php endforeach ?>

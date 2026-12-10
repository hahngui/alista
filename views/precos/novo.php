<?php
/** Configurar acompanhamento (PRD 14). Variáveis: $offer, $latest, $errors, $old, $csrf. */
use ALista\UI;
use App\Services\PriceService;

$v = static fn (string $k, mixed $d = '') => $old[$k] ?? $d;
$err = static fn (string $k): ?string => $errors[$k] ?? null;
$cents = $latest['price_cents'] ?? $offer['price_cents'];
$cur = (string) ($latest['currency'] ?? $offer['currency'] ?? 'BRL');
$store = $offer['merchant_name'] ?: ($offer['merchant_domain'] ?: parse_url((string) $offer['url'], PHP_URL_HOST));
?>
<header class="al-page-head">
  <?= UI::button(['label' => 'Voltar ao desejo', 'variant' => 'ghost', 'icon' => 'arrow-left', 'href' => $back('/desejos/' . (int) $offer['wish_id']), 'class' => 'al-back']) ?>
</header>
<h1 class="al-page-title">Acompanhar preço</h1>
<p class="al-section__text"><?= $e($offer['wish_title']) ?> em <?= $e($store) ?><?= $offer['variant_label'] ? ' · ' . $e($offer['variant_label']) : '' ?></p>
<p class="al-section__text"><?= $cents !== null ? 'Último preço conhecido: ' . $e(UI::money((int) $cents / 100, $cur)) : 'Ainda sem preço lido nesta loja.' ?></p>
<form method="post" action="/precos" class="al-form">
  <input type="hidden" name="_csrf" value="<?= $e($csrf) ?>">
  <input type="hidden" name="oferta" value="<?= (int) $offer['id'] ?>">
  <?= UI::select(['label' => 'Avisar', 'name' => 'mode', 'value' => (string) $v('mode', 'target'), 'options' => PriceService::MODES, 'error' => $err('mode')]) ?>
  <?= UI::textField(['label' => 'Valor-alvo', 'name' => 'target', 'mask' => $cur === 'BRL' ? 'moeda' : null, 'value' => $v('target'), 'optional' => true, 'error' => $err('target'), 'help' => 'Para "Quando chegar a um valor". Comparamos só na mesma moeda e condição de pagamento.']) ?>
  <?= UI::select(['label' => 'Queda', 'name' => 'percent', 'value' => (string) $v('percent', '10'), 'options' => ['5' => '5%', '10' => '10%', '15' => '15%', '20' => '20%', '30' => '30%'], 'error' => $err('percent'), 'help' => 'Para "Quando cair uma porcentagem", a partir do preço de hoje.']) ?>
  <?= UI::select(['label' => 'Como avisar', 'name' => 'channel', 'value' => (string) $v('channel', 'app'), 'options' => ['app' => 'Só nos avisos do app', 'email' => 'Nos avisos e por e-mail']]) ?>
  <?= UI::privacyNote(['text' => 'Só você vê este acompanhamento. Ninguém da família, nem quem pediu o presente, fica sabendo.']) ?>
  <?= UI::button(['label' => 'Acompanhar', 'type' => 'submit', 'icon' => 'trending-down']) ?>
</form>
<p class="al-help">Consultamos a loja uma vez por dia. Não é tempo real e nem toda loja permite a leitura.</p>

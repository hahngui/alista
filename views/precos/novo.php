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
<?php $seenAt = !empty($latest['observed_at']) ? date('d/m/Y', strtotime((string) $latest['observed_at'])) : null; ?>
<p class="al-section__text"><?= $cents !== null ? 'Último preço observado na loja: ' . $e(UI::money((int) $cents / 100, $cur)) . ($seenAt ? ' em ' . $e($seenAt) : '') : 'Ainda sem preço lido nesta loja. Por enquanto, só dá para avisar quando voltar ao estoque.' ?></p>
<form method="post" action="/precos" class="al-form">
  <input type="hidden" name="_csrf" value="<?= $e($csrf) ?>">
  <input type="hidden" name="oferta" value="<?= (int) $offer['id'] ?>">
  <?= UI::select(['label' => 'Avisar', 'name' => 'mode', 'value' => (string) $v('mode', 'target'), 'options' => PriceService::MODES, 'error' => $err('mode')]) ?>
  <?php // U26: cada modo pede só o que usa. Sem JS os dois aparecem, rotulados; o servidor ignora o que não vale. ?>
  <div data-al-show-when="mode" data-al-show-value="target">
    <?= UI::textField(['label' => 'Avisar quando chegar a (' . $cur . ')', 'name' => 'target', 'mask' => $cur === 'BRL' ? 'moeda' : null, 'value' => $v('target'), 'error' => $err('target'), 'help' => 'Só para "Quando chegar a um valor". Comparamos na mesma moeda e condição de pagamento.']) ?>
  </div>
  <div data-al-show-when="mode" data-al-show-value="drop">
    <?= UI::select(['label' => 'Avisar quando cair', 'name' => 'percent', 'value' => (string) $v('percent', '10'), 'options' => ['5' => '5%', '10' => '10%', '15' => '15%', '20' => '20%', '30' => '30%'], 'error' => $err('percent'), 'help' => 'Só para "Quando cair uma porcentagem". ' . ($cents !== null ? 'A base é ' . UI::money((int) $cents / 100, $cur) . ($seenAt ? ', preço de ' . $seenAt : '') . '.' : 'Sem um preço lido não dá para medir a queda.')]) ?>
  </div>
  <?= UI::select(['label' => 'Como avisar', 'name' => 'channel', 'value' => (string) $v('channel', 'app'), 'options' => ['app' => 'Só nos avisos do app', 'email' => 'Nos avisos e por e-mail']]) ?>
  <?= UI::privacyNote(['text' => 'Só você vê este acompanhamento. Ninguém da família, nem quem pediu o presente, fica sabendo.']) ?>
  <?= UI::button(['label' => 'Acompanhar', 'type' => 'submit', 'icon' => 'trending-down']) ?>
</form>
<p class="al-help">Consultamos a loja uma vez por dia. Não é tempo real e nem toda loja permite a leitura.</p>

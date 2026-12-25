<?php
/**
 * "Confira o preço": preços antigos que podem ter sido gravados sem os zeros (migração 0034).
 * Só para quem cuida da lista; quem presenteia nunca vê. Variáveis: $priceChecks, $priceCheckReturn, $csrf.
 */
use ALista\UI;
use App\Services\Import\Money;

$one = count($priceChecks) === 1;
?>
<section class="al-price-check" aria-labelledby="confira-preco">
  <h2 id="confira-preco"><?= $one ? 'Confira o preço' : 'Confira estes preços' ?></h2>
  <p class="al-section__text">Uma falha antiga, já corrigida, podia guardar R$ 300 como R$ 3,00. <?= $one ? 'Este preço está certo?' : 'Estes preços estão certos?' ?></p>
  <ul class="al-rows">
    <?php foreach ($priceChecks as $p): $pid = (int) $p['id']; $label = Money::format((int) $p['manual_price_cents'], (string) $p['manual_currency']); ?>
    <li class="al-row">
      <div class="al-row__text"><strong><?= $e($p['title']) ?></strong><small><?= $e($label) ?></small></div>
      <div class="al-row__actions">
        <?= UI::button(['label' => 'Corrigir', 'icon' => 'pencil', 'variant' => 'secondary', 'href' => '/desejos/' . $pid . '/editar#f-price', 'attrs' => ['aria-label' => 'Corrigir o preço de ' . $p['title']]]) ?>
        <form method="post" action="/desejos/<?= $pid ?>/preco-certo" class="al-inline-form">
          <input type="hidden" name="_csrf" value="<?= $e($csrf) ?>"><input type="hidden" name="volta" value="<?= $e($priceCheckReturn) ?>">
          <?= UI::button(['label' => 'Está certo', 'type' => 'submit', 'variant' => 'ghost', 'attrs' => ['aria-label' => 'Está certo: ' . $p['title'] . ', ' . $label]]) ?>
        </form>
      </div>
    </li>
    <?php endforeach ?>
  </ul>
</section>

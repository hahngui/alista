<?php
/**
 * Detalhe do desejo para quem presenteia (PRD 3.1, 8). Mostra só disponibilidade reduzida:
 * "Já foi escolhido" para unidades ocupadas, nunca quem escolheu. Os compromissos do próprio leitor aparecem à parte.
 * Variáveis: $wish (WishProjection::forGiver + extras), $manualPrice, $offers, $media, $recipient, $mine, $idem, $csrf.
 */
use ALista\UI;
use App\Services\WishInput;
use App\Services\WishPresenter;

$id = (int) $wish['id'];
$csrfField = '<input type="hidden" name="_csrf" value="' . $e($csrf) . '">';
$name = (string) $recipient['display_name'];
$main = $media[0] ?? null;
$variant = implode(' · ', array_filter([$wish['variant_model'], $wish['variant_color'], $wish['variant_size']]));
$available = (int) $wish['quantity_available'];
$stageOf = ['reserved' => 'reserved', 'purchased' => 'bought', 'delivered' => 'delivered'];
?>
<header class="al-page-head">
  <?= UI::button(['label' => $backLabel($name), 'variant' => 'ghost', 'icon' => 'arrow-left', 'href' => $back('/familia/perfis/' . (int) $recipient['id']), 'class' => 'al-back']) ?>
</header>

<article class="al-detail">
  <div class="al-detail__media">
    <?php if ($main): ?>
      <img src="/midia/<?= (int) $main['id'] ?>" alt="" width="<?= (int) $main['width'] ?>" height="<?= (int) $main['height'] ?>">
      <?php if (count($media) > 1): ?>
      <ul class="al-thumbs" aria-label="Outras imagens">
        <?php foreach (array_slice($media, 1) as $i => $m): ?><li><a href="/midia/<?= (int) $m['id'] ?>" target="_blank" rel="noopener"><img src="/midia/<?= (int) $m['id'] ?>" alt="Foto <?= $i + 2 ?> de <?= count($media) ?>: <?= $e($wish['title']) ?> (abre em tamanho grande)" loading="lazy"></a></li><?php endforeach ?>
      </ul>
      <?php endif ?>
    <?php else: ?>
      <div class="al-thumb"><?= UI::icon(WishPresenter::image($wish)['thumb'] ?? 'produto-presente', ['size' => 64]) ?></div>
    <?php endif ?>
  </div>
  <div class="al-detail__body al-section">
    <p class="al-section__text">Desejo de <?= $e($name) ?></p>
    <h1 class="al-detail__title"><?= $e($wish['title']) ?></h1>
    <p class="al-detail__meta">
      <?php if ($wish['type'] !== 'product'): ?><span><?= $e(WishInput::TYPES[$wish['type']] ?? '') ?></span><?php endif ?>
      <?php if ($wish['category']): ?><span><?= $e($wish['category']) ?></span><?php endif ?>
      <?php if ($wish['is_favorite']): ?><span class="al-fav-tag"><?= UI::icon('heart', ['size' => 16]) ?> Quer muito</span><?php endif ?>
    </p>
    <?php if ($wish['description']): ?><p class="al-detail__desc"><?= $e($wish['description']) ?></p><?php endif ?>
    <dl class="al-facts">
      <?php if ($variant !== ''): ?><dt>Variação</dt><dd><?= $e($variant) ?></dd><?php endif ?>
      <?php if ($wish['variant_sku']): ?><dt>Código</dt><dd><?= $e($wish['variant_sku']) ?></dd><?php endif ?>
      <?php if (($wish['alternatives'] ?? 'unanswered') !== 'unanswered'): ?><dt>Se não achar</dt><dd><?= $e(WishInput::ALTERNATIVES[$wish['alternatives']] ?? '') ?></dd><?php endif ?>
      <?php if ($manualPrice): ?><dt>Preço informado por quem pediu</dt><dd><?= $e($manualPrice) ?></dd><?php endif ?>
      <?php if ($wish['quantity_requested'] > 1): ?><dt>Disponível</dt><dd><?= $available === 1 ? '1 de ' . $e($wish['quantity_requested']) . ' unidades' : $e($available) . ' de ' . $e($wish['quantity_requested']) . ' unidades' ?></dd><?php endif ?>
    </dl>

    <section class="al-section" id="reservar">
      <?php if ($mine !== []): ?>
        <h2>Seu presente</h2>
        <ul class="al-rows">
          <?php foreach ($mine as $r): ?>
          <li class="al-row">
            <?= UI::reservationState(['state' => 'mine', 'stage' => $stageOf[$r['status']] ?? 'reserved', 'icon' => true]) ?>
            <div class="al-row__actions">
              <?php if ($r['status'] === 'reserved'): ?>
                <form method="post" action="/reservas/<?= (int) $r['id'] ?>/comprei" class="al-inline-form"><?= $csrfField ?><?= UI::button(['label' => 'Já comprei', 'type' => 'submit', 'variant' => 'secondary', 'size' => 'compact', 'icon' => 'shopping-bag']) ?></form>
              <?php elseif ($r['status'] === 'purchased'): ?>
                <form method="post" action="/reservas/<?= (int) $r['id'] ?>/entreguei" class="al-inline-form"><?= $csrfField ?><?= UI::button(['label' => 'Já entreguei', 'type' => 'submit', 'variant' => 'secondary', 'size' => 'compact', 'icon' => 'package-check']) ?></form>
              <?php endif ?>
              <?php if ($r['status'] !== 'delivered'): ?>
                <?= UI::button(['label' => 'Desistir', 'variant' => 'ghost', 'size' => 'compact', 'attrs' => ['data-al-dialog-open' => 'liberar-' . (int) $r['id']]]) ?>
              <?php endif ?>
            </div>
          </li>
          <?php endforeach ?>
        </ul>
        <p><?= UI::link(['label' => 'Ver todos os meus presentes', 'href' => '/vou-presentear']) ?></p>
        <?php foreach ($mine as $r): if ($r['status'] === 'delivered') { continue; } ?>
          <?= UI::dialog([
              'id' => 'liberar-' . (int) $r['id'],
              'title' => $r['status'] === 'purchased' ? 'Liberar um presente já comprado?' : 'Desistir deste presente?',
              'text' => $r['status'] === 'purchased'
                  ? 'Você marcou que já comprou. Ao liberar, outra pessoa pode escolher esta unidade e você fica com a compra. Nada é cancelado na loja.'
                  : 'A unidade volta a ficar disponível para a família. ' . $name . ' não fica sabendo.',
              'content' => $r['status'] === 'purchased' ? '<input type="hidden" name="confirmar_comprado" value="1">' : '',
              'action' => '/reservas/' . (int) $r['id'] . '/liberar', 'hidden' => $csrfField,
              'confirm' => ['label' => $r['status'] === 'purchased' ? 'Liberar mesmo assim' : 'Desistir', 'variant' => $r['status'] === 'purchased' ? 'danger' : 'primary'],
          ]) ?>
        <?php endforeach ?>
      <?php endif ?>

      <?php if ($available > 0): ?>
        <form method="post" action="/desejos/<?= $id ?>/reservar" class="al-form">
          <?= $csrfField ?><input type="hidden" name="_idem" value="<?= $e($idem) ?>">
          <?php if ($available > 1): ?>
            <?= UI::quantityStepper(['label' => 'Quantas unidades você vai dar?', 'name' => 'quantidade', 'value' => 1, 'max' => $available]) ?>
          <?php else: ?>
            <input type="hidden" name="quantidade" value="1">
          <?php endif ?>
          <?= UI::button(['label' => $mine ? 'Reservar mais uma' : 'Reservar para mim', 'type' => 'submit', 'block' => true, 'icon' => 'gift', 'attrs' => ['data-al-busy' => 'Reservando…']]) ?>
          <p class="al-help">A reserva só vale depois de confirmada aqui. <?= $e($name) ?> não fica sabendo.</p>
        </form>
      <?php elseif ($mine === []): ?>
        <?= UI::reservationState(['state' => 'chosen']) ?>
        <p class="al-section__text">Alguém da família já escolheu. Que tal ver outros desejos de <?= $e($name) ?>?</p>
        <p><?= UI::button(['label' => 'Ver outros disponíveis', 'variant' => 'secondary', 'href' => '/familia/perfis/' . (int) $recipient['id'] . '?disponibilidade=available']) ?></p>
      <?php endif ?>
      <?php foreach ($pools as $pl): ?>
        <p><?= UI::link(['label' => ($pl['my_status'] === 'coordinator' ? 'Organizar o coletivo "' : ($pl['my_status'] === 'joined' ? 'Ver o coletivo "' : 'Participar do coletivo "')) . $pl['title'] . '"', 'href' => '/vou-presentear/coletivos/' . (int) $pl['id']]) ?></p>
      <?php endforeach ?>
      <?php if ($available > 0): ?>
        <p><?= UI::link(['label' => 'Dividir com outras pessoas (presente coletivo)', 'href' => '/coletivos/novo?desejo=' . $id]) ?></p>
      <?php endif ?>
      <?= UI::privacyNote(['text' => $name . ' não vê quem escolheu nem quando. Compra e entrega são registros só seus.']) ?>
    </section>

    <?php if ($offers !== []): ?>
    <section class="al-section">
      <h2>Onde comprar</h2>
      <p class="al-help">Abrir a loja não reserva nada. Reserve aqui para a família saber que já foi escolhido.</p>
      <ul class="al-rows">
        <?php foreach ($offers as $o): ?>
        <li class="al-row">
          <div class="al-row__text">
            <strong><?= $e($o['merchant_name'] ?: ($o['merchant_domain'] ?: parse_url((string) $o['url'], PHP_URL_HOST))) ?></strong>
            <small><?= $e(WishPresenter::offerLabel($o)) ?></small>
            <?php $obs = WishPresenter::observedLabel($o['observed_at']); ?>
            <small><?= $o['source'] === 'manual' ? 'Preço informado por quem pediu' : 'Preço observado na loja' . ($obs ? ' · ' . $e($obs) . '. Pode ter mudado.' : '. Confira na loja.') ?></small>
          </div>
          <div class="al-row__actions">
            <?= UI::button(['label' => 'Abrir loja', 'variant' => 'ghost', 'size' => 'compact', 'iconEnd' => 'external-link', 'href' => $o['url'], 'attrs' => ['target' => '_blank', 'rel' => 'noopener noreferrer nofollow', 'aria-label' => 'Abrir loja ' . ($o['merchant_name'] ?: ($o['merchant_domain'] ?: 'externa')) . ' em nova aba']]) ?>
            <?= UI::button(['label' => 'Acompanhar preço', 'variant' => 'ghost', 'size' => 'compact', 'icon' => 'trending-down', 'href' => '/precos/novo?oferta=' . (int) $o['id']]) ?>
          </div>
        </li>
        <?php endforeach ?>
      </ul>
      <p class="al-help">Abrir a loja não marca nada. Depois de comprar, volte aqui e toque em "Já comprei".</p>
    </section>
    <?php endif ?>
    <details class="al-more-details">
      <summary>Procurar na internet</summary>
      <?php $allowSimilar = ($wish['alternatives'] ?? '') !== 'exact'; require __DIR__ . '/../descobrir/_acoes.php'; ?>
    </details>
    <?php $askProfileId = (int) $recipient['id']; $askWishId = $id; $askName = $name; $askBack = '/desejos/' . $id; require __DIR__ . '/../perguntas/_perguntar.php'; ?>
  </div>
</article>

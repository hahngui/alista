<?php
/**
 * Detalhe do desejo para o titular (ou responsável). Nunca mostra reserva, contagem ou data ligada a reserva
 * (PRD 3.1, 8.4). Exceção explícita: responsável de perfil administrado vê a disponibilidade, sem identidade.
 * Variáveis: $wish, $offers, $media, $groups, $giverView, $isManaged, $profileName, $csrf.
 */
use ALista\UI;
use App\Services\Import\Money;
use App\Services\WishInput;
use App\Services\WishPresenter;

$id = (int) $wish['id'];
$csrfField = '<input type="hidden" name="_csrf" value="' . $e($csrf) . '">';
$status = $wish['status'];
$remaining = max(0, $wish['quantity_requested'] - $wish['quantity_received']);
$main = $media[0] ?? null;
$price = $wish['manual_price_cents'] !== null ? Money::format((int) $wish['manual_price_cents'], (string) $wish['manual_currency']) : null;
$variant = implode(' · ', array_filter([$wish['variant_model'], $wish['variant_color'], $wish['variant_size']]));
?>
<header class="al-page-head">
  <?= UI::button(['label' => 'Minha lista', 'variant' => 'ghost', 'icon' => 'arrow-left', 'href' => $back('/minha-lista' . ($status !== 'active' ? '?ver=' . $status : '')), 'class' => 'al-back']) ?>
</header>

<?php if ($status === 'received'): ?>
  <?= UI::alert(['tone' => 'success', 'title' => 'Recebido', 'message' => 'Este desejo saiu da lista da família. Se quiser de novo, crie outro a partir dele.']) ?>
<?php elseif ($status === 'archived'): ?>
  <?= UI::alert(['tone' => 'info', 'title' => 'Arquivado', 'message' => 'Este desejo não aparece mais para a família.']) ?>
<?php endif ?>

<?php if ($priceChecks !== []) { require __DIR__ . '/_confira-preco.php'; } ?>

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
    <h1 class="al-detail__title"><?= $e($wish['title']) ?></h1>
    <p class="al-detail__meta">
      <?php if ($wish['type'] !== 'product'): ?><span><?= $e(WishInput::TYPES[$wish['type']] ?? '') ?></span><?php endif ?>
      <?php if ($wish['category']): ?><span><?= $e($wish['category']) ?></span><?php endif ?>
      <?php if ($wish['is_favorite']): ?><span class="al-fav-tag"><?= UI::icon('heart', ['size' => 16]) ?> Quer muito</span><?php endif ?>
    </p>
    <?php if ($wish['description']): ?><p class="al-detail__desc"><?= $e($wish['description']) ?></p><?php endif ?>
    <dl class="al-facts">
      <?php if ($wish['quantity_requested'] > 1 || $wish['quantity_received'] > 0): ?>
      <dt>Quantidade</dt>
      <dd><?= $wish['quantity_requested'] === 1 ? '1 pedida' : $e($wish['quantity_requested']) . ' pedidas' ?><?= $wish['quantity_received'] > 0 ? ' · ' . $e($wish['quantity_received']) . ($wish['quantity_received'] === 1 ? ' recebida' : ' recebidas') : '' ?></dd>
      <?php endif ?>
      <?php if ($variant !== ''): ?><dt>Variação</dt><dd><?= $e($variant) ?></dd><?php endif ?>
      <?php if ($wish['variant_sku']): ?><dt>Código</dt><dd><?= $e($wish['variant_sku']) ?></dd><?php endif ?>
      <?php if (($wish['alternatives'] ?? 'unanswered') !== 'unanswered'): ?><dt>Alternativas</dt><dd><?= $e(WishInput::ALTERNATIVES[$wish['alternatives']] ?? '') ?></dd><?php endif ?>
      <?php if ($price): ?><dt>Preço informado por você</dt><dd><?= $e($price) ?></dd><?php endif ?>
      <?php if ($status === 'active'): ?>
      <dt>Quem pode ver</dt>
      <dd><?= $groups === [] ? 'Só você. Toque em “Editar desejo” para mostrar a um grupo.' : $e(implode(', ', $groups)) ?></dd>
      <?php endif ?>
    </dl>

    <?php if ($isManaged && $giverView !== null && $status === 'active'): ?>
      <?= UI::privacyNote(['text' => 'Como responsável por ' . $profileName . ', você vê o que já foi escolhido, sem saber por quem.']) ?>
      <p id="reservar"><?= $giverView['state'] === 'chosen' ? UI::reservationState(['state' => 'chosen']) : $e($giverView['quantity_available'] === 1 ? 'Resta 1 unidade para escolher' : 'Restam ' . $giverView['quantity_available'] . ' unidades para escolher') ?></p>
      <?php if ($giverView['quantity_mine'] > 0): ?><p><?= UI::reservationState(['state' => 'mine', 'units' => $giverView['quantity_mine']]) ?> <?= UI::link(['label' => 'Ver em Vou presentear', 'href' => '/vou-presentear']) ?></p><?php endif ?>
      <?php if ($giverView['quantity_available'] > 0): ?>
      <form method="post" action="/desejos/<?= $id ?>/reservar" class="al-inline-form">
        <?= $csrfField ?><input type="hidden" name="_idem" value="<?= $e($idem) ?>"><input type="hidden" name="quantidade" value="1">
        <?= UI::button(['label' => 'Eu vou dar esse', 'type' => 'submit', 'variant' => 'secondary', 'icon' => 'gift']) ?>
      </form>
      <?php endif ?>
    <?php elseif ($status === 'active'): ?>
      <?= UI::privacyNote(['text' => 'Você nunca vai saber se alguém escolheu este desejo. A surpresa fica guardada.']) ?>
    <?php endif ?>

    <?php // U20: primeiro o que o dono mais faz; o resto em "Mais opções". ?>
    <div class="al-actions">
      <?php if ($status === 'active'): ?>
        <?= UI::button(['label' => 'Editar desejo', 'icon' => 'pencil', 'href' => '/desejos/' . $id . '/editar']) ?>
        <?= UI::button(['label' => 'Registrar recebimento', 'variant' => 'secondary', 'icon' => 'package-check', 'attrs' => ['data-al-dialog-open' => 'receber']]) ?>
      <?php else: ?>
        <form method="post" action="/desejos/<?= $id ?>/copiar" class="al-inline-form">
          <?= $csrfField ?>
          <?= UI::button(['label' => 'Quero de novo', 'type' => 'submit', 'icon' => 'refresh-cw']) ?>
        </form>
        <p class="al-help">Cria um rascunho novo com as mesmas informações. Nada do que a família fez neste desejo passa para o novo.</p>
      <?php endif ?>
    </div>
    <?php if ($status === 'active'): ?>
    <details class="al-more-details">
      <summary>Mais opções</summary>
      <div class="al-actions">
        <form method="post" action="/desejos/<?= $id ?>/favorito" class="al-inline-form">
          <?= $csrfField ?><input type="hidden" name="on" value="<?= $wish['is_favorite'] ? '' : '1' ?>">
          <?= UI::button(['label' => $wish['is_favorite'] ? 'Tirar o "Quer muito"' : 'Marcar como "Quer muito"', 'type' => 'submit', 'variant' => 'secondary', 'icon' => 'heart']) ?>
        </form>
        <?php if (!empty($tease)) { require __DIR__ . '/../provocar/_botao.php'; } ?>
        <?= UI::button(['label' => 'Tirar da lista', 'variant' => 'ghost', 'attrs' => ['data-al-dialog-open' => 'arquivar']]) ?>
      </div>
      <h2 class="al-more-details__title">Procurar na internet</h2>
      <?php $allowSimilar = ($wish['alternatives'] ?? '') !== 'exact'; require __DIR__ . '/../descobrir/_acoes.php'; ?>
    </details>
    <?php endif ?>

    <?php if ($offers !== []): ?>
    <section class="al-section">
      <h2>Onde comprar</h2>
      <ul class="al-rows">
        <?php foreach ($offers as $o): ?>
        <li class="al-row">
          <div class="al-row__text">
            <strong><?= $e($o['merchant_name'] ?: ($o['merchant_domain'] ?: parse_url((string) $o['url'], PHP_URL_HOST))) ?></strong>
            <small><?= $e(WishPresenter::offerLabel($o)) ?></small>
            <?php $obs = WishPresenter::observedLabel($o['observed_at']); ?>
            <?php if ($o['price_cents'] !== null): ?><small><?= $o['source'] === 'manual' ? 'Preço informado por você' : 'Preço observado na loja' . ($obs ? ' · ' . $e($obs) : '') ?></small><?php endif ?>
          </div>
          <div class="al-row__actions">
            <?= UI::button(['label' => 'Abrir loja', 'variant' => 'ghost', 'size' => 'compact', 'iconEnd' => 'external-link', 'href' => $o['url'], 'attrs' => ['target' => '_blank', 'rel' => 'noopener noreferrer nofollow', 'aria-label' => 'Abrir loja ' . ($o['merchant_name'] ?: ($o['merchant_domain'] ?: 'externa')) . ' em nova aba']]) ?>
            <?php if ($status === 'active'): ?><?= UI::button(['label' => 'Acompanhar preço', 'variant' => 'ghost', 'size' => 'compact', 'icon' => 'trending-down', 'href' => '/precos/novo?oferta=' . (int) $o['id']]) ?><?php endif ?>
          </div>
        </li>
        <?php endforeach ?>
      </ul>
    </section>
    <?php endif ?>


  </div>
</article>

<?php if ($status === 'active'): ?>
<?= UI::dialog([
    'id' => 'receber', 'title' => 'Registrar recebimento',
    'text' => $remaining > 1 ? 'Quantas unidades você recebeu? O que faltar continua na lista.' : 'O desejo sai da lista da família e vai para Recebidos.',
    'content' => $remaining > 1 ? UI::quantityStepper(['label' => 'Unidades recebidas', 'name' => 'quantidade', 'value' => $remaining, 'max' => $remaining]) : '<input type="hidden" name="quantidade" value="1">',
    'action' => '/desejos/' . $id . '/receber', 'hidden' => $csrfField, 'confirm' => ['label' => 'Registrar'],
]) ?>
<?= UI::dialog([
    'id' => 'arquivar', 'title' => 'Tirar da lista?',
    'text' => 'Ele sai da lista da família e fica no seu histórico. Você pode pedir de novo depois.',
    'action' => '/desejos/' . $id . '/arquivar', 'hidden' => $csrfField, 'confirm' => ['label' => 'Tirar da lista'],
]) ?>
<?php endif ?>

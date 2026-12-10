<?php
/**
 * Revisão da importação e edição do desejo (PRD 5.1 a 5.4, 4.3).
 * Rascunho salva sozinho; só "Salvar" publica, e só nos grupos marcados.
 * Variáveis: $wish, $input, $errors, $job, $candidates, $evidence, $edited, $offers, $media, $groups,
 * $selectedGroups, $aiAvailable, $repeated, $isManaged, $profileName, $csrf.
 */
use ALista\UI;
use App\Controllers\ImportController;
use App\Services\Import\Money;
use App\Services\WishInput;
use App\Services\WishPresenter;

$id = (int) $wish['id'];
$isDraft = $wish['status'] === 'draft';
$csrfField = '<input type="hidden" name="_csrf" value="' . $e($csrf) . '">';
$jobId = $job ? (int) $job['id'] : null;
$jobStatus = $job['status'] ?? null;
$running = in_array($jobStatus, ['pending', 'fetching', 'enriching'], true);
$selectedGroups = array_map('intval', (array) $selectedGroups);

/** Selo de origem: só para campos que vieram da importação e que a pessoa ainda não mexeu. */
$source = static function (string $field) use ($evidence, $edited): string {
    if (!isset($evidence[$field]) || in_array($field, $edited, true)) {
        return '';
    }
    return UI::fieldSource(['source' => in_array($evidence[$field]['method'], ['ai', 'image_ai'], true) ? 'suggested' : 'imported']);
};
$err = static fn (string $k): ?string => $errors[$k] ?? null;
$currencies = ['BRL' => 'Real (R$)', 'USD' => 'Dólar (US$)', 'EUR' => 'Euro (€)', 'GBP' => 'Libra (£)', 'ARS' => 'Peso argentino'];
if (!isset($currencies[$input['manual_currency'] ?? 'BRL'])) {
    $currencies[$input['manual_currency']] = (string) $input['manual_currency'];
}
?>
<header class="al-page-head">
  <?= UI::button(['label' => 'Voltar', 'variant' => 'ghost', 'icon' => 'arrow-left', 'href' => $isDraft ? '/minha-lista?ver=draft' : '/desejos/' . $id]) ?>
  <h1 class="al-page-title"><?= $isDraft ? 'Revisar desejo' : 'Editar desejo' ?></h1>
  <?php if ($isDraft): ?><?= UI::saveIndicator(['state' => 'saved']) ?><?php endif ?>
</header>

<?php if ($job): ?>
<section class="al-section" id="importacao" data-al-import="<?= $jobId ?>" data-al-import-status="<?= $e($jobStatus) ?>">
  <?php if ($running): ?>
    <?= UI::importStatus(['state' => 'processing', 'message' => 'Pode levar alguns segundos. Enquanto isso, você já pode editar; o rascunho fica salvo.']) ?>
    <div class="al-actions">
      <form method="post" action="/importar/<?= $jobId ?>/processar" class="al-inline-form" data-al-import-run>
        <?= $csrfField ?>
        <?= UI::button(['label' => 'Buscar agora', 'type' => 'submit', 'variant' => 'secondary', 'size' => 'compact']) ?>
      </form>
      <form method="post" action="/importar/<?= $jobId ?>/cancelar" class="al-inline-form">
        <?= $csrfField ?>
        <?= UI::button(['label' => 'Cancelar busca', 'type' => 'submit', 'variant' => 'ghost', 'size' => 'compact']) ?>
      </form>
    </div>
  <?php elseif ($jobStatus === 'multiple'): ?>
    <?= UI::importStatus(['state' => 'multiple']) ?>
    <form method="post" action="/importar/<?= $jobId ?>/escolher" class="al-form">
      <?= $csrfField ?>
      <?php
      $items = [];
      foreach ($candidates as $c) {
          $price = $c['price']['amount_cents'] ?? null;
          $meta = array_filter([
              $price !== null ? Money::format((int) $price, (string) ($c['price']['currency'] ?? 'BRL')) : null,
              implode(' · ', array_filter([$c['model'] ?? null, $c['color'] ?? null, $c['size'] ?? null])) ?: null,
          ]);
          $items[] = ['value' => $c['position'], 'title' => (string) ($c['title'] ?? 'Produto sem nome'), 'meta' => implode(' · ', $meta) ?: null, 'checked' => $c['chosen']];
      }
      echo UI::importCandidates(['label' => 'Qual destes você quer?', 'name' => 'candidato', 'items' => $items]);
      ?>
      <?= UI::button(['label' => 'Usar este', 'type' => 'submit']) ?>
    </form>
  <?php elseif (in_array($jobStatus, ['partial', 'blocked', 'failed', 'done'], true)): ?>
    <?= UI::importStatus(['state' => $jobStatus, 'message' => in_array($jobStatus, ['blocked', 'failed'], true) ? ImportController::statusMessage($job['error_code']) : null]) ?>
    <div class="al-actions">
      <?php if (in_array($jobStatus, ['failed', 'blocked'], true) && $job['source'] === 'url'): ?>
      <form method="post" action="/importar/<?= $jobId ?>/tentar" class="al-inline-form">
        <?= $csrfField ?>
        <?= UI::button(['label' => 'Tentar de novo', 'type' => 'submit', 'variant' => 'secondary', 'size' => 'compact', 'icon' => 'refresh-cw', 'attrs' => ['data-al-busy' => 'Buscando…']]) ?>
      </form>
      <?php endif ?>
      <?php if ($aiAvailable && $jobStatus !== 'done' && $jobStatus !== 'failed'): ?>
      <form method="post" action="/importar/<?= $jobId ?>/enriquecer" class="al-inline-form" data-al-enrich>
        <?= $csrfField ?>
        <?= UI::button(['label' => 'Completar com ajuda automática', 'type' => 'submit', 'variant' => 'secondary', 'size' => 'compact', 'attrs' => ['data-al-busy' => 'Completando…']]) ?>
      </form>
      <?php endif ?>
    </div>
    <?php if ($evidence !== []): ?>
      <?= UI::privacyNote(['text' => 'Campos com selo vieram da loja ou são sugestões. Confira antes de salvar; o que você editar não é trocado depois.']) ?>
    <?php endif ?>
  <?php endif ?>
</section>
<?php endif ?>

<?php if ($repeated): ?>
<?= UI::alert(['tone' => 'warning', 'title' => 'Você já tem esse produto na lista', 'message' => '"' . $repeated['title'] . '" usa o mesmo link. Se quiser mais unidades, aumente a quantidade dele em vez de criar outro.']) ?>
<p><?= UI::link(['label' => 'Abrir o desejo que já existe', 'href' => '/desejos/' . (int) $repeated['id']]) ?></p>
<?php endif ?>

<?php if ($errors): ?>
<div id="erros"><?= UI::alert(['tone' => 'error', 'title' => 'Faltou pouco para salvar', 'message' => 'Confira os campos marcados abaixo.']) ?></div>
<?php endif ?>

<form method="post" action="/desejos/<?= $id ?>" class="al-form al-wish-form" id="desejo-form"
  <?php if ($isDraft): ?>data-al-autosave="/desejos/<?= $id ?>/rascunho" data-al-version="<?= (int) $wish['draft_version'] ?>"<?php endif ?>>
  <?= $csrfField ?>

  <div class="al-field-wrap">
    <?= UI::textField(['label' => 'Nome do desejo', 'name' => 'title', 'value' => $input['title'] === 'Novo desejo' && $isDraft ? '' : $input['title'], 'maxlength' => 160, 'required' => true, 'error' => $err('title'), 'placeholder' => 'Ex.: Fone sem fio, aula de cerâmica']) ?>
    <?= $source('title') ?>
  </div>

  <?= UI::select(['label' => 'Tipo', 'name' => 'type', 'value' => $input['type'], 'options' => WishInput::TYPES, 'error' => $err('type'), 'help' => 'Ideia aberta e experiência não precisam de loja nem de modelo exato.']) ?>

  <div class="al-field-wrap">
    <?= UI::textArea(['label' => 'Detalhes', 'name' => 'description', 'value' => $input['description'], 'maxlength' => 1500, 'rows' => 4, 'optional' => true, 'error' => $err('description'), 'help' => 'O que importa para acertar: material, tamanho, sabor, onde usar.']) ?>
    <?= $source('description') ?>
  </div>

  <div class="al-form__row al-form__row--stack">
    <div class="al-field-wrap">
      <?= UI::select(['label' => 'Categoria', 'name' => 'category', 'value' => $input['category'] ?? '', 'options' => ['' => 'Sem categoria'] + array_combine(WishInput::CATEGORIES, WishInput::CATEGORIES), 'error' => $err('category')]) ?>
      <?= $source('category') ?>
    </div>
    <?= UI::quantityStepper(['label' => 'Quantidade', 'name' => 'quantity', 'value' => (int) $input['quantity'], 'max' => 99, 'error' => $err('quantity'), 'help' => $isDraft ? null : 'Se diminuir, a gente avisa quem já tinha escolhido, sem contar para você quem foi.']) ?>
  </div>

  <fieldset class="al-fieldset">
    <legend class="al-label">Modelo e variação <span class="al-label__opt">(opcional)</span></legend>
    <div class="al-form__row">
      <div class="al-field-wrap"><?= UI::textField(['label' => 'Modelo', 'name' => 'variant_model', 'value' => $input['variant_model'], 'maxlength' => 120, 'error' => $err('variant_model')]) ?><?= $source('variant_model') ?></div>
      <div class="al-field-wrap"><?= UI::textField(['label' => 'Cor', 'name' => 'variant_color', 'value' => $input['variant_color'], 'maxlength' => 60, 'error' => $err('variant_color')]) ?><?= $source('variant_color') ?></div>
    </div>
    <div class="al-form__row">
      <div class="al-field-wrap"><?= UI::textField(['label' => 'Tamanho', 'name' => 'variant_size', 'value' => $input['variant_size'], 'maxlength' => 40, 'error' => $err('variant_size')]) ?><?= $source('variant_size') ?></div>
      <div class="al-field-wrap"><?= UI::textField(['label' => 'Código do produto', 'name' => 'variant_sku', 'value' => $input['variant_sku'], 'maxlength' => 80, 'error' => $err('variant_sku'), 'help' => 'SKU, ISBN ou referência da loja.']) ?><?= $source('variant_sku') ?></div>
    </div>
    <?= UI::select(['label' => 'Se não achar este exato', 'name' => 'alternatives', 'value' => $input['alternatives'] ?? 'unanswered', 'options' => WishInput::ALTERNATIVES, 'error' => $err('alternatives')]) ?>
  </fieldset>

  <fieldset class="al-fieldset">
    <legend class="al-label">Preço de referência <span class="al-label__opt">(opcional)</span></legend>
    <div class="al-form__row">
      <?= UI::textField(['label' => 'Valor', 'name' => 'manual_price', 'value' => $input['manual_price'], 'inputmode' => 'decimal', 'placeholder' => '0,00', 'maxlength' => 20, 'error' => $err('manual_price'), 'help' => 'Mostrado na moeda escolhida, sem conversão.']) ?>
      <?= UI::select(['label' => 'Moeda', 'name' => 'manual_currency', 'value' => $input['manual_currency'] ?? 'BRL', 'options' => $currencies]) ?>
    </div>
  </fieldset>

  <div class="al-field-wrap">
    <?= UI::textField(['label' => 'Link do produto', 'name' => 'source_url', 'type' => 'url', 'value' => $input['source_url'], 'maxlength' => 2048, 'optional' => true, 'error' => $err('source_url'), 'placeholder' => 'https://']) ?>
  </div>

  <?= UI::checkbox(['label' => 'Marcar como favorito', 'name' => 'is_favorite', 'checked' => (bool) $input['is_favorite'], 'help' => 'Favoritos aparecem primeiro para a família.']) ?>

  <fieldset class="al-fieldset" id="grupos">
    <legend class="al-label">Quem pode ver</legend>
    <?php if ($groups === []): ?>
      <p class="al-help"><?= $isManaged ? $e($profileName) . ' ainda não está em nenhum grupo.' : 'Você ainda não está em nenhum grupo.' ?> O desejo fica salvo só para você até entrar em um.</p>
      <p><?= UI::link(['label' => 'Criar ou entrar em um grupo', 'href' => '/familia']) ?></p>
    <?php else: ?>
      <p class="al-help">Marque os grupos que podem ver este desejo. Nada é compartilhado sem a sua escolha.</p>
      <?php foreach ($groups as $g): ?>
        <?= UI::checkbox(['label' => $g['name'], 'name' => 'groups[]', 'value' => (string) $g['id'], 'checked' => in_array((int) $g['id'], $selectedGroups, true)]) ?>
      <?php endforeach ?>
      <?php if ($err('groups')): ?><p class="al-error"><?= UI::icon('circle-alert') ?><span><?= $e($err('groups')) ?></span></p><?php endif ?>
    <?php endif ?>
  </fieldset>

  <?= UI::privacyNote(['text' => 'Você nunca vai saber quem escolheu ou comprou seus desejos. A surpresa fica guardada.']) ?>

  <div class="al-actions al-wish-form__actions">
    <?= UI::button(['label' => $isDraft ? 'Salvar desejo' : 'Salvar alterações', 'type' => 'submit', 'name' => 'intent', 'value' => 'publish', 'attrs' => ['data-al-busy' => 'Salvando…']]) ?>
    <?php if ($isDraft): ?>
      <?= UI::button(['label' => 'Guardar como rascunho', 'type' => 'submit', 'name' => 'intent', 'value' => 'draft', 'variant' => 'secondary']) ?>
    <?php endif ?>
  </div>
</form>

<section class="al-section" id="imagens">
  <h2>Imagens</h2>
  <?php if ($media === []): ?>
    <p class="al-section__text">Sem imagem. Uma foto ajuda a família a acertar o modelo.</p>
  <?php else: ?>
  <ul class="al-gallery">
    <?php foreach ($media as $m): ?>
    <li class="al-gallery__item">
      <img src="/midia/<?= (int) $m['id'] ?>" alt="<?= $m['role'] === 'main' ? 'Imagem principal' : 'Imagem adicional' ?>" loading="lazy" width="<?= (int) $m['width'] ?>" height="<?= (int) $m['height'] ?>">
      <div class="al-gallery__actions">
        <?php if ($m['role'] === 'main'): ?>
          <span class="al-help">Principal</span>
        <?php else: ?>
          <form method="post" action="/desejos/<?= $id ?>/imagens/<?= (int) $m['id'] ?>/principal" class="al-inline-form"><?= $csrfField ?><?= UI::button(['label' => 'Usar como principal', 'type' => 'submit', 'variant' => 'ghost', 'size' => 'compact']) ?></form>
        <?php endif ?>
        <form method="post" action="/desejos/<?= $id ?>/imagens/<?= (int) $m['id'] ?>/remover" class="al-inline-form"><?= $csrfField ?><?= UI::button(['label' => 'Remover', 'type' => 'submit', 'variant' => 'ghost', 'size' => 'compact', 'icon' => 'trash-2']) ?></form>
      </div>
    </li>
    <?php endforeach ?>
  </ul>
  <?php endif ?>
  <?php if (count($media) < 6): ?>
  <form method="post" action="/desejos/<?= $id ?>/imagens" enctype="multipart/form-data" class="al-form">
    <?= $csrfField ?>
    <div class="al-field">
      <label class="al-label" for="nova-imagem">Adicionar imagem</label>
      <input class="al-input" id="nova-imagem" type="file" name="imagem" accept="image/jpeg,image/png,image/webp" required aria-describedby="nova-imagem-msg">
      <p class="al-help" id="nova-imagem-msg">JPG, PNG ou WebP de até 5 MB. Uma principal e até cinco adicionais.</p>
    </div>
    <?= UI::button(['label' => 'Enviar imagem', 'type' => 'submit', 'variant' => 'secondary', 'icon' => 'upload', 'attrs' => ['data-al-busy' => 'Enviando…']]) ?>
  </form>
  <?php endif ?>
</section>

<section class="al-section" id="onde-comprar">
  <h2>Onde comprar</h2>
  <?php if ($offers === []): ?>
    <p class="al-section__text">Nenhuma loja ainda. Sem loja, a família procura pelo nome e pelos detalhes.</p>
  <?php else: ?>
  <ul class="al-rows">
    <?php foreach ($offers as $o): ?>
    <li class="al-row">
      <div class="al-row__text">
        <strong><?= $e($o['merchant_name'] ?: ($o['merchant_domain'] ?: parse_url((string) $o['url'], PHP_URL_HOST))) ?><?= $o['is_primary'] ? ' · principal' : '' ?></strong>
        <small><?= $e(WishPresenter::offerLabel($o)) ?><?= $o['installments'] ? ' · ' . $e($o['installments']) : '' ?></small>
        <?php $obs = WishPresenter::observedLabel($o['observed_at']); if ($obs && $o['source'] !== 'manual'): ?><small><?= $e($obs) ?>. Pode ter mudado.</small><?php endif ?>
        <?php if ($o['to_confirm']): ?><small><?= UI::fieldSource(['source' => 'check', 'label' => 'Variação a confirmar']) ?></small><?php endif ?>
      </div>
      <div class="al-row__actions">
        <?= UI::button(['label' => 'Abrir loja', 'variant' => 'ghost', 'size' => 'compact', 'iconEnd' => 'external-link', 'href' => $o['url'], 'attrs' => ['target' => '_blank', 'rel' => 'noopener noreferrer nofollow']]) ?>
        <form method="post" action="/desejos/<?= $id ?>/ofertas/<?= (int) $o['id'] ?>/remover" class="al-inline-form"><?= $csrfField ?><?= UI::button(['label' => 'Remover', 'type' => 'submit', 'variant' => 'ghost', 'size' => 'compact']) ?></form>
      </div>
    </li>
    <?php endforeach ?>
  </ul>
  <?php endif ?>
  <details>
    <summary>Adicionar outra loja</summary>
    <form method="post" action="/desejos/<?= $id ?>/ofertas" class="al-form">
      <?= $csrfField ?>
      <?= UI::textField(['label' => 'Link da loja', 'name' => 'offer_url', 'type' => 'url', 'required' => true, 'placeholder' => 'https://', 'maxlength' => 2048]) ?>
      <div class="al-form__row">
        <?= UI::textField(['label' => 'Nome da loja', 'name' => 'offer_store', 'maxlength' => 80, 'optional' => true]) ?>
        <?= UI::textField(['label' => 'Preço visto', 'name' => 'offer_price', 'inputmode' => 'decimal', 'placeholder' => '0,00', 'maxlength' => 20, 'optional' => true]) ?>
      </div>
      <?= UI::select(['label' => 'Moeda', 'name' => 'offer_currency', 'value' => 'BRL', 'options' => $currencies]) ?>
      <?= UI::button(['label' => 'Adicionar loja', 'type' => 'submit', 'variant' => 'secondary']) ?>
    </form>
  </details>
</section>

<?php if ($isDraft): ?>
<section class="al-section">
  <?= UI::button(['label' => 'Descartar rascunho', 'variant' => 'ghost', 'icon' => 'trash-2', 'attrs' => ['data-al-dialog-open' => 'descartar']]) ?>
  <?= UI::dialog(['id' => 'descartar', 'title' => 'Descartar este rascunho?', 'text' => 'O rascunho e as imagens enviadas serão apagados.', 'action' => '/desejos/' . $id . '/descartar', 'hidden' => $csrfField, 'confirm' => ['label' => 'Descartar', 'variant' => 'danger']]) ?>
</section>
<?php endif ?>

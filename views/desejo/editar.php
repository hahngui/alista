<?php
/**
 * Revisão da importação e edição do desejo (PRD 5.1 a 5.4, 4.3), em formato de cartão com edição no próprio texto.
 * O que a busca achou aparece como texto com sublinhado pontilhado: tocou, editou. O resto fica em "Mais detalhes".
 * Rascunho salva sozinho; só "Salvar" publica, e só nos grupos marcados.
 * Variáveis: $wish, $input, $errors, $job, $candidates, $evidence, $edited, $offers, $media, $groups,
 * $selectedGroups (null = rascunho sem escolha ainda), $currentShares, $audienceRemoved, $aiAvailable, $repeated,
 * $isManaged, $profileName, $csrf.
 */
use ALista\UI;
use App\Controllers\ImportController;
use App\Services\Import\Money;
use App\Services\Import\PageExtractor;
use App\Services\WishInput;
use App\Services\WishPresenter;

$id = (int) $wish['id'];
$isDraft = $wish['status'] === 'draft';
$csrfField = '<input type="hidden" name="_csrf" value="' . $e($csrf) . '">';
$jobId = $job ? (int) $job['id'] : null;
$jobStatus = $job['status'] ?? null;
$running = in_array($jobStatus, ['pending', 'fetching', 'enriching'], true);
// Padrão (19/12/2026, Gui): desejo novo aparece para todos os grupos; quem quiser desmarca algum.
// U02: só vale enquanto a pessoa não escolheu; "nenhum grupo" escolhido continua nenhum ao voltar.
$selectedGroups = $selectedGroups === null
    ? array_map(static fn ($g) => (int) $g['id'], $groups)
    : array_map('intval', (array) $selectedGroups);
$currentShares = array_map('intval', (array) ($currentShares ?? []));
$audienceRemoved ??= false;
$groupNames = array_column($groups, 'name', 'id');
$chosenNames = array_values(array_filter(array_map(static fn ($id) => $groupNames[$id] ?? null, $selectedGroups)));
$whoLabel = match (true) {
    $chosenNames === [] && $isManaged => 'Fora dos grupos · só quem organiza ' . $profileName . ' vê',
    $chosenNames === [] => 'Só você',
    count($chosenNames) === 1 => $chosenNames[0],
    default => count($chosenNames) . ' grupos: ' . implode(', ', $chosenNames),
};
$primaryLabel = match (true) {
    !$isDraft => 'Salvar alterações',
    $chosenNames !== [] => 'Salvar e compartilhar',
    $isManaged => 'Salvar na lista de ' . $profileName,
    default => 'Salvar só para mim',
};

/** Campo que veio da loja e a pessoa ainda não mexeu. */
$found = static fn (string $f): bool => isset($evidence[$f]) && !in_array($f, $edited, true);
$cls = static fn (string $f, string $extra = ''): string => trim('al-inline ' . $extra . ($found($f) ? ' al-inline--found' : ''));
$err = static fn (string $k): ?string => $errors[$k] ?? null;
$errLine = static fn (string $k): string => isset($errors[$k])
    ? '<p class="al-error" id="erro-' . $k . '">' . UI::icon('circle-alert') . '<span>' . htmlspecialchars($errors[$k], ENT_QUOTES, 'UTF-8') . '</span></p>' : '';
$invalid = static fn (string $k): string => isset($errors[$k]) ? ' aria-invalid="true" aria-describedby="erro-' . $k . '"' : '';

$currencies = ['BRL' => 'Real (R$)', 'USD' => 'Dólar (US$)', 'EUR' => 'Euro (€)', 'GBP' => 'Libra (£)', 'ARS' => 'Peso argentino'];
$symbols = ['BRL' => 'R$', 'USD' => 'US$', 'EUR' => '€', 'GBP' => '£', 'ARS' => '$'];
$currency = (string) ($input['manual_currency'] ?? 'BRL');
if (!isset($currencies[$currency])) {
    $currencies[$currency] = $currency;
}
// Enquanto ninguém deu um nome, o rascunho guarda "Novo desejo" ou o endereço da loja: na tela, isso é campo vazio.
$unnamed = $isDraft && !$found('title') && !in_array('title', $edited, true)
    && in_array($input['title'], ['Novo desejo', $input['source_url'] ? PageExtractor::merchantFromHost((string) $input['source_url']) : ''], true);
$title = $unnamed ? '' : (string) $input['title'];
// Preço que a loja mostrou: a pessoa vê que foi achado e só escreve se quiser outro.
$storePrice = null;
foreach ($offers as $o) {
    if ($o['source'] !== 'manual' && $o['price_cents'] !== null) { $storePrice = WishPresenter::offerLabel($o); break; }
}
$host = $input['source_url'] ? preg_replace('/^www\./', '', (string) parse_url((string) $input['source_url'], PHP_URL_HOST)) : '';
$main = null;
foreach ($media as $m) {
    if ($m['role'] === 'main') { $main = $m; }
}
$main ??= $media[0] ?? null;
$variants = ['variant_model' => 'Modelo', 'variant_color' => 'Cor', 'variant_size' => 'Tamanho', 'variant_sku' => 'Código'];
$shownVariants = array_filter($variants, static fn ($label, $k) => trim((string) ($input[$k] ?? '')) !== '' || isset($errors[$k]), ARRAY_FILTER_USE_BOTH);
$hiddenVariants = array_diff_key($variants, $shownVariants);
$moreOpen = isset($errors['type']) || isset($errors['category']) || isset($errors['source_url']) || isset($errors['alternatives']);
?>
<header class="al-page-head">
  <?= UI::button(['label' => $isDraft ? 'Minha lista' : 'Voltar ao desejo', 'variant' => 'ghost', 'icon' => 'arrow-left', 'href' => $back($isDraft ? '/minha-lista' : '/desejos/' . $id), 'class' => 'al-back']) ?>
  <?php if ($isManaged): ?><p class="al-dest"><?= UI::icon('user') ?><span>Na lista de <strong><?= $e($profileName) ?></strong></span></p><?php endif ?>
  <h1 class="al-page-title"><?= $isDraft ? 'Confira seu desejo' : 'Editar desejo' ?></h1>
</header>

<?php if ($job && $isDraft && !in_array($jobStatus, ['done', 'cancelled'], true)): ?>
<section class="al-import-box" id="importacao" data-al-import="<?= $jobId ?>" data-al-import-status="<?= $e($jobStatus) ?>">
  <?php if ($running): ?>
    <?= UI::importStatus(['state' => 'processing', 'title' => 'Buscando as informações na loja…', 'message' => 'Leva alguns segundos. Pode ir mexendo, nada se perde.']) ?>
    <div class="al-actions">
      <form method="post" action="/importar/<?= $jobId ?>/processar" class="al-inline-form" data-al-import-run>
        <?= $csrfField ?>
        <?= UI::button(['label' => 'Buscar agora', 'type' => 'submit', 'variant' => 'secondary', 'size' => 'compact']) ?>
      </form>
      <form method="post" action="/importar/<?= $jobId ?>/cancelar" class="al-inline-form">
        <?= $csrfField ?>
        <?= UI::button(['label' => 'Parar a busca', 'type' => 'submit', 'variant' => 'ghost', 'size' => 'compact']) ?>
      </form>
    </div>
  <?php elseif ($jobStatus === 'multiple'): ?>
    <?= UI::importStatus(['state' => 'multiple']) ?>
    <form method="post" action="/importar/<?= $jobId ?>/escolher" class="al-form">
      <?= $csrfField ?>
      <?php
      $items = [];
      foreach ($candidates as $c) {
          $price = $c['price']['cents'] ?? null;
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
  <?php elseif (in_array($jobStatus, ['partial', 'blocked', 'failed'], true)): ?>
    <div class="al-import-note al-import-note--warn" role="status">
      <?= UI::icon('info') ?>
      <p><?= $e(match ($jobStatus) {
          'partial' => $evidence !== [] ? 'Achamos só uma parte. Toque em qualquer texto para mudar ou completar.' : 'Não achamos os dados do produto. Escreva o nome abaixo; o link fica guardado.',
          'blocked' => 'A loja não deixou a gente ler a página. Escreva o nome abaixo. O link fica guardado e a família vai poder abrir.',
          default => ImportController::statusMessage($job['error_code']) ?: 'Não conseguimos ler o link agora.',
      }) ?></p>
    </div>
    <div class="al-actions">
      <?php if (in_array($jobStatus, ['failed', 'blocked'], true) && $job['source'] === 'url'): ?>
      <form method="post" action="/importar/<?= $jobId ?>/tentar" class="al-inline-form">
        <?= $csrfField ?>
        <?= UI::button(['label' => 'Tentar de novo', 'type' => 'submit', 'variant' => 'secondary', 'size' => 'compact', 'icon' => 'refresh-cw', 'attrs' => ['data-al-busy' => 'Buscando…']]) ?>
      </form>
      <?php endif ?>
      <?php if ($aiAvailable && $jobStatus === 'partial'): ?>
      <form method="post" action="/importar/<?= $jobId ?>/enriquecer" class="al-inline-form" data-al-enrich>
        <?= $csrfField ?>
        <?= UI::button(['label' => 'Completar sozinho', 'type' => 'submit', 'variant' => 'secondary', 'size' => 'compact', 'attrs' => ['data-al-busy' => 'Completando…']]) ?>
      </form>
      <?php endif ?>
    </div>
  <?php endif ?>
</section>
<?php endif ?>

<?php if ($evidence !== [] && $isDraft && in_array($jobStatus, ['done', null], true)): ?>
<p class="al-import-note" role="status"><?= UI::icon('circle-check') ?><span>Achamos isso na loja. <strong>Toque em qualquer texto sublinhado</strong> para mudar.</span></p>
<?php endif ?>

<?php if ($repeated): ?>
<?= UI::alert(['tone' => 'warning', 'title' => match ($repeated['status']) { 'received' => 'Você já recebeu esse produto', 'draft' => 'Você já tem um rascunho desse produto', default => 'Esse produto já está na sua lista' }, 'message' => '“' . $repeated['title'] . '” usa o mesmo link.' . ($repeated['status'] === 'active' ? ' Para pedir mais de um, aumente a quantidade dele.' : ' Se quiser mesmo assim, é só continuar.')]) ?>
<p><?= UI::link(['label' => 'Abrir o que já existe', 'href' => '/desejos/' . (int) $repeated['id']]) ?></p>
<?php endif ?>

<?php if ($audienceRemoved): ?>
<?= UI::alert(['tone' => 'warning', 'title' => 'Revise quem vai ver', 'message' => 'Um grupo que você tinha escolhido não está mais disponível. Nada foi compartilhado com outros grupos.']) ?>
<?php endif ?>

<?php if ($errors): ?>
<div id="erros"><?= isset($errors['version'])
    ? UI::alert(['tone' => 'warning', 'title' => 'Há outra versão deste rascunho', 'message' => 'Ele foi salvo em outra janela. O que você escreveu está aqui; confira e salve de novo para ficar com esta versão.'])
    : UI::alert(['tone' => 'error', 'title' => 'Faltou pouco para salvar', 'message' => 'Confira o que está marcado em vermelho.' . ($isDraft ? ' Os outros campos já estão salvos no rascunho.' : '')]) ?>
  <?php $fieldIds = ['title' => 'f-title', 'manual_price' => 'f-price', 'description' => 'f-desc', 'groups' => 'grupos', 'quantity' => 'f-qtd', 'variant_size' => 'f-variant_size', 'variant_color' => 'f-variant_color', 'variant_model' => 'f-variant_model', 'variant_sku' => 'f-variant_sku', 'source_url' => 'f-link'];
  $links = array_filter(array_map(static fn ($k) => isset($fieldIds[$k]) ? '<li><a href="#' . $fieldIds[$k] . '">' . htmlspecialchars($errors[$k], ENT_QUOTES, 'UTF-8') . '</a></li>' : null, array_keys($errors)));
  if ($links): ?><ul class="al-error-links"><?= implode('', $links) ?></ul><?php endif ?></div>
<?php endif ?>

<form method="post" action="/desejos/<?= $id ?>/imagens" enctype="multipart/form-data" id="foto-form" class="al-sr-form"><?= $csrfField ?></form>

<form method="post" action="/desejos/<?= $id ?>" class="al-wish-card" id="desejo-form"
  <?php if ($isDraft): ?>data-al-autosave="/desejos/<?= $id ?>/rascunho" data-al-version="<?= (int) $wish['draft_version'] ?>"<?php endif ?>>
  <?= $csrfField ?>
  <?php if ($volta !== null): ?><input type="hidden" name="volta" value="<?= $e($volta) ?>"><?php endif ?>
  <?php if ($isDraft): ?><input type="hidden" name="version" value="<?= (int) $wish['draft_version'] ?>" data-al-version-field><input type="hidden" name="groups_sent" value="1"><?php endif ?>

  <div class="al-wish-card__media">
    <?php if ($main): ?>
      <img src="/midia/<?= (int) $main['id'] ?>" alt="Foto do desejo" width="<?= (int) $main['width'] ?>" height="<?= (int) $main['height'] ?>">
      <?php if (count($media) < 6): ?>
      <label class="al-wish-card__photo-btn" for="foto"><?= UI::icon('image') ?><span>Outra foto</span></label>
      <?php endif ?>
    <?php else: ?>
      <label class="al-wish-card__photo-empty" for="foto"><?= UI::icon('image') ?><span>Pôr uma foto</span><small>ajuda a família a acertar</small></label>
    <?php endif ?>
    <input class="al-sr" id="foto" type="file" name="imagem" form="foto-form" accept="image/jpeg,image/png,image/webp" data-al-autosubmit>
  </div>

  <div class="al-wish-card__body">
    <label class="al-inline-label" for="f-title">Nome</label>
    <textarea id="f-title" name="title" rows="1" maxlength="<?= WishInput::MAX_TITLE ?>" required data-al-grow
      class="<?= $cls('title', 'al-inline--title') ?>" placeholder="Toque para dar um nome"<?= $invalid('title') ?>><?= $e($title) ?></textarea>
    <?= $errLine('title') ?>

    <div class="al-inline-row">
      <label class="al-inline-label" for="f-price">Preço</label>
      <span class="al-inline-prefix" aria-hidden="true"><?= $e($symbols[$currency] ?? $currency) ?></span>
      <input id="f-price" name="manual_price" inputmode="decimal" maxlength="20" autocomplete="off"
        class="<?= $cls('manual_price', 'al-inline--price') ?>" value="<?= $e($input['manual_price']) ?>" placeholder="<?= $storePrice !== null ? 'o da loja' : 'não sei' ?>"<?= $invalid('manual_price') ?>>
      <?php if ($host !== ''): ?><span class="al-inline-store">na <a href="<?= $e($input['source_url']) ?>" target="_blank" rel="noopener noreferrer nofollow"><?= $e($host) ?></a></span><?php endif ?>
    </div>
    <?php if ($storePrice !== null): ?><p class="al-help">Preço na loja: <strong><?= $e($storePrice) ?></strong>.<?= $input['manual_price'] === '' || $input['manual_price'] === null ? ' Só escreva acima se for outro.' : '' ?></p><?php endif ?>
    <?= $errLine('manual_price') ?>

    <?php foreach ($shownVariants as $k => $label): ?>
    <div class="al-inline-row">
      <label class="al-inline-label" for="f-<?= $k ?>"><?= $e($label) ?></label>
      <input id="f-<?= $k ?>" name="<?= $k ?>" maxlength="120" class="<?= $cls($k) ?>" value="<?= $e($input[$k]) ?>"<?= $invalid($k) ?>>
    </div>
    <?= $errLine($k) ?>
    <?php endforeach ?>

    <label class="al-inline-label" for="f-desc">Detalhes</label>
    <textarea id="f-desc" name="description" rows="1" maxlength="1500" data-al-grow
      class="<?= $cls('description') ?>" placeholder="Algum detalhe? Cor, tamanho, sabor…"<?= $invalid('description') ?>><?= $e($input['description']) ?></textarea>
    <?= $errLine('description') ?>

    <div class="al-wish-card__toggles">
      <div class="al-qty">
        <?= UI::quantityStepper(['id' => 'f-qtd', 'min' => max(1, (int) ($wish['quantity_received'] ?? 0)), 'label' => 'Quantos', 'itemName' => $title, 'name' => 'quantity', 'value' => (int) $input['quantity'], 'max' => 99, 'error' => $err('quantity'), 'class' => 'al-qty__field']) ?>
      </div>
      <label class="al-fav-toggle">
        <input type="checkbox" name="is_favorite" value="1"<?= $input['is_favorite'] ? ' checked' : '' ?>>
        <?= UI::icon('heart') ?><span>Quero muito</span>
      </label>
    </div>
    <?php if (!$isDraft && (int) $input['quantity'] > 1): ?><p class="al-help">Se diminuir a quantidade, a gente avisa quem já escolheu, sem contar para você quem foi.</p><?php endif ?>

    <details class="al-more-details"<?= $moreOpen ? ' open' : '' ?>>
      <summary>Mais detalhes <span>(opcional)</span></summary>
      <div class="al-form">
        <?= UI::select(['label' => 'Que tipo de desejo é', 'name' => 'type', 'value' => $input['type'], 'options' => WishInput::TYPES, 'error' => $err('type')]) ?>
        <?php foreach ($hiddenVariants as $k => $label): ?>
          <?= UI::textField(['id' => 'f-' . $k, 'label' => $label, 'name' => $k, 'value' => $input[$k], 'maxlength' => 120, 'optional' => true, 'error' => $err($k), 'help' => $k === 'variant_sku' ? 'Código da loja, ISBN ou referência.' : null]) ?>
        <?php endforeach ?>
        <?= UI::select(['label' => 'Se não achar este exato', 'name' => 'alternatives', 'value' => $input['alternatives'] ?? 'unanswered', 'options' => WishInput::ALTERNATIVES, 'error' => $err('alternatives')]) ?>
        <?= UI::select(['label' => 'Categoria', 'name' => 'category', 'value' => $input['category'] ?? '', 'options' => ['' => 'Sem categoria'] + array_combine(WishInput::CATEGORIES, WishInput::CATEGORIES), 'error' => $err('category')]) ?>
        <?= UI::select(['label' => 'Moeda do preço', 'name' => 'manual_currency', 'value' => $currency, 'options' => $currencies]) ?>
        <?= UI::textField(['id' => 'f-link', 'label' => 'Link do produto', 'name' => 'source_url', 'inputmode' => 'url', 'autocomplete' => 'off', 'value' => $input['source_url'], 'maxlength' => 2048, 'optional' => true, 'error' => $err('source_url'), 'placeholder' => 'https://']) ?>
      </div>
    </details>
  </div>

  <fieldset class="al-who" id="grupos">
    <legend>Quem vai ver</legend>
    <?php if ($groups === []): ?>
      <p class="al-help"><?= $isManaged ? $e($profileName) . ' ainda não está em nenhum grupo.' : 'Você ainda não está em nenhum grupo da família.' ?> O desejo fica guardado só para você até lá.</p>
      <p><?= UI::link(['label' => 'Criar ou entrar em um grupo', 'href' => '/familia']) ?></p>
    <?php else: ?>
      <div class="al-who__chips">
      <?php foreach ($groups as $g): ?>
        <label class="al-pick"><input type="checkbox" name="groups[]" value="<?= (int) $g['id'] ?>"<?= in_array((int) $g['id'], $selectedGroups, true) ? ' checked' : '' ?>><?= UI::icon('check') ?><span><?= $e($g['name']) ?></span></label>
      <?php endforeach ?>
      </div>
      <?= $errLine('groups') ?>
      <p class="al-help"><?= count($groups) > 1 ? 'Marque os grupos que podem ver. Desmarque se quiser esconder de algum.' : 'Desmarque se não quiser que o grupo veja.' ?> Nada é compartilhado antes de você salvar.</p>
      <p class="al-help"><?= UI::icon('lock') ?> Você nunca vai saber quem escolheu ou comprou. A surpresa fica guardada.</p>
    <?php endif ?>
  </fieldset>

  <div class="al-wish-form__actions">
    <p class="al-who-summary" data-al-who-summary
       data-managed="<?= $isManaged ? $e($profileName) : '' ?>" data-draft="<?= $isDraft ? '1' : '' ?>"
       data-current="<?= $e(implode(',', $currentShares)) ?>">
      <?= UI::icon($chosenNames === [] ? 'lock' : 'users') ?>
      <span>Quem vai ver: <strong data-al-who-text><?= $e($whoLabel) ?></strong></span>
      <?php if ($groups !== []): ?><a class="al-link" href="#grupos">Alterar</a><?php endif ?>
      <small data-al-who-change hidden></small>
    </p>
    <?php if ($isDraft): ?><?= UI::saveIndicator(['state' => 'saved']) ?><?php endif ?>
    <?= UI::button(['label' => $primaryLabel, 'type' => 'submit', 'name' => 'intent', 'value' => 'publish', 'block' => true, 'attrs' => ['data-al-busy' => 'Salvando…', 'data-al-primary' => '']]) ?>
    <?php if ($isDraft): ?>
      <?= UI::button(['label' => 'Terminar depois', 'type' => 'submit', 'name' => 'intent', 'value' => 'draft', 'variant' => 'ghost', 'block' => true, 'attrs' => ['formnovalidate' => true]]) ?>
    <?php endif ?>
  </div>
</form>

<details class="al-more-details al-more-details--section" id="imagens">
  <summary>Fotos <span>(<?= count($media) ?>)</span></summary>
  <?php if ($media === []): ?>
    <p class="al-section__text">Sem foto ainda.</p>
  <?php else: ?>
  <ul class="al-gallery">
    <?php foreach ($media as $m): ?>
    <li class="al-gallery__item">
      <img src="/midia/<?= (int) $m['id'] ?>" alt="<?= $m['role'] === 'main' ? 'Foto principal' : 'Foto adicional' ?>" loading="lazy" width="<?= (int) $m['width'] ?>" height="<?= (int) $m['height'] ?>">
      <div class="al-gallery__actions">
        <?php if ($m['role'] === 'main'): ?>
          <span class="al-help">Principal</span>
        <?php else: ?>
          <form method="post" action="/desejos/<?= $id ?>/imagens/<?= (int) $m['id'] ?>/principal" class="al-inline-form"><?= $csrfField ?><?= UI::button(['label' => 'Usar como principal', 'type' => 'submit', 'variant' => 'ghost', 'size' => 'compact']) ?></form>
        <?php endif ?>
        <form method="post" action="/desejos/<?= $id ?>/imagens/<?= (int) $m['id'] ?>/remover" class="al-inline-form"><?= $csrfField ?><?= UI::button(['label' => 'Tirar', 'type' => 'submit', 'variant' => 'ghost', 'size' => 'compact', 'icon' => 'trash-2']) ?></form>
      </div>
    </li>
    <?php endforeach ?>
  </ul>
  <?php endif ?>
  <?php if (count($media) < 6): ?>
  <p><label class="al-btn al-btn--secondary" for="foto"><?= UI::icon('upload') ?><span>Adicionar foto</span></label></p>
  <p class="al-help">JPG, PNG ou WebP de até 5 MB.</p>
  <?php endif ?>
</details>

<details class="al-more-details al-more-details--section" id="onde-comprar">
  <summary>Onde comprar <span>(<?= count($offers) ?>)</span></summary>
  <?php if ($offers === []): ?>
    <p class="al-section__text">Sem loja, a família procura pelo nome e pelos detalhes.</p>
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
        <form method="post" action="/desejos/<?= $id ?>/ofertas/<?= (int) $o['id'] ?>/remover" class="al-inline-form"><?= $csrfField ?><?= UI::button(['label' => 'Tirar', 'type' => 'submit', 'variant' => 'ghost', 'size' => 'compact']) ?></form>
      </div>
    </li>
    <?php endforeach ?>
  </ul>
  <?php endif ?>
  <form method="post" action="/desejos/<?= $id ?>/ofertas" class="al-form">
    <?= $csrfField ?>
    <?= UI::textField(['label' => $offers === [] ? 'Link da loja' : 'Link de outra loja', 'name' => 'offer_url', 'inputmode' => 'url', 'autocomplete' => 'off', 'value' => $oldOffer['offer_url'] ?? null, 'required' => true, 'placeholder' => 'https://', 'maxlength' => 2048]) ?>
    <div class="al-form__row">
      <?= UI::textField(['label' => 'Preço visto', 'name' => 'offer_price', 'value' => $oldOffer['offer_price'] ?? null, 'inputmode' => 'decimal', 'placeholder' => '0,00', 'maxlength' => 20, 'optional' => true]) ?>
      <?= UI::textField(['label' => 'Nome da loja', 'name' => 'offer_store', 'value' => $oldOffer['offer_store'] ?? null, 'maxlength' => 80, 'optional' => true]) ?>
    </div>
    <input type="hidden" name="offer_currency" value="<?= $e($currency) ?>">
    <?= UI::button(['label' => 'Adicionar loja', 'type' => 'submit', 'variant' => 'secondary']) ?>
  </form>
</details>

<?php if ($isDraft): ?>
<p class="al-discard">
  <?= UI::button(['label' => 'Desistir deste desejo', 'variant' => 'ghost', 'icon' => 'trash-2', 'attrs' => ['data-al-dialog-open' => 'descartar']]) ?>
</p>
<?= UI::dialog(['id' => 'descartar', 'title' => 'Desistir deste desejo?', 'text' => 'O rascunho e as fotos enviadas serão apagados.', 'action' => '/desejos/' . $id . '/descartar', 'hidden' => $csrfField, 'confirm' => ['label' => 'Apagar', 'variant' => 'danger']]) ?>
<?php endif ?>

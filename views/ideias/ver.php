<?php
/**
 * Ideia privada (PRD 13.2). Só dono e colaboradores chegam aqui; o destinatário recebe 404.
 * Variáveis: $idea, $owner, $collaborators, $links, $media, $eligible, $wishes, $errors, $csrf.
 */
use ALista\UI;

$id = (int) $idea['id'];
$csrfField = '<input type="hidden" name="_csrf" value="' . $e($csrf) . '">';
$base = '/vou-presentear/ideias/' . $id;
$name = (string) $idea['recipient_name'];
$budget = $idea['budget_cents'] !== null ? UI::money((int) $idea['budget_cents'] / 100, (string) ($idea['currency'] ?: 'BRL')) : null;
$people = [(int) $idea['owner_account_id'] => $idea['owner_name']];
foreach ($collaborators as $c) { $people[(int) $c['id']] = $c['display_name']; }
$old = ['title' => $idea['title'], 'notes' => $idea['notes'], 'budget' => $idea['budget_cents'] !== null ? number_format((int) $idea['budget_cents'] / 100, 2, ',', '.') : ''];
if (!empty($typed)) { $old = array_intersect_key($typed, $old) + $old; } // depois de um erro, o que a pessoa digitou
$v = static fn (string $k, mixed $d = '') => $old[$k] ?? $d;
$err = static fn (string $k): ?string => $errors[$k] ?? null;
?>
<header class="al-page-head">
  <?= UI::button(['label' => 'Ideias', 'variant' => 'ghost', 'icon' => 'arrow-left', 'href' => $back('/vou-presentear/ideias'), 'class' => 'al-back']) ?>
</header>
<div class="al-flow">
<h1 class="al-page-title"><?= $e($idea['title']) ?></h1>
<p class="al-section__text">Ideia para <?= $e($name) ?><?= $owner ? '' : ' · de ' . $e($idea['owner_name']) ?></p>
<?php if ($idea['status'] === 'archived'): ?><?= UI::alert(['tone' => 'info', 'message' => 'Esta ideia está arquivada.']) ?><?php endif ?>
<?php if ($idea['status'] === 'done'): ?><?= UI::alert(['tone' => 'success', 'message' => 'Presente já dado.']) ?><?php endif ?>
<?php // U24: primeiro para quem, quem participa, quem compra e se já reserva algo. ?>
<dl class="al-facts">
  <dt>Quem participa</dt><dd><?= $e(implode(', ', $people)) ?></dd>
  <dt>Quem vai comprar</dt><dd><?= $e($idea['buyer_name'] ?? 'Ainda não definido') ?></dd>
  <?php if ($budget): ?><dt>Orçamento</dt><dd><?= $e($budget) ?></dd><?php endif ?>
</dl>
<?php if ($idea['notes']): ?><p class="al-detail__desc"><?= $e($idea['notes']) ?></p><?php endif ?>

<?php if ($idea['status'] !== 'active'): ?>
<?php elseif ($idea['linked_available']): ?>
  <?= UI::alert(['tone' => 'info', 'message' => 'Ligada ao desejo "' . $idea['linked_title'] . '". Falta reservar lá, para ninguém comprar o mesmo.']) ?>
  <?= UI::button(['label' => 'Ver desejo e reservar', 'variant' => 'secondary', 'href' => '/desejos/' . (int) $idea['linked_wish_id'] . '?volta=' . $base . '#reservar']) ?>
<?php elseif ($idea['linked_wish_id']): ?>
  <?= UI::alert(['tone' => 'warning', 'message' => 'O desejo ligado a esta ideia não está mais na lista de ' . $name . '.']) ?>
<?php else: ?>
  <?= UI::alert(['tone' => 'info', 'message' => 'A ideia é só um lembrete: não avisa a família nem reserva nada.' . ($wishes !== [] ? ' Se já estiver na lista de ' . $name . ', ligue ao desejo aqui embaixo e reserve por lá.' : '')]) ?>
<?php endif ?>

<section class="al-section">
  <h2>Combinar</h2>
  <form method="post" action="<?= $base ?>/responsavel" class="al-form">
    <?= $csrfField ?>
    <?= UI::select(['label' => 'Quem vai comprar', 'name' => 'conta', 'value' => (string) ($idea['buyer_account_id'] ?? ''), 'options' => ['' => 'Ainda não definido'] + array_map('strval', $people)]) ?>
    <?= UI::button(['label' => 'Salvar', 'type' => 'submit', 'variant' => 'secondary', 'size' => 'compact']) ?>
  </form>
  <?php if ($wishes !== []): ?>
  <form method="post" action="<?= $base ?>/vincular" class="al-form">
    <?= $csrfField ?>
    <?php $opts = ['' => 'Não está na lista']; foreach ($wishes as $w) { $opts[(string) $w['id']] = $w['title']; } ?>
    <?= UI::select(['label' => 'É algo que já está na lista de ' . $name . '?', 'name' => 'desejo', 'value' => (string) ($idea['linked_wish_id'] ?? ''), 'options' => $opts, 'help' => 'Ligar ajuda a reservar e a evitar presente repetido.']) ?>
    <?= UI::button(['label' => 'Salvar', 'type' => 'submit', 'variant' => 'secondary', 'size' => 'compact']) ?>
  </form>
  <?php endif ?>
</section>

<?php if ($owner): ?>
<section class="al-section" id="pessoas">
  <h2>Quem participa</h2>
  <ul class="al-rows">
    <li class="al-row"><strong><?= $e($idea['owner_name']) ?></strong><small>Criou a ideia</small></li>
    <?php foreach ($collaborators as $c): ?>
    <li class="al-row">
      <strong><?= $e($c['display_name']) ?></strong>
      <form method="post" action="<?= $base ?>/remover-colaborador" class="al-inline-form"><?= $csrfField ?><input type="hidden" name="conta" value="<?= (int) $c['id'] ?>"><?= UI::button(['label' => 'Remover', 'type' => 'submit', 'variant' => 'ghost', 'size' => 'compact']) ?></form>
    </li>
    <?php endforeach ?>
  </ul>
  <?php if ($eligible !== []): ?>
  <form method="post" action="<?= $base ?>/colaborar" class="al-form">
    <?= $csrfField ?>
    <?php $opts = []; foreach ($eligible as $p) { $opts[(string) $p['id']] = $p['display_name']; } ?>
    <?= UI::select(['label' => 'Chamar alguém da família', 'name' => 'conta', 'options' => $opts]) ?>
    <?= UI::button(['label' => 'Adicionar', 'type' => 'submit', 'variant' => 'secondary', 'size' => 'compact']) ?>
  </form>
  <?php endif ?>
  <?= UI::privacyNote(['text' => $name . ' nunca entra aqui, em nenhum grupo.']) ?>
</section>
<?php else: ?>
  <?= UI::privacyNote(['text' => 'Você participa desta ideia. ' . $name . ' nunca vê.']) ?>
  <form method="post" action="<?= $base ?>/remover-colaborador" class="al-inline-form"><?= $csrfField ?><input type="hidden" name="conta" value="<?= (int) $myAccount ?>"><?= UI::button(['label' => 'Sair desta ideia', 'type' => 'submit', 'variant' => 'ghost', 'size' => 'compact']) ?></form>
<?php endif ?>

<details class="al-more-details" id="anexos">
  <summary>Links e imagens (<?= count($links) + count($media) ?>)</summary>
<?php if ($media !== []): ?>
<section class="al-section">
  <h3>Imagens</h3>
  <ul class="al-gallery" aria-label="Imagens da ideia">
    <?php foreach ($media as $m): ?>
    <li class="al-gallery__item">
      <img src="/midia/<?= (int) $m['id'] ?>" alt="" width="<?= (int) $m['width'] ?>" height="<?= (int) $m['height'] ?>" loading="lazy">
      <form method="post" action="<?= $base ?>/remover-imagem" class="al-inline-form"><?= $csrfField ?><input type="hidden" name="midia" value="<?= (int) $m['id'] ?>"><?= UI::button(['label' => 'Remover', 'type' => 'submit', 'variant' => 'ghost', 'size' => 'compact']) ?></form>
    </li>
    <?php endforeach ?>
  </ul>
</section>
<?php endif ?>

<section class="al-section">
  <h3>Links</h3>
  <?php if ($links === []): ?><p class="al-section__text">Nenhum link guardado.</p><?php endif ?>
  <ul class="al-rows">
    <?php foreach ($links as $l): ?>
    <li class="al-row">
      <div class="al-row__text"><strong><?= $e($l['label'] ?: (parse_url((string) $l['url'], PHP_URL_HOST) ?: $l['url'])) ?></strong></div>
      <div class="al-row__actions">
        <?= UI::button(['label' => 'Abrir', 'variant' => 'ghost', 'size' => 'compact', 'iconEnd' => 'external-link', 'href' => $l['url'], 'attrs' => ['target' => '_blank', 'rel' => 'noopener noreferrer nofollow']]) ?>
        <form method="post" action="<?= $base ?>/remover-link" class="al-inline-form"><?= $csrfField ?><input type="hidden" name="link" value="<?= (int) $l['id'] ?>"><?= UI::button(['label' => 'Remover', 'type' => 'submit', 'variant' => 'ghost', 'size' => 'compact']) ?></form>
      </div>
    </li>
    <?php endforeach ?>
  </ul>
  <form method="post" action="<?= $base ?>/link" class="al-form">
    <?= $csrfField ?>
    <div class="al-form__row al-form__row--stack">
      <?= UI::textField(['label' => 'Link', 'name' => 'url', 'type' => 'url', 'required' => true, 'placeholder' => 'https://']) ?>
      <?= UI::textField(['label' => 'Nome', 'name' => 'rotulo', 'maxlength' => 120, 'optional' => true]) ?>
    </div>
    <?= UI::button(['label' => 'Guardar link', 'type' => 'submit', 'variant' => 'secondary', 'size' => 'compact']) ?>
  </form>
  <form method="post" action="<?= $base ?>/imagem" enctype="multipart/form-data" class="al-form">
    <?= $csrfField ?>
    <label class="al-field__label" for="ideia-imagem">Adicionar imagem</label>
    <input id="ideia-imagem" class="al-input" type="file" name="imagem" accept="image/jpeg,image/png,image/webp" required>
    <?= UI::button(['label' => 'Enviar imagem', 'type' => 'submit', 'variant' => 'secondary', 'size' => 'compact', 'icon' => 'image']) ?>
  </form>
</section>
</details>

<details class="al-more-details" id="editar"<?= $errors ? ' open' : '' ?>>
  <summary>Editar a ideia</summary>
  <form method="post" action="<?= $base ?>/editar" class="al-form">
    <?= $csrfField ?>
    <?php require __DIR__ . '/_campos.php'; ?>
    <?= UI::button(['label' => 'Salvar alterações', 'type' => 'submit']) ?>
  </form>
</details>

<?php if ($owner): ?>
<div class="al-row__actions">
  <?php if ($idea['status'] === 'active'): ?>
    <form method="post" action="<?= $base ?>/situacao" class="al-inline-form"><?= $csrfField ?><input type="hidden" name="para" value="done"><?= UI::button(['label' => 'Já dei este presente', 'type' => 'submit', 'variant' => 'secondary', 'icon' => 'package-check']) ?></form>
  <?php else: ?>
    <form method="post" action="<?= $base ?>/situacao" class="al-inline-form"><?= $csrfField ?><input type="hidden" name="para" value="active"><?= UI::button(['label' => 'Reabrir', 'type' => 'submit', 'variant' => 'ghost']) ?></form>
  <?php endif ?>
  <?php if ($idea['status'] !== 'archived'): ?>
  <form method="post" action="<?= $base ?>/situacao" class="al-inline-form"><?= $csrfField ?><input type="hidden" name="para" value="archived"><?= UI::button(['label' => 'Arquivar', 'type' => 'submit', 'variant' => 'ghost']) ?></form>
  <?php endif ?>
</div>
<?php endif ?>
</div>

<?php use ALista\UI; use App\Core\Form; ?>
<header class="al-page-head al-page-head--back">
  <?= UI::button(['label' => $backLabel('Meu perfil'), 'variant' => 'ghost', 'icon' => 'arrow-left', 'href' => $back('/meu-perfil'), 'class' => 'al-back']) ?>
  <h1 class="al-page-title">Perfis que você organiza</h1>
</header>
<?php if (count($profiles) > 1): ?>
<section class="al-section" aria-labelledby="em-uso">
  <h2 id="em-uso">De quem é a lista que você quer abrir?</h2>
  <ul class="al-rows">
  <?php foreach ($profiles as $p): $on = (int) $p['id'] === $acting; $own = $p['kind'] === 'personal'; ?>
    <li class="al-row">
      <span class="al-row__main"><?= UI::avatar(['name' => $p['display_name'], 'decorative' => true]) ?>
        <span class="al-row__text"><strong><?= $e($p['display_name']) ?></strong><small><?= $own ? 'Você' : 'Você cuida desta lista' ?><?= $on ? ' · aberta agora' : '' ?></small></span></span>
      <span class="al-row__actions">
        <?= Form::post('/meu-perfil/perfis/atuar', $csrf, ['label' => 'Abrir lista', 'variant' => 'primary', 'attrs' => ['aria-label' => $own ? 'Abrir a sua lista' : 'Abrir a lista de ' . $p['display_name']]], ['profile_id' => $p['id'], 'volta' => '/minha-lista']) ?>
        <?php if (!$own): ?><?= UI::button(['label' => 'Gostos e grupos', 'href' => '/meu-perfil/perfis/' . $p['id'], 'variant' => 'secondary', 'size' => 'compact', 'attrs' => ['aria-label' => 'Gostos e grupos de ' . $p['display_name']]]) ?><?php endif ?>
      </span>
    </li>
  <?php endforeach ?>
  </ul>
</section>
<?php endif ?>

<section class="al-section" id="novo" aria-labelledby="novo-titulo">
  <h2 id="novo-titulo">Criar perfil para alguém</h2>
  <p class="al-section__text">Para cuidar da lista de uma criança ou de quem pediu sua ajuda. A pessoa não precisa de conta nem de e-mail.</p>
  <form method="post" action="/meu-perfil/perfis" class="al-form" novalidate>
    <?= Form::csrf($csrf) ?>
    <?= UI::textField(['label' => 'Nome', 'name' => 'name', 'value' => is_string($form['name'] ?? null) ? $form['name'] : '', 'maxlength' => 80, 'required' => true, 'autocomplete' => 'off', 'error' => $form['error'] ?? null]) ?>
    <?php $days = ['' => 'Dia'] + array_combine(range(1, 31), array_map('strval', range(1, 31))); $months = ['' => 'Mês', 1 => 'janeiro', 'fevereiro', 'março', 'abril', 'maio', 'junho', 'julho', 'agosto', 'setembro', 'outubro', 'novembro', 'dezembro']; ?>
    <fieldset class="al-form__row">
      <legend class="al-label">Aniversário <span class="al-label__opt">(opcional, sem o ano)</span></legend>
      <?= UI::select(['label' => 'Dia', 'name' => 'birth_day', 'options' => $days, 'value' => is_string($form['birth_day'] ?? null) ? $form['birth_day'] : '']) ?>
      <?= UI::select(['label' => 'Mês', 'name' => 'birth_month', 'options' => $months, 'value' => is_string($form['birth_month'] ?? null) ? $form['birth_month'] : '']) ?>
    </fieldset>
    <?php if ($groups !== []): $picked = isset($form['error']) ? array_map('strval', array_filter((array) ($form['groups'] ?? []), 'is_scalar')) : null; ?>
    <fieldset class="al-fieldset">
      <legend class="al-label">Grupos que vão ver esta lista</legend>
      <?php foreach ($groups as $g): ?>
      <?= UI::checkbox(['label' => $g['name'], 'name' => 'groups[]', 'value' => (string) $g['id'], 'checked' => $picked === null || in_array((string) $g['id'], $picked, true)]) ?>
      <?php endforeach ?>
    </fieldset>
    <?php endif ?>
    <?= UI::privacyNote(['text' => 'Você vai ver quais presentes desta lista já foram escolhidos, mas não por quem. A sua própria lista continua sendo surpresa para você.']) ?>
    <?= UI::button(['label' => 'Criar perfil', 'type' => 'submit', 'icon' => 'plus', 'attrs' => ['data-al-busy' => 'Criando…']]) ?>
  </form>
</section>

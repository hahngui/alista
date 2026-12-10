<?php use ALista\UI; use App\Core\Form; ?>
<header class="al-page-head al-page-head--back">
  <?= UI::button(['label' => 'Meu perfil', 'variant' => 'ghost', 'icon' => 'arrow-left', 'href' => $back('/meu-perfil'), 'class' => 'al-back']) ?>
  <h1 class="al-page-title">Perfis</h1>
</header>
<section class="al-section" aria-labelledby="em-uso">
  <h2 id="em-uso">Em nome de quem você está atuando</h2>
  <p class="al-section__text">Escolha o perfil cuja lista você quer organizar agora.</p>
  <ul class="al-rows">
  <?php foreach ($profiles as $p): $on = (int) $p['id'] === $acting; ?>
    <li class="al-row">
      <span class="al-row__main"><?= UI::avatar(['name' => $p['display_name'], 'decorative' => true]) ?>
        <span class="al-row__text"><strong><?= $e($p['display_name']) ?></strong><small><?= $p['kind'] === 'personal' ? 'Seu perfil' : 'Perfil administrado' ?><?= $on ? ' · em uso' : '' ?></small></span></span>
      <span class="al-row__actions">
        <?php if (!$on): ?><?= Form::post('/meu-perfil/perfis/atuar', $csrf, ['label' => 'Usar este perfil'], ['profile_id' => $p['id']]) ?><?php endif ?>
        <?php if ($p['kind'] === 'managed'): ?><?= UI::button(['label' => 'Gerenciar', 'href' => '/meu-perfil/perfis/' . $p['id'], 'variant' => 'secondary', 'size' => 'compact']) ?><?php endif ?>
      </span>
    </li>
  <?php endforeach ?>
  </ul>
</section>

<section class="al-section" id="novo" aria-labelledby="novo-titulo">
  <h2 id="novo-titulo">Criar perfil administrado</h2>
  <p class="al-section__text">Para organizar a lista de uma criança ou de alguém que pediu sua ajuda. A pessoa não precisa de conta nem de e-mail.</p>
  <?= UI::alert(['title' => 'Como fica a visibilidade', 'message' => 'Como responsável, você vê os desejos deste perfil e o que ainda está disponível, para coordenar os presentes. Você não vê quem escolheu cada presente. Isso não dá acesso à sua lista pessoal nem à de outros adultos.']) ?>
  <form method="post" action="/meu-perfil/perfis" class="al-form" novalidate>
    <?= Form::csrf($csrf) ?>
    <?= UI::textField(['label' => 'Nome', 'name' => 'name', 'maxlength' => 80, 'required' => true]) ?>
    <?php $days = ['' => 'Dia'] + array_combine(range(1, 31), array_map('strval', range(1, 31))); $months = ['' => 'Mês', 1 => 'janeiro', 'fevereiro', 'março', 'abril', 'maio', 'junho', 'julho', 'agosto', 'setembro', 'outubro', 'novembro', 'dezembro']; ?>
    <fieldset class="al-form__row">
      <legend class="al-label">Aniversário <span class="al-label__opt">(opcional, sem o ano)</span></legend>
      <?= UI::select(['label' => 'Dia', 'name' => 'birth_day', 'options' => $days, 'value' => '']) ?>
      <?= UI::select(['label' => 'Mês', 'name' => 'birth_month', 'options' => $months, 'value' => '']) ?>
    </fieldset>
    <?= UI::button(['label' => 'Entendi, criar perfil', 'type' => 'submit', 'icon' => 'plus']) ?>
  </form>
</section>

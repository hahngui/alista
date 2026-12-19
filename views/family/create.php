<?php use ALista\UI; use App\Core\Form; ?>
<header class="al-page-head al-page-head--back">
  <?= UI::button(['label' => 'Família', 'variant' => 'ghost', 'icon' => 'arrow-left', 'href' => $back('/familia'), 'class' => 'al-back']) ?>
  <h1 class="al-page-title">Novo grupo</h1>
</header>
<form method="post" action="/familia/grupos" class="al-form" novalidate>
<?= Form::csrf($csrf) ?>
<?= UI::textField(['label' => 'Nome do grupo', 'name' => 'name', 'value' => $name ?? '', 'placeholder' => 'Ex.: Família Souza', 'maxlength' => 80, 'required' => true, 'error' => $error ?? null, 'help' => 'Aparece no convite. Use algo que a família reconheça.']) ?>
<?= UI::privacyNote(['text' => 'O grupo é privado: só entra quem recebe o link de convite. Se entrar alguém errado, você remove.']) ?>
<?= UI::button(['label' => 'Criar grupo', 'type' => 'submit', 'block' => true, 'attrs' => ['data-al-busy' => 'Criando…']]) ?>
</form>

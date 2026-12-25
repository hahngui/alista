<?php use ALista\UI; use App\Core\Form; ?>
<div class="al-auth">
<?= UI::logo(['layout' => 'horizontal']) ?>
<h1 class="al-auth__title">Como a família chama você?</h1>
<p class="al-auth__text">Este nome aparece para as pessoas dos seus grupos. Você pode mudar depois em Meu perfil.</p>
<form method="post" action="/entrar/nome" class="al-form" novalidate>
<?= Form::csrf($csrf) ?>
<?= UI::textField(['label' => 'Seu nome ou apelido', 'name' => 'name', 'value' => $name ?? '', 'autocomplete' => 'name', 'maxlength' => 80, 'required' => true, 'error' => $error ?? null, 'attrs' => ['autofocus' => true]]) ?>
<?= UI::button(['label' => 'Criar minha conta', 'type' => 'submit', 'block' => true, 'attrs' => ['data-al-busy' => 'Criando…']]) ?>
</form>
<?= UI::privacyNote(['text' => 'Seu e-mail não aparece para a família. Aniversário, gostos e tamanhos são opcionais.']) ?>
</div>

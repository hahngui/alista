<?php use ALista\UI; use App\Core\Form; ?>
<h1 class="al-page-title">Novo grupo</h1>
<form method="post" action="/familia/grupos" class="al-form" novalidate>
<?= Form::csrf($csrf) ?>
<?= UI::textField(['label' => 'Nome do grupo', 'name' => 'name', 'value' => $name ?? '', 'placeholder' => 'Ex.: Família Souza', 'maxlength' => 80, 'required' => true, 'error' => $error ?? null, 'help' => 'Aparece no convite. Use algo que a família reconheça.']) ?>
<?= UI::privacyNote(['text' => 'O grupo é privado. Quem recebe o link pede entrada, e você aprova cada pessoa.']) ?>
<?= UI::button(['label' => 'Criar grupo', 'type' => 'submit', 'block' => true, 'attrs' => ['data-al-busy' => 'Criando…']]) ?>
</form>

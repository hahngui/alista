<?php use ALista\UI; use App\Core\Form; ?>
<div class="al-auth">
<a href="/" class="al-auth__home" aria-label="A Lista, página inicial"><?= UI::logo(['layout' => 'horizontal']) ?></a>
<h1 class="al-auth__title">Digite o código</h1>
<p class="al-auth__text">Enviamos um código de 6 dígitos para <strong><?= $e($email) ?></strong>. Ele vale por 10 minutos. Confira também a caixa de spam.</p>
<form method="post" action="/entrar/codigo" class="al-form" novalidate>
<?= Form::csrf($csrf) ?>
<?= UI::textField(['label' => 'Código', 'name' => 'code', 'inputmode' => 'numeric', 'autocomplete' => 'one-time-code', 'maxlength' => 7, 'placeholder' => '000000', 'required' => true, 'error' => $error ?? null, 'attrs' => ['autofocus' => true, 'pattern' => '[0-9 ]*']]) ?>
<?= UI::button(['label' => 'Entrar', 'type' => 'submit', 'block' => true, 'attrs' => ['data-al-busy' => 'Conferindo…']]) ?>
</form>
<div class="al-auth__actions">
<form method="post" action="/entrar/reenviar">
<?= Form::csrf($csrf) ?>
<?= UI::button(['label' => $wait > 0 ? "Reenviar código em {$wait}s" : 'Reenviar código', 'type' => 'submit', 'disabled' => $wait > 0, 'attrs' => ['data-al-countdown' => $wait > 0 ? (string) $wait : null]]) ?>
</form>
<?= UI::link(['label' => 'Usar outro e-mail', 'href' => '/entrar', 'chevron' => false]) ?>
</div>
</div>

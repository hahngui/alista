<?php use ALista\UI; use App\Core\Form; ?>
<div class="al-auth">
<a href="/" class="al-auth__home" aria-label="A Lista, página inicial"><?= UI::logo(['layout' => 'horizontal']) ?></a>
<?php // U16: antes de enviar, o texto diz o que vai acontecer (não "enviamos"). ?>
<h1 class="al-auth__title"><?= !empty($invite) ? 'Convite para ' . $e($invite) : 'Qual é o seu e-mail?' ?></h1>
<?php if (!empty($deleted)): ?>
<?= UI::alert(['tone' => 'success', 'message' => 'Sua conta foi excluída. Obrigado por ter usado A Lista.']) ?>
<?php elseif (!empty($lost)): ?>
<?= UI::alert(['message' => 'Entre para continuar de onde você parou.']) ?>
<?php endif ?>
<p class="al-auth__text"><?= !empty($invite)
    ? 'Entre com seu e-mail. Depois de confirmar o código, você já entra no grupo.'
    : 'Vamos enviar um código de 6 dígitos. Você não precisa criar senha. Se for sua primeira vez, a conta é criada em seguida.' ?></p>
<form method="post" action="/entrar" class="al-form" novalidate>
<?= Form::csrf($csrf) ?>
<?= UI::textField(['label' => 'E-mail', 'name' => 'email', 'type' => 'email', 'value' => $email ?? '', 'autocomplete' => 'email', 'inputmode' => 'email', 'required' => true, 'error' => $error ?? null, 'attrs' => ['autofocus' => true]]) ?>
<?= UI::button(['label' => !empty($invite) ? 'Continuar com e-mail' : 'Receber código', 'type' => 'submit', 'block' => true, 'attrs' => ['data-al-busy' => 'Enviando…']]) ?>
</form>
</div>

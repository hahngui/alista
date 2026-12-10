<?php use ALista\UI; use App\Core\Form; ?>
<div class="al-auth">
<?= UI::logo(['layout' => 'horizontal']) ?>
<h1 class="al-auth__title">Entrar em A Lista</h1>
<?php if (!empty($deleted)): ?>
<?= UI::alert(['tone' => 'success', 'message' => 'Sua conta foi excluída. Obrigado por ter usado A Lista.']) ?>
<?php elseif (!empty($invite)): ?>
<?= UI::alert(['message' => 'Entre para pedir entrada no grupo ' . $invite . '. Um administrador aprova o pedido.']) ?>
<?php elseif (!empty($lost)): ?>
<?= UI::alert(['message' => 'Entre para continuar de onde você parou.']) ?>
<?php endif ?>
<p class="al-auth__text">Enviamos um código de 6 dígitos para o seu e-mail. Não precisa de senha. Se for sua primeira vez, a conta é criada em seguida.</p>
<form method="post" action="/entrar" class="al-form" novalidate>
<?= Form::csrf($csrf) ?>
<?= UI::textField(['label' => 'E-mail', 'name' => 'email', 'type' => 'email', 'value' => $email ?? '', 'autocomplete' => 'email', 'inputmode' => 'email', 'required' => true, 'error' => $error ?? null, 'attrs' => ['autofocus' => true]]) ?>
<?= UI::button(['label' => 'Receber código', 'type' => 'submit', 'block' => true, 'attrs' => ['data-al-busy' => 'Enviando…']]) ?>
</form>
</div>

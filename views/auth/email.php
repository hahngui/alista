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
<form method="post" action="/entrar" class="al-form" data-al-guard="<?= \App\Services\BotGuard::POW_BITS ?>" novalidate>
<?= Form::csrf($csrf) ?>
<input type="hidden" name="selo" value="<?= $e($seal) ?>">
<input type="hidden" name="prova" value="">
<?php // Armadilha para robôs: fora da tela, do teclado e do leitor de tela. Estilo aqui para não depender do CSS em cache. ?>
<div style="position:absolute;left:-9999px;width:1px;height:1px;overflow:hidden" aria-hidden="true"><label>Deixe em branco <input type="text" name="<?= \App\Services\BotGuard::TRAP ?>" value="" tabindex="-1" autocomplete="off"></label></div>
<?= UI::textField(['label' => 'E-mail', 'name' => 'email', 'type' => 'email', 'value' => $email ?? '', 'autocomplete' => 'email', 'inputmode' => 'email', 'required' => true, 'error' => $error ?? null, 'attrs' => ['autofocus' => empty($question)]]) ?>
<?php if (!empty($question)): ?>
<?= UI::textField(['label' => $question, 'name' => 'soma', 'inputmode' => 'numeric', 'autocomplete' => 'off', 'maxlength' => 2, 'required' => true, 'error' => $questionError ?? null, 'help' => 'Só para confirmar que você não é um robô. Responda com um número.', 'attrs' => ['autofocus' => true]]) ?>
<?php endif ?>
<?= UI::button(['label' => !empty($invite) ? 'Continuar com e-mail' : 'Receber código', 'type' => 'submit', 'block' => true, 'attrs' => ['data-al-busy' => 'Enviando…']]) ?>
</form>
</div>
<script src="<?= $e(\App\Core\Assets::url('/entrar.js')) ?>" defer></script>

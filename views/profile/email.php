<?php use ALista\UI; use App\Core\Form; ?>
<header class="al-page-head al-page-head--back">
  <?= UI::button(['label' => 'Meu perfil', 'variant' => 'ghost', 'icon' => 'arrow-left', 'href' => $back('/meu-perfil'), 'class' => 'al-back']) ?>
  <h1 class="al-page-title">E-mail de acesso</h1>
</header>
<p class="al-section__text">Atual: <strong><?= $e($email) ?></strong>. O e-mail não aparece para a família.</p>

<?php if ($step === 'reauth'): ?>
  <p class="al-section__text">Para trocar, primeiro confirme que é você com um código enviado ao e-mail atual.</p>
  <?= Form::post('/meu-perfil/email/confirmar', $csrf, ['label' => 'Enviar código para o e-mail atual', 'variant' => 'primary', 'icon' => 'mail']) ?>
<?php elseif ($step === 'reauth_code'): ?>
  <form method="post" action="/meu-perfil/email/confirmar/codigo" class="al-form" novalidate>
    <?= Form::csrf($csrf) ?>
    <?= UI::textField(['label' => 'Código enviado para o e-mail atual', 'name' => 'code', 'inputmode' => 'numeric', 'autocomplete' => 'one-time-code', 'maxlength' => 7, 'required' => true]) ?>
    <?= UI::button(['label' => 'Confirmar', 'type' => 'submit']) ?>
  </form>
  <?= Form::post('/meu-perfil/email/cancelar', $csrf, ['label' => 'Cancelar']) ?>
<?php elseif ($step === 'new'): ?>
  <form method="post" action="/meu-perfil/email" class="al-form" novalidate>
    <?= Form::csrf($csrf) ?>
    <?= UI::textField(['label' => 'Novo e-mail', 'name' => 'email', 'type' => 'email', 'autocomplete' => 'email', 'required' => true, 'help' => 'Enviamos um código para confirmar o novo endereço. Só então a troca acontece.']) ?>
    <?= UI::button(['label' => 'Enviar código', 'type' => 'submit']) ?>
  </form>
<?php else: ?>
  <form method="post" action="/meu-perfil/email/codigo" class="al-form" novalidate>
    <?= Form::csrf($csrf) ?>
    <?= UI::textField(['label' => 'Código enviado para ' . $newEmail, 'name' => 'code', 'inputmode' => 'numeric', 'autocomplete' => 'one-time-code', 'maxlength' => 7, 'required' => true, 'help' => 'Ao confirmar, avisamos o e-mail anterior e desconectamos os outros aparelhos.']) ?>
    <?= UI::button(['label' => 'Trocar e-mail', 'type' => 'submit']) ?>
  </form>
  <?= Form::post('/meu-perfil/email/cancelar', $csrf, ['label' => 'Cancelar']) ?>
<?php endif ?>

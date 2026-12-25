<?php use ALista\UI; use App\Core\Form; ?>
<header class="al-page-head al-page-head--back">
  <?= UI::button(['label' => 'Meu perfil', 'variant' => 'ghost', 'icon' => 'arrow-left', 'href' => $back('/meu-perfil'), 'class' => 'al-back']) ?>
  <h1 class="al-page-title">E-mail de acesso</h1>
</header>
<p class="al-section__text">Atual: <strong><?= $e($email) ?></strong>. O e-mail não aparece para a família.</p>

<?php if ($step === 'reauth'): ?>
<section class="al-section" aria-label="Confirmar que é você">
  <?php if (!empty($error)): ?><?= UI::alert(['tone' => 'error', 'message' => $error]) ?><?php endif ?>
  <p class="al-section__text">Para trocar, primeiro confirme que é você com um código enviado ao e-mail atual.</p>
  <?= Form::post('/meu-perfil/email/confirmar', $csrf, ['label' => 'Enviar código para o e-mail atual', 'variant' => 'primary', 'size' => 'md', 'icon' => 'mail', 'attrs' => ['data-al-busy' => 'Enviando…']]) ?>
</section>
<?php elseif ($step === 'reauth_code'):
  $codeAction = '/meu-perfil/email/confirmar/codigo'; $codeLabel = 'Código enviado para o e-mail atual'; $codeSubmit = 'Confirmar';
  $resendAction = '/meu-perfil/email/confirmar'; $cancelAction = '/meu-perfil/email/cancelar';
  require __DIR__ . '/../partials/codigo.php';
elseif ($step === 'new'): ?>
  <form method="post" action="/meu-perfil/email" class="al-form" novalidate>
    <?= Form::csrf($csrf) ?>
    <?= UI::textField(['label' => 'Novo e-mail', 'name' => 'email', 'type' => 'email', 'value' => $typed, 'autocomplete' => 'email', 'inputmode' => 'email', 'required' => true, 'error' => $error ?? null, 'help' => 'Enviamos um código para confirmar o novo endereço. Só então a troca acontece.']) ?>
    <?= UI::button(['label' => 'Enviar código', 'type' => 'submit', 'attrs' => ['data-al-busy' => 'Enviando…']]) ?>
  </form>
<?php else:
  $codeAction = '/meu-perfil/email/codigo'; $codeLabel = 'Código enviado para ' . $newEmail; $codeSubmit = 'Trocar e-mail';
  $codeHelp = 'Ao confirmar, avisamos o e-mail anterior e desconectamos os outros aparelhos.';
  $resendAction = '/meu-perfil/email'; $resendFields = ['email' => $newEmail]; $cancelAction = '/meu-perfil/email/cancelar';
  require __DIR__ . '/../partials/codigo.php';
endif ?>

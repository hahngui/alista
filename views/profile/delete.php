<?php use ALista\UI; use App\Core\Form; ?>
<header class="al-page-head al-page-head--back">
  <?= UI::button(['label' => 'Meu perfil', 'variant' => 'ghost', 'icon' => 'arrow-left', 'href' => $back('/meu-perfil'), 'class' => 'al-back']) ?>
  <h1 class="al-page-title">Excluir conta</h1>
</header>
<p class="al-section__text">Antes, se quiser, <a href="/meu-perfil/exportar">baixe uma cópia dos seus dados</a>. A exclusão não pode ser desfeita.</p>

<section class="al-section" aria-labelledby="consequencias">
  <h2 id="consequencias">O que acontece</h2>
  <ul class="al-bullets">
    <li>Seus desejos saem da lista da família e os presentes reservados para você são encerrados. Quem já comprou fica com o presente e recebe um aviso sem detalhes.</li>
    <li>Reservas que você fez e ainda não comprou voltam a ficar disponíveis. Compras já feitas continuam bloqueando o item, sem mostrar seu nome.</li>
    <li>Você sai dos grupos, dos coletivos e dos amigos-secretos. Valores que você já pagou em coletivos ficam registrados para devolução.</li>
    <li>Suas preferências, ideias, alertas de preço e avisos são apagados, e todos os aparelhos são desconectados.</li>
  </ul>
</section>

<?php if ($blockers !== []): ?>
<section class="al-section" aria-labelledby="pendencias">
  <h2 id="pendencias">Resolva antes de excluir</h2>
  <?php foreach ($blockers as $b): ?>
    <div class="al-row al-row--stack">
      <span><?= $e($b['message']) ?></span>
      <span><?= UI::button(['label' => $b['label'], 'href' => $b['href'], 'variant' => 'secondary', 'size' => 'compact']) ?></span>
    </div>
  <?php endforeach ?>
</section>
<?php elseif ($step === 'reauth'): ?>
<section class="al-section" aria-label="Confirmar que é você">
  <?php if (!empty($error)): ?><?= UI::alert(['tone' => 'error', 'message' => $error]) ?><?php endif ?>
  <p class="al-section__text">Para continuar, confirme que é você com um código enviado ao seu e-mail.</p>
  <?= Form::post('/meu-perfil/excluir/confirmar', $csrf, ['label' => 'Enviar código', 'variant' => 'primary', 'size' => 'md', 'icon' => 'mail', 'attrs' => ['data-al-busy' => 'Enviando…']]) ?>
</section>
<?php elseif ($step === 'reauth_code'):
  $codeAction = '/meu-perfil/excluir/confirmar/codigo'; $codeLabel = 'Código enviado para o seu e-mail'; $codeSubmit = 'Confirmar';
  $resendAction = '/meu-perfil/excluir/confirmar'; $cancelHref = '/meu-perfil';
  require __DIR__ . '/../partials/codigo.php';
else: ?>
  <form method="post" action="/meu-perfil/excluir" class="al-form" novalidate>
    <?= Form::csrf($csrf) ?>
    <?= UI::textField(['label' => 'Digite EXCLUIR para confirmar', 'name' => 'confirm', 'autocomplete' => 'off', 'required' => true, 'error' => $error ?? null]) ?>
    <?= UI::button(['label' => 'Excluir minha conta', 'type' => 'submit', 'variant' => 'danger', 'icon' => 'trash-2', 'attrs' => ['data-al-busy' => 'Excluindo…']]) ?>
    <?= UI::button(['label' => 'Desistir e manter a conta', 'href' => '/meu-perfil', 'variant' => 'ghost']) ?>
  </form>
<?php endif ?>

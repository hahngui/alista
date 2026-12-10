<?php use ALista\UI; use App\Core\Form; ?>
<div class="al-auth">
<?= UI::logo(['layout' => 'horizontal']) ?>
<?php if ($state !== 'valid'): ?>
  <h1 class="al-auth__title"><?= $state === 'invalid' ? 'Convite não encontrado' : 'Este convite não vale mais' ?></h1>
  <p class="al-auth__text"><?= $state === 'expired' ? 'O link venceu. Convites valem por 7 dias.' : 'O link foi cancelado ou está incompleto.' ?> Peça um novo link a quem convidou você.</p>
  <?= UI::button(['label' => 'Ir para A Lista', 'href' => '/', 'variant' => 'secondary']) ?>
<?php else: ?>
  <p class="al-eyebrow">Convite</p>
  <h1 class="al-auth__title"><?= $e($groupName) ?></h1>
  <?php if ($membership === 'anonymous'): ?>
    <p class="al-auth__text">Você foi convidado para este grupo em A Lista. Entre com seu e-mail para pedir entrada. Um administrador do grupo aprova o pedido antes de você ver a família.</p>
    <?= UI::button(['label' => 'Entrar e pedir entrada', 'href' => '/entrar', 'block' => true]) ?>
  <?php elseif ($membership === 'approved'): ?>
    <?= UI::alert(['tone' => 'success', 'message' => 'Você já participa deste grupo.']) ?>
    <?= UI::button(['label' => 'Ver o grupo', 'href' => '/familia/grupos/' . $groupId, 'block' => true]) ?>
  <?php elseif ($membership === 'pending'): ?>
    <?= UI::alert(['title' => 'Pedido enviado', 'message' => 'Agora é só aguardar: um administrador do grupo precisa aprovar sua entrada. Você recebe um e-mail quando isso acontecer.']) ?>
    <div class="al-actions">
      <?= UI::button(['label' => 'Adicionar meus desejos', 'href' => '/minha-lista', 'variant' => 'secondary']) ?>
      <?= UI::button(['label' => 'Ir para o início', 'href' => '/inicio', 'variant' => 'secondary']) ?>
    </div>
  <?php else: ?>
    <p class="al-auth__text">Peça entrada no grupo. Nada da sua lista é compartilhado automaticamente: você escolhe depois o que cada grupo vê.</p>
    <form method="post" action="/convite/<?= $e($token) ?>" class="al-form">
      <?= Form::csrf($csrf) ?>
      <?= UI::button(['label' => 'Pedir entrada', 'type' => 'submit', 'block' => true, 'attrs' => ['data-al-busy' => 'Enviando…']]) ?>
    </form>
  <?php endif ?>
<?php endif ?>
</div>

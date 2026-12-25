<?php use ALista\UI; use App\Core\Form; ?>
<div class="al-auth">
<?= UI::logo(['layout' => 'horizontal']) ?>
<?php if ($r === null): ?>
  <h1 class="al-auth__title">Este link não vale mais</h1>
  <p class="al-auth__text">O convite venceu, foi cancelado ou já foi usado. Peça um novo a quem enviou.</p>
  <?= UI::button(['label' => 'Ir para A Lista', 'href' => '/', 'variant' => 'secondary']) ?>
<?php else: ?>
  <h1 class="al-auth__title"><?= $r['kind'] === 'transfer' ? 'Transferência de perfil' : 'Convite para organizar um perfil' ?></h1>
  <p class="al-auth__text"><?= $e($r['from_name']) ?> <?= $r['kind'] === 'transfer' ? 'quer transferir para você o perfil de ' . $e($r['profile_name']) . ', para que você organize a sua própria lista.' : 'convidou você para ser responsável pelo perfil de ' . $e($r['profile_name']) . '. Responsáveis organizam a lista e veem o que ainda está disponível, sem ver quem escolheu cada presente.' ?></p>
  <?php if (!$loggedIn): ?>
    <p class="al-auth__text">Entre com o e-mail que recebeu o convite (<?= $e($maskedEmail) ?>).</p>
    <?= UI::button(['label' => 'Entrar para aceitar', 'href' => '/entrar', 'block' => true]) ?>
  <?php elseif (!$emailMatches): ?>
    <?= UI::alert(['tone' => 'warning', 'message' => 'Você entrou como ' . $myEmail . ', mas este convite é para ' . $maskedEmail . '.']) ?>
    <form method="post" action="/sair" class="al-form">
      <?= Form::csrf($csrf) ?>
      <input type="hidden" name="volta" value="/perfil-convite/<?= $e($token) ?>">
      <?= UI::button(['label' => 'Entrar com o outro e-mail', 'type' => 'submit', 'block' => true]) ?>
    </form>
    <?= UI::button(['label' => 'Voltar para A Lista', 'href' => '/inicio', 'variant' => 'ghost', 'block' => true]) ?>
  <?php elseif ($r['status'] === 'accepted'): ?>
    <?= UI::alert(['message' => 'Você já aceitou. Falta ' . $r['from_name'] . ' confirmar a transferência. Você recebe um aviso quando terminar.']) ?>
    <?= UI::button(['label' => 'Ir para A Lista', 'href' => '/inicio', 'variant' => 'secondary', 'block' => true]) ?>
  <?php else: ?>
    <form method="post" action="/perfil-convite/<?= $e($token) ?>" class="al-form">
      <?= Form::csrf($csrf) ?>
      <?= UI::button(['label' => 'Aceitar', 'type' => 'submit', 'block' => true, 'attrs' => ['data-al-busy' => 'Aceitando…']]) ?>
    </form>
  <?php endif ?>
<?php endif ?>
</div>

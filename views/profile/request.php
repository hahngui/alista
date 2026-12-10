<?php use ALista\UI; use App\Core\Form; ?>
<div class="al-auth">
<?= UI::logo(['layout' => 'horizontal']) ?>
<?php if ($r === null): ?>
  <h1 class="al-auth__title">Este link não vale mais</h1>
  <p class="al-auth__text">O convite venceu, foi cancelado ou já foi usado. Peça um novo a quem enviou.</p>
<?php else: ?>
  <h1 class="al-auth__title"><?= $r['kind'] === 'transfer' ? 'Transferência de perfil' : 'Convite para organizar um perfil' ?></h1>
  <p class="al-auth__text"><?= $e($r['from_name']) ?> <?= $r['kind'] === 'transfer' ? 'quer transferir para você o perfil de ' . $e($r['profile_name']) . ', para que você organize a sua própria lista.' : 'convidou você para ser responsável pelo perfil de ' . $e($r['profile_name']) . '. Responsáveis organizam a lista e veem o que ainda está disponível, sem ver quem escolheu cada presente.' ?></p>
  <?php if (!$loggedIn): ?>
    <p class="al-auth__text">Entre com o e-mail que recebeu o convite (<?= $e($maskedEmail) ?>).</p>
    <?= UI::button(['label' => 'Entrar para aceitar', 'href' => '/entrar', 'block' => true]) ?>
  <?php elseif (!$emailMatches): ?>
    <?= UI::alert(['tone' => 'warning', 'message' => 'Você entrou com outro e-mail. Este convite é para ' . $maskedEmail . '.']) ?>
  <?php elseif ($r['status'] === 'accepted'): ?>
    <?= UI::alert(['message' => 'Você já aceitou. Falta o responsável confirmar a transferência.']) ?>
  <?php else: ?>
    <form method="post" action="/perfil-convite/<?= $e($token) ?>" class="al-form">
      <?= Form::csrf($csrf) ?>
      <?= UI::button(['label' => 'Aceitar', 'type' => 'submit', 'block' => true]) ?>
    </form>
  <?php endif ?>
<?php endif ?>
</div>

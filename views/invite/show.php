<?php use ALista\UI; use App\Core\Form; ?>
<div class="al-auth">
<?= UI::logo(['layout' => 'horizontal']) ?>
<?php if ($state !== 'valid'): ?>
  <h1 class="al-auth__title"><?= $state === 'invalid' ? 'Convite não encontrado' : 'Este convite não vale mais' ?></h1>
  <p class="al-auth__text"><?= $state === 'expired' ? 'O link venceu. Convites valem por 30 dias.' : 'O link foi cancelado ou veio incompleto. Se você copiou, confira se pegou o endereço inteiro.' ?> Peça um novo link a quem convidou você.</p>
  <?= UI::button(['label' => 'Ir para A Lista', 'href' => '/', 'variant' => 'secondary']) ?>
<?php else: ?>
  <p class="al-eyebrow">Convite</p>
  <h1 class="al-auth__title"><?= $e($groupName) ?></h1>
  <?php if ($membership === 'anonymous'): ?>
    <p class="al-auth__text">Este é um convite para entrar no grupo da família em A Lista, onde cada um conta o que quer ganhar. Entre com seu e-mail: chega um código, você digita e já está no grupo.</p>
    <?= UI::button(['label' => 'Entrar no grupo', 'href' => '/entrar', 'block' => true]) ?>
  <?php elseif ($membership === 'approved'): ?>
    <?= UI::alert(['tone' => 'success', 'message' => 'Você já participa deste grupo.']) ?>
    <?= UI::button(['label' => 'Ver o grupo', 'href' => '/familia/grupos/' . $groupId, 'block' => true]) ?>
  <?php else: ?>
    <p class="al-auth__text">Toque para entrar. O grupo passa a ver seus desejos, e você vê os desejos de quem está nele.</p>
    <form method="post" action="/convite/<?= $e($token) ?>" class="al-form">
      <?= Form::csrf($csrf) ?>
      <?= UI::button(['label' => 'Entrar no grupo', 'type' => 'submit', 'block' => true, 'attrs' => ['data-al-busy' => 'Entrando…']]) ?>
    </form>
  <?php endif ?>
<?php endif ?>
</div>

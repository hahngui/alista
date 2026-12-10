<?php use ALista\UI; use App\Core\Form; ?>
<div class="al-auth">
<?= UI::logo(['layout' => 'horizontal']) ?>
<p class="al-eyebrow">Conectar assistente</p>
<h1 class="al-auth__title">Deixar <?= $e($clientName) ?> usar sua lista?</h1>
<p class="al-auth__text">Você está em A Lista como <strong><?= $e($userName) ?></strong> (<?= $e($userEmail) ?>).
<?php if ($verifiedHost): ?>O pedido vem de <strong><?= $e($verifiedHost) ?></strong>.<?php endif ?>
Se permitir, você volta para <strong><?= $e($returnHost) ?></strong>.</p>
<ul class="al-rows">
  <li class="al-row"><span class="al-row__text"><strong>Ver sua lista e a da família</strong><small>Só das pessoas dos seus grupos, como você vê aqui.</small></span></li>
  <li class="al-row"><span class="al-row__text"><strong>Adicionar desejos para você</strong><small>Ele pergunta antes de mostrar para algum grupo.</small></span></li>
  <li class="al-row"><span class="al-row__text"><strong>Reservar presentes quando você pedir</strong><small>Do mesmo jeito que o botão Reservar.</small></span></li>
</ul>
<?= UI::alert(['tone' => 'success', 'title' => 'A surpresa continua', 'message' => 'O assistente também não fica sabendo o que reservaram para você.']) ?>
<form method="post" action="/oauth/autorizar" class="al-form">
<?= Form::csrf($csrf) ?>
<?php foreach ($params as $k => $v): ?>
<input type="hidden" name="<?= $e($k) ?>" value="<?= $e($v) ?>">
<?php endforeach ?>
<?= UI::button(['label' => 'Permitir', 'type' => 'submit', 'name' => 'decisao', 'value' => 'permitir', 'block' => true, 'attrs' => ['data-al-busy' => 'Conectando…']]) ?>
<?= UI::button(['label' => 'Agora não', 'type' => 'submit', 'name' => 'decisao', 'value' => 'negar', 'variant' => 'secondary', 'block' => true]) ?>
</form>
<p class="al-auth__text"><small>Para desconectar depois: Meu perfil, Assistentes conectados.</small></p>
</div>

<?php use ALista\UI; use App\Core\Form; ?>
<header class="al-page-head al-page-head--back">
  <?= UI::button(['label' => 'Meu perfil', 'variant' => 'ghost', 'icon' => 'arrow-left', 'href' => $back('/meu-perfil'), 'class' => 'al-back']) ?>
  <h1 class="al-page-title">Aparelhos conectados</h1>
</header>
<p class="al-section__text">Você fica conectado por muitos meses em cada aparelho. Se usou um aparelho que não é seu, desconecte aqui.</p>
<ul class="al-rows">
<?php foreach ($sessions as $s): ?>
  <li class="al-row">
    <span class="al-row__text"><strong><?= $e(\App\Controllers\ProfileController::deviceName($s['user_agent'])) ?><?= $s['current'] ? ' (este aparelho)' : '' ?></strong>
      <small>Entrou em <?= $e(Form::when($s['created_at'])) ?> · último uso <?= $e(Form::when($s['last_seen_at'])) ?></small></span>
    <?= Form::post('/meu-perfil/sessoes/' . $s['id'] . '/encerrar', $csrf, ['label' => $s['current'] ? 'Sair deste aparelho' : 'Desconectar']) ?>
  </li>
<?php endforeach ?>
</ul>
<?php if (count($sessions) > 1): ?>
<div class="al-section">
<?= Form::post('/meu-perfil/sessoes/encerrar-todas', $csrf, ['label' => 'Desconectar todos os outros aparelhos', 'icon' => 'log-out']) ?>
</div>
<?php endif ?>

<?php use ALista\UI; use App\Core\Form; ?>
<header class="al-page-head al-page-head--back">
  <?= UI::button(['label' => 'Meu perfil', 'variant' => 'ghost', 'icon' => 'arrow-left', 'href' => $back('/meu-perfil'), 'class' => 'al-back']) ?>
  <h1 class="al-page-title">Assistentes conectados</h1>
</header>
<p class="al-section__text">ChatGPT, Claude e outros assistentes que podem ver e mexer na sua lista em seu nome.</p>
<?php if ($grants === []): ?>
<?= UI::emptyState(['title' => 'Nenhum assistente conectado', 'text' => 'Você pode usar A Lista conversando com o ChatGPT ou o Claude.', 'action' => ['label' => 'Ver como conectar', 'href' => '/conectar-assistente']]) ?>
<?php else: ?>
<ul class="al-rows">
<?php foreach ($grants as $g): ?>
  <li class="al-row">
    <span class="al-row__text"><strong><?= $e($g['client']) ?></strong>
      <small>Conectado em <?= $e(Form::when($g['created_at'])) ?><?= $g['last_used_at'] ? ' · último uso ' . $e(Form::when($g['last_used_at'])) : '' ?></small></span>
    <?= Form::post('/meu-perfil/assistentes/' . $g['id'] . '/desconectar', $csrf, ['label' => 'Desconectar']) ?>
  </li>
<?php endforeach ?>
</ul>
<div class="al-section"><?= UI::link(['label' => 'Como conectar outro assistente', 'href' => '/conectar-assistente']) ?></div>
<?php endif ?>

<?php use ALista\UI; use App\Core\Form; ?>
<header class="al-page-head al-page-head--back">
  <?= UI::button(['label' => $backLabel('Família'), 'variant' => 'ghost', 'icon' => 'arrow-left', 'href' => $back('/familia'), 'class' => 'al-back']) ?>
  <h1 class="al-page-title">Lista de <?= $e($profile['display_name']) ?></h1>
</header>
<p class="al-section__text"><a class="al-link" href="#prefs">Gostos e tamanhos</a></p>
<?php if ($profile['kind'] === 'managed'): ?>
<p class="al-section__text">Quem cuida desta lista: <?= $e(implode(', ', array_column($managers, 'display_name'))) ?>.</p>
<?php endif ?>
<?php if ($b = Form::birthday($profile['birth_day'], $profile['birth_month'])): ?>
<p class="al-section__text">Aniversário: <?= $e($b) ?></p>
<?php endif ?>

<?php if (isset($wishes) && $wishes !== null): ?>
<?php require __DIR__ . '/../desejo/_lista-familiar.php'; ?>
<section class="al-section" aria-labelledby="surpresa">
  <h2 id="surpresa">Para acertar no presente</h2>
  <?php if (!$canManage): $askProfileId = (int) $profile['id']; $askWishId = null; $askName = (string) $profile['display_name']; $askBack = '/familia/perfis/' . (int) $profile['id']; require __DIR__ . '/../perguntas/_perguntar.php'; endif ?>
  <p><?= UI::link(['label' => 'Anotar uma ideia para surpreender', 'href' => '/vou-presentear/ideias/nova?perfil=' . (int) $profile['id']]) ?></p>
  <p><?= UI::link(['label' => 'Organizar um presente coletivo', 'href' => '/coletivos/novo?perfil=' . (int) $profile['id'] . '&volta=/familia/perfis/' . (int) $profile['id']]) ?></p>
</section>
<?php endif ?>

<section class="al-section" aria-labelledby="prefs">
  <h2 id="prefs">Gostos e tamanhos</h2>
  <?php $has = $prefs['likes'] || $prefs['avoid'] || $prefs['colors'] || $prefs['notes'] || $prefs['sizes']; ?>
  <?php if (!$has): ?>
    <p class="al-section__text"><?= $e($profile['display_name']) ?> ainda não contou do que gosta.</p>
  <?php else: ?>
  <dl class="al-prefs">
    <?php if ($prefs['likes']): ?><dt>Gosta de</dt><dd><?= nl2br($e($prefs['likes'])) ?></dd><?php endif ?>
    <?php if ($prefs['avoid']): ?><dt>Prefere evitar</dt><dd><?= nl2br($e($prefs['avoid'])) ?></dd><?php endif ?>
    <?php if ($prefs['colors']): ?><dt>Cores</dt><dd><?= $e($prefs['colors']) ?></dd><?php endif ?>
    <?php foreach ($prefs['sizes'] as $s): ?>
      <dt>Tamanho de <?= $e($s['item']) ?></dt><dd><?= $e($s['size']) ?><?= $s['brand'] ? ' (' . $e($s['brand']) . ')' : '' ?><?= $s['note'] ? ' · ' . $e($s['note']) : '' ?></dd>
    <?php endforeach ?>
    <?php if ($prefs['notes']): ?><dt>Observações</dt><dd><?= nl2br($e($prefs['notes'])) ?></dd><?php endif ?>
  </dl>
  <?php endif ?>
  <?php if ($canManage): ?>
    <?= UI::button(['label' => 'Editar gostos e tamanhos', 'href' => '/meu-perfil/perfis/' . $profile['id'], 'variant' => 'secondary']) ?>
  <?php endif ?>
</section>

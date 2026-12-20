<?php
/** Ocasião do grupo (PRD 9). Variáveis: $occasion, $participants, $admin, $next, $days, $csrf. */
use ALista\UI;
use App\Services\OccasionService;

$id = (int) $occasion['id'];
$money = static fn ($c) => $c === null ? null : UI::money((int) $c / 100);
$min = $money($occasion['budget_min_cents']);
$max = $money($occasion['budget_max_cents']);
$range = $min && $max ? $min . ' a ' . $max : ($max ? 'até ' . $max : ($min ? 'a partir de ' . $min : null));
?>
<header class="al-page-head">
  <?= UI::button(['label' => 'Datas', 'variant' => 'ghost', 'icon' => 'arrow-left', 'href' => $back('/ocasioes'), 'class' => 'al-back']) ?>
</header>
<p class="al-section__text"><?= $e($occasion['group_name']) ?></p>
<h1 class="al-page-title"><?= $e($occasion['name']) ?></h1>
<dl class="al-facts">
  <dt>Data</dt><dd><?= $e(date('d/m/Y', strtotime($next))) ?> · <?= $e(OccasionService::whenText($days, $next, false)) ?><?= (int) $occasion['yearly'] === 1 ? ' · todo ano' : '' ?></dd>
  <?php if ($range): ?><dt>Presente</dt><dd><?= $e($range) ?></dd><?php endif ?>
</dl>
<?php if ($occasion['notes']): ?><p class="al-detail__desc"><?= nl2br($e($occasion['notes'])) ?></p><?php endif ?>

<?php if ($participants !== []): ?>
<section class="al-section">
  <h2>Quem participa</h2>
  <ul class="al-rows">
    <?php foreach ($participants as $p): ?>
    <li class="al-row">
      <div class="al-row__main"><?= UI::avatar(['name' => $p['display_name'], 'size' => 'sm', 'decorative' => true]) ?><strong><?= $e($p['display_name']) ?></strong></div>
      <?= UI::link(['label' => 'Ver lista', 'href' => '/familia/perfis/' . (int) $p['id'] . '?volta=/ocasioes/' . (int) $occasion['id']]) ?>
    </li>
    <?php endforeach ?>
  </ul>
</section>
<?php endif ?>
<p class="al-help">A data não muda nada nas listas: ninguém fica sabendo dos presentes quando ela passar.</p>

<?php if ($admin): ?>
<div class="al-actions">
  <?= UI::button(['label' => 'Editar', 'variant' => 'secondary', 'icon' => 'pencil', 'href' => '/ocasioes/' . $id . '/editar']) ?>
  <?= UI::button(['label' => 'Cancelar ocasião', 'variant' => 'ghost', 'attrs' => ['data-al-dialog-open' => 'cancelar-ocasiao']]) ?>
</div>
<?= UI::dialog(['id' => 'cancelar-ocasiao', 'title' => 'Cancelar esta ocasião?', 'text' => 'A data sai do calendário do grupo. Os presentes já escolhidos continuam como estão.',
    'action' => '/ocasioes/' . $id . '/cancelar', 'hidden' => '<input type="hidden" name="_csrf" value="' . $e($csrf) . '">', 'confirm' => ['label' => 'Cancelar ocasião', 'variant' => 'danger']]) ?>
<?php endif ?>

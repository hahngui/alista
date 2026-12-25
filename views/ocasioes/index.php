<?php
/**
 * Datas e lembretes (PRD 9): aniversários de quem a conta pode presentear e ocasiões dos grupos.
 * Variáveis: $items, $settings, $adminGroups, $csrf.
 */
use ALista\UI;
use App\Services\OccasionService;

$csrfField = '<input type="hidden" name="_csrf" value="' . $e($csrf) . '">';
$leadLabels = [30 => '30 dias antes', 14 => '14 dias antes', 7 => '7 dias antes', 3 => '3 dias antes', 1 => 'Na véspera', 0 => 'No dia'];
?>
<header class="al-page-head">
  <?= UI::button(['label' => $backLabel('Meu perfil'), 'variant' => 'ghost', 'icon' => 'arrow-left', 'href' => $back('/meu-perfil'), 'class' => 'al-back']) ?>
</header>
<h1 class="al-page-title">Datas e lembretes</h1>

<section class="al-section" aria-labelledby="proximas">
  <h2 id="proximas">Próximas datas</h2>
  <?php if ($items === []): ?>
    <?= UI::emptyState(['title' => 'Nenhuma data nos próximos meses.', 'text' => 'Aniversários aparecem quando a pessoa preenche o dia e o mês no perfil. Quem administra um grupo pode marcar outras ocasiões.']) ?>
  <?php else: ?>
  <ul class="al-rows">
    <?php foreach ($items as $i): ?>
    <li class="al-row">
      <a class="al-row__main al-row__link" href="<?= $e($i['href'] . '?volta=/ocasioes') ?>">
        <?= UI::icon($i['kind'] === 'birthday' ? 'gift' : 'calendar', ['size' => 20]) ?>
        <span class="al-row__text">
          <strong><?= $e($i['title']) ?></strong>
          <small><?= $e(date('d/m/Y', strtotime($i['date']))) ?> · <?= $e(OccasionService::whenText($i['days'], $i['date'], false)) ?><?= isset($i['group']) ? ' · ' . $e($i['group']) : '' ?></small>
        </span>
      </a>
    </li>
    <?php endforeach ?>
  </ul>
  <?php endif ?>
  <?php if ($adminGroups !== []): ?>
  <div class="al-actions">
    <?php foreach ($adminGroups as $g): ?>
      <?= UI::button(['label' => 'Marcar ocasião em ' . $g['name'], 'variant' => 'secondary', 'icon' => 'plus', 'href' => '/familia/grupos/' . (int) $g['id'] . '/ocasioes/nova']) ?>
    <?php endforeach ?>
  </div>
  <?php endif ?>
  <?php if ($items !== []): ?>
  <div class="al-actions">
    <?= UI::button(['label' => 'Pôr na minha agenda', 'variant' => 'ghost', 'icon' => 'calendar', 'href' => '/ocasioes/calendario.ics']) ?>
  </div>
  <p class="al-help">Só vão as datas para a agenda do celular, nada sobre presentes.</p>
  <?php endif ?>
</section>

<section class="al-section" id="lembretes" aria-labelledby="lembretes-titulo">
  <h2 id="lembretes-titulo">Lembretes para mim</h2>
  <form method="post" action="/ocasioes/lembretes" class="al-form">
    <?= $csrfField ?>
    <?= UI::switch(['label' => 'Aniversários', 'name' => 'aniversarios', 'checked' => $settings['birthdays']]) ?>
    <?= UI::switch(['label' => 'Ocasiões dos grupos', 'name' => 'ocasioes', 'checked' => $settings['occasions']]) ?>
    <fieldset class="al-fieldset">
      <legend class="al-label">Quando avisar</legend>
      <?php foreach ($leadLabels as $d => $label): ?>
        <?= UI::checkbox(['label' => $label, 'name' => 'antecedencia[]', 'value' => (string) $d, 'checked' => in_array($d, $settings['leads'], true)]) ?>
      <?php endforeach ?>
    </fieldset>
    <?php $hours = []; for ($h = 6; $h <= 22; $h++) { $hours[(string) $h] = sprintf('%02d:00', $h); } ?>
    <?= UI::select(['label' => 'Horário', 'name' => 'hora', 'value' => (string) $settings['hour'], 'options' => $hours, 'help' => 'Vários lembretes do mesmo dia chegam juntos.']) ?>
    <?= UI::button(['label' => 'Salvar lembretes', 'type' => 'submit', 'variant' => 'secondary']) ?>
  </form>
</section>

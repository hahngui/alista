<?php
/**
 * Vários links (PRD 5.1 item 3): cada link vira um rascunho, processado um por vez.
 * Variáveis: $jobs, $batchId, $csrf.
 */
use ALista\UI;
use App\Controllers\ImportController;

$labels = [
    'pending' => ['Na fila', 'clock'], 'fetching' => ['Lendo a página', 'clock'], 'enriching' => ['Completando', 'clock'],
    'done' => ['Pronto para revisar', 'circle-check'], 'partial' => ['Faltou parte das informações', 'triangle-alert'],
    'multiple' => ['Escolha o produto', 'info'], 'blocked' => ['A loja não deixou ler', 'triangle-alert'],
    'failed' => ['Não conseguimos ler', 'circle-alert'], 'cancelled' => ['Cancelado', 'x'],
];
// U05: resumo calculado com todos os itens, sem supor sucesso.
$count = ['saved' => 0, 'ready' => 0, 'partial' => 0, 'failed' => 0, 'waiting' => 0];
foreach ($jobs as $j) {
    if ($j['wish_id'] === null) { continue; }
    if ($j['wish_status'] !== 'draft') { $count['saved']++; continue; }
    $count[match ($j['status']) { 'done' => 'ready', 'partial', 'multiple' => 'partial', 'pending', 'fetching', 'enriching' => 'waiting', default => 'failed' }]++;
}
$parts = array_filter([
    $count['saved'] ? $count['saved'] . ($count['saved'] === 1 ? ' salvo' : ' salvos') : null,
    $count['ready'] ? $count['ready'] . ($count['ready'] === 1 ? ' pronto' : ' prontos') : null,
    $count['partial'] ? $count['partial'] . ($count['partial'] === 1 ? ' incompleto' : ' incompletos') : null,
    $count['failed'] ? $count['failed'] . ' com problema' : null,
    $count['waiting'] ? $count['waiting'] . ' aguardando' : null,
]);
?>
<header class="al-page-head">
  <?= UI::button(['label' => 'Minha lista', 'variant' => 'ghost', 'icon' => 'arrow-left', 'href' => $back('/minha-lista?ver=draft'), 'class' => 'al-back']) ?>
  <h1 class="al-page-title">Vários links</h1>
</header>
<p class="al-section__text" role="status" aria-live="polite" data-al-batch-status><?= $parts ? $e(implode(' · ', $parts)) . '. ' : '' ?><?= $count['failed'] || $count['waiting'] ? 'Tente de novo cada um ou preencha à mão.' : ($count['ready'] || $count['partial'] ? 'Revise cada um e salve os que quiser.' : 'Tudo revisado.') ?></p>
<ul class="al-rows" data-al-batch="<?= (int) $batchId ?>" data-al-saved="<?= $count['saved'] ?>">
<?php foreach ($jobs as $j): [$label, $icon] = $labels[$j['status']] ?? $labels['failed'];
    $saved = !in_array($j['wish_status'], ['draft', null], true); $gone = $j['wish_id'] === null;
    if ($saved) { [$label, $icon] = ['Salvo na lista', 'circle-check']; } elseif ($gone) { [$label, $icon] = ['Rascunho apagado', 'x']; } ?>
  <li class="al-row" data-al-job="<?= (int) $j['id'] ?>" data-al-job-status="<?= $e($saved || $gone ? 'closed' : $j['status']) ?>">
    <div class="al-row__main">
      <span class="al-job-icon" data-al-job-icon><?= UI::icon($icon) ?></span>
      <div class="al-row__text">
        <strong data-al-job-title><?= $e($j['title'] && $j['title'] !== 'Novo desejo' ? $j['title'] : parse_url((string) $j['input_url'], PHP_URL_HOST)) ?></strong>
        <small data-al-job-label><?= $e($label) ?><?= !$saved && !$gone && in_array($j['status'], ['failed', 'blocked'], true) ? ' · ' . ImportController::statusMessage($j['error_code']) : '' ?></small>
      </div>
    </div>
    <div class="al-row__actions">
      <form method="post" action="/importar/<?= (int) $j['id'] ?>/tentar" class="al-inline-form" data-al-job-retry<?= !$saved && !$gone && in_array($j['status'], ['pending', 'fetching', 'failed', 'blocked'], true) ? '' : ' hidden' ?>>
        <input type="hidden" name="_csrf" value="<?= $e($csrf) ?>">
        <?= UI::button(['label' => 'Tentar de novo', 'type' => 'submit', 'variant' => 'secondary', 'size' => 'compact', 'icon' => 'refresh-cw']) ?>
      </form>
      <?php if ($saved): ?><?= UI::link(['label' => 'Ver', 'href' => '/desejos/' . (int) $j['wish_id'] . '?volta=/minha-lista/lote/' . (int) $batchId]) ?><?php elseif ($j['wish_id']): ?><?= UI::link(['label' => in_array($j['status'], ['failed', 'blocked'], true) ? 'Preencher à mão' : 'Revisar', 'href' => '/desejos/' . (int) $j['wish_id'] . '/editar?volta=/minha-lista/lote/' . (int) $batchId]) ?><?php endif ?>
    </div>
  </li>
<?php endforeach ?>
</ul>
<template data-al-icons>
  <span data-for="done"><?= UI::icon('circle-check') ?></span>
  <span data-for="partial blocked"><?= UI::icon('triangle-alert') ?></span>
  <span data-for="multiple"><?= UI::icon('info') ?></span>
  <span data-for="failed unknown"><?= UI::icon('circle-alert') ?></span>
  <span data-for="cancelled"><?= UI::icon('x') ?></span>
  <span data-for="pending fetching enriching"><?= UI::icon('clock') ?></span>
</template>

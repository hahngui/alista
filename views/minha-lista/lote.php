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
$count = ['ready' => 0, 'partial' => 0, 'failed' => 0, 'waiting' => 0];
foreach ($jobs as $j) {
    $count[match ($j['status']) { 'done' => 'ready', 'partial', 'multiple' => 'partial', 'pending', 'fetching', 'enriching' => 'waiting', default => 'failed' }]++;
}
$parts = array_filter([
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
<p class="al-section__text" role="status" aria-live="polite" data-al-batch-status><?= $e(implode(' · ', $parts)) ?>. <?= $count['failed'] || $count['waiting'] ? 'Tente de novo cada um ou preencha à mão.' : 'Revise cada rascunho e salve os que quiser.' ?></p>
<ul class="al-rows" data-al-batch="<?= (int) $batchId ?>">
<?php foreach ($jobs as $j): [$label, $icon] = $labels[$j['status']] ?? $labels['failed']; ?>
  <li class="al-row" data-al-job="<?= (int) $j['id'] ?>" data-al-job-status="<?= $e($j['status']) ?>">
    <div class="al-row__main">
      <?= UI::icon($icon) ?>
      <div class="al-row__text">
        <strong><?= $e($j['title'] && $j['title'] !== 'Novo desejo' ? $j['title'] : parse_url((string) $j['input_url'], PHP_URL_HOST)) ?></strong>
        <small data-al-job-label><?= $e($label) ?><?= in_array($j['status'], ['failed', 'blocked'], true) ? ' · ' . ImportController::statusMessage($j['error_code']) : '' ?></small>
      </div>
    </div>
    <div class="al-row__actions">
      <form method="post" action="/importar/<?= (int) $j['id'] ?>/tentar" class="al-inline-form" data-al-job-retry<?= in_array($j['status'], ['pending', 'fetching', 'failed', 'blocked'], true) ? '' : ' hidden' ?>>
        <input type="hidden" name="_csrf" value="<?= $e($csrf) ?>">
        <?= UI::button(['label' => 'Tentar de novo', 'type' => 'submit', 'variant' => 'secondary', 'size' => 'compact', 'icon' => 'refresh-cw']) ?>
      </form>
      <?php if ($j['wish_id']): ?><?= UI::link(['label' => in_array($j['status'], ['failed', 'blocked'], true) ? 'Preencher à mão' : 'Revisar', 'href' => '/desejos/' . (int) $j['wish_id'] . '/editar?volta=/minha-lista/lote/' . (int) $batchId]) ?><?php endif ?>
    </div>
  </li>
<?php endforeach ?>
</ul>

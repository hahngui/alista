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
$pending = count(array_filter($jobs, static fn ($j) => in_array($j['status'], ['pending', 'fetching'], true)));
?>
<header class="al-page-head">
  <?= UI::button(['label' => 'Minha lista', 'variant' => 'ghost', 'icon' => 'arrow-left', 'href' => $back('/minha-lista?ver=draft'), 'class' => 'al-back']) ?>
  <h1 class="al-page-title">Vários links</h1>
</header>
<p class="al-section__text" role="status" data-al-batch-status><?= $pending > 0 ? 'Buscando ' . $pending . ' de ' . count($jobs) . ' links. Pode sair desta tela; os rascunhos ficam salvos.' : 'Busca concluída. Revise cada rascunho e salve os que quiser.' ?></p>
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
      <?php if (in_array($j['status'], ['pending', 'failed'], true)): ?>
      <form method="post" action="/importar/<?= (int) $j['id'] ?>/<?= $j['status'] === 'pending' ? 'processar' : 'tentar' ?>" class="al-inline-form">
        <input type="hidden" name="_csrf" value="<?= $e($csrf) ?>">
        <?= UI::button(['label' => $j['status'] === 'pending' ? 'Buscar agora' : 'Tentar de novo', 'type' => 'submit', 'variant' => 'secondary', 'size' => 'compact']) ?>
      </form>
      <?php endif ?>
      <?php if ($j['wish_id']): ?><?= UI::link(['label' => 'Revisar', 'href' => '/desejos/' . (int) $j['wish_id'] . '/editar']) ?><?php endif ?>
    </div>
  </li>
<?php endforeach ?>
</ul>

<?php
// U28: o que precisa de atenção vem primeiro.
$names = [
    'database' => 'Banco de dados', 'schema' => 'Estrutura do banco', 'assets' => 'Arquivos do visual', 'path_logs' => 'Pasta de registros',
    'path_private' => 'Pasta das fotos', 'path_cache' => 'Pasta temporária', 'config_resend' => 'Envio de e-mails', 'config_ai' => 'Leitura por IA',
    'config_push' => 'Notificações no aparelho', 'php' => 'Versão do PHP',
    'importacoes' => 'Leitura de links', 'emails' => 'E-mails de avisos', 'resumos' => 'Resumos diários', 'push' => 'Notificações no aparelho',
    'lembretes_reserva' => 'Lembretes de reservas', 'lembretes_datas' => 'Lembretes de datas', 'precos' => 'Preços acompanhados', 'limpeza' => 'Limpeza de dados antigos',
    'pending' => 'Na fila', 'accepted' => 'Aceitos para envio', 'failed' => 'Falharam', 'delivered' => 'Entregues', 'bounced' => 'Devolvidos',
    'complained' => 'Marcados como spam', 'suppressed' => 'Bloqueados por devolução anterior',
];
$checks = $report['diagnostics']['checks'];
uasort($checks, fn ($a, $b) => (int) $a['ok'] <=> (int) $b['ok']);
$workers = $report['worker'];
usort($workers, fn ($a, $b) => (int) $a['ok'] <=> (int) $b['ok']);
$pending = count(array_filter($checks, fn ($c) => !$c['ok'])) + count(array_filter($workers, fn ($w) => !$w['ok']));
?>
<h1 class="al-page-title">Operação</h1>
<p class="al-section__text">Só números e estados técnicos. Presentes, reservas, pares e conversas não aparecem aqui.</p>
<p class="al-section__text"><strong><?= $pending === 0 ? 'Nada precisa de atenção agora.' : ($pending === 1 ? '1 item precisa de atenção.' : $pending . ' itens precisam de atenção.') ?></strong></p>

<section class="al-section" aria-labelledby="saude">
  <h2 id="saude">Saúde</h2>
  <dl class="al-ops">
    <?php foreach ($checks as $name => $c): ?>
      <div class="al-ops__row"><dt><?= $e($names[$name] ?? $name) ?></dt><dd><span class="al-ops__state al-ops__state--<?= $c['ok'] ? 'ok' : 'warn' ?>"><?= $c['ok'] ? 'Tudo certo' : 'Precisa de atenção' ?></span> <?= $e($c['detail']) ?></dd></div>
    <?php endforeach ?>
  </dl>
</section>

<section class="al-section" aria-labelledby="worker">
  <h2 id="worker">Tarefas periódicas</h2>
  <p class="al-section__text"><?= $report['worker_age'] === null ? 'As tarefas ainda não rodaram. Agende bin/worker.php a cada 5 minutos.' : 'Última execução há ' . (int) $report['worker_age'] . ' min.' ?></p>
  <dl class="al-ops">
    <?php foreach ($workers as $w): ?>
      <div class="al-ops__row"><dt><?= $e($names[$w['task']] ?? $w['task']) ?></dt><dd><span class="al-ops__state al-ops__state--<?= $w['ok'] ? 'ok' : 'warn' ?>"><?= $w['ok'] ? 'Tudo certo' : 'Precisa de atenção' ?></span> <?= $e((string) $w['result']) ?></dd></div>
    <?php endforeach ?>
  </dl>
</section>

<section class="al-section" aria-labelledby="filas">
  <h2 id="filas">Filas e pendências</h2>
  <dl class="al-ops">
    <?php foreach ($report['queues'] as $q): ?>
      <div class="al-ops__row"><dt><?= $e($q['label']) ?></dt><dd><?= (int) $q['value'] ?></dd></div>
    <?php endforeach ?>
  </dl>
</section>

<?php $botLabels = ['navegador' => 'Sem prova de navegador', 'selo' => 'Formulário forjado ou vencido', 'armadilha' => 'Preencheu o campo escondido', 'rapido' => 'Rápido demais', 'repetido' => 'Mesmo e-mail pedido várias vezes', 'onda' => 'Durante uma onda de códigos não usados', 'soma' => 'Errou a conta']; ?>
<section class="al-section" aria-labelledby="robos">
  <h2 id="robos">Proteção contra robôs</h2>
  <p class="al-section__text">Códigos de entrada nas últimas 24 h: <?= (int) $report['codes']['sent'] ?> enviados, <?= (int) $report['codes']['used'] ?> usados. Abaixo, pedidos que receberam uma conta de somar em vez do código, nos últimos 7 dias.</p>
  <?php if ($report['bots'] === []): ?><p class="al-section__text">Nenhum pedido suspeito.</p><?php else: ?>
  <dl class="al-ops">
    <?php foreach ($report['bots'] as $b): ?>
      <div class="al-ops__row"><dt><?= $e($botLabels[$b['reason']] ?? $b['reason']) ?></dt><dd><?= (int) $b['n'] ?></dd></div>
    <?php endforeach ?>
  </dl>
  <?php endif ?>
</section>

<section class="al-section" aria-labelledby="emails">
  <h2 id="emails">E-mails nas últimas 24 h</h2>
  <?php if ($report['emails'] === []): ?><p class="al-section__text">Nenhum e-mail.</p><?php else: ?>
  <dl class="al-ops">
    <?php foreach ($report['emails'] as $m): ?>
      <div class="al-ops__row"><dt><?= $e($names[$m['status']] ?? $m['status']) ?></dt><dd><?= (int) $m['n'] ?></dd></div>
    <?php endforeach ?>
  </dl>
  <?php endif ?>
</section>

<section class="al-section" aria-labelledby="provedores">
  <h2 id="provedores">Provedores externos nas últimas 24 h</h2>
  <?php if ($report['providers'] === []): ?><p class="al-section__text">Nenhuma chamada.</p><?php else: ?>
  <div class="al-table-wrap">
  <table class="al-table">
    <thead><tr><th scope="col">Provedor</th><th scope="col">Operação</th><th scope="col">Chamadas</th><th scope="col">Falhas</th><th scope="col">Tempo médio</th><th scope="col">Tokens</th><th scope="col">Custo (US$)</th></tr></thead>
    <tbody>
    <?php foreach ($report['providers'] as $p): ?>
      <tr><td><?= $e($p['provider']) ?></td><td><?= $e($p['operation']) ?></td><td><?= (int) $p['calls'] ?></td><td><?= (int) $p['errors'] ?></td><td><?= (int) $p['avg_ms'] ?> ms</td><td><?= (int) $p['tin'] + (int) $p['tout'] ?></td><td><?= number_format((int) $p['cost'] / 1_000_000, 4, ',', '.') ?></td></tr>
    <?php endforeach ?>
    </tbody>
  </table>
  </div>
  <?php endif ?>
</section>

<?php
/**
 * Vou presentear (PRD 4.1, 8): os compromissos de quem presenteia, só dele.
 * Quem perdeu acesso ao grupo vê só o registro mínimo e pode liberar ou atualizar (PRD 8.5).
 * Variáveis: $byPerson [nome => linhas], $done, $people, $pools, $occasionChoices, $csrf.
 */
use ALista\UI;

$csrfField = '<input type="hidden" name="_csrf" value="' . $e($csrf) . '">';
$stage = ['reserved' => 'reserved', 'purchased' => 'bought', 'delivered' => 'delivered'];
?>
<h1 class="al-page-title">Vou presentear</h1>

<nav class="al-segments" aria-label="Situação dos presentes">
  <a class="al-segment" href="/vou-presentear"<?= !$done ? ' aria-current="page"' : '' ?>>Em andamento</a>
  <a class="al-segment" href="/vou-presentear?ver=entregues"<?= $done ? ' aria-current="page"' : '' ?>>Entregues</a>
</nav>

<?php if ($byPerson === []): ?>
  <?php if ($done): ?>
    <?= UI::emptyState(['title' => 'Nenhum presente entregue ainda.', 'text' => 'Quando você marcar um presente como entregue, ele aparece aqui.']) ?>
  <?php else: ?>
    <?= UI::emptyState(['title' => 'Você ainda não escolheu nenhum presente.', 'text' => 'Abra a lista de alguém da família e toque em "Vou dar esse!".', 'action' => $people ? ['label' => 'Ver a família', 'href' => '/familia'] : null]) ?>
  <?php endif ?>
<?php else: ?>
  <?php foreach ($byPerson as $name => $rows): ?>
  <section class="al-section">
    <div class="al-section-head">
      <h2>Para <?= $e($name) ?></h2>
      <?php if (!empty($teases[$name])) { $tease = ['id' => 'p' . substr(md5((string) $name), 0, 8), 'title' => 'Provocar ' . $name, 'text' => 'Escolha a frase. O WhatsApp abre com a mensagem pronta; é só escolher para quem mandar.', 'note' => 'A mensagem não diz qual é o presente. O link leva a uma página de surpresa, sem nada da lista.', 'options' => $teases[$name]]; require __DIR__ . '/../provocar/_botao.php'; } ?>
    </div>
    <ul class="al-rows">
      <?php foreach ($rows as $r): $rid = (int) $r['id']; ?>
      <li class="al-row" id="reserva-<?= $rid ?>">
        <div class="al-row__main">
          <div class="al-row__text">
            <?php if ($r['has_access']): ?>
              <a href="/desejos/<?= (int) $r['wish_id'] ?>?volta=/vou-presentear"><strong><?= $e($r['title']) ?></strong></a>
            <?php else: ?>
              <strong><?= $e($r['title']) ?></strong>
            <?php endif ?>
            <?php if ($r['variant']): ?><small><?= $e($r['variant']) ?></small><?php endif ?>
            <?= UI::reservationState(['state' => 'mine', 'stage' => $stage[$r['status']] ?? 'reserved', 'icon' => true]) ?>
            <?php if (!$r['has_access']): ?><small>Você não participa mais do grupo desta lista. Guardamos só o essencial do que você escolheu.</small>
            <?php elseif ($r['wish_status'] !== 'active'): ?><small>Este desejo saiu da lista. Se já comprou, o presente continua sendo seu.</small><?php endif ?>
            <?php if (!empty($occasionChoices) && $r['status'] !== 'delivered'): $cur = null; foreach ($occasionChoices as $oc) { if ((int) $oc['id'] === (int) $r['occasion_id']) { $cur = $oc['label']; } } ?>
            <details class="al-disclosure al-disclosure--small">
              <summary><?= UI::icon('calendar', ['size' => 16]) ?> <?= $cur ? 'Para ' . $e($cur) : 'Para qual data?' ?></summary>
              <form method="post" action="/reservas/<?= $rid ?>/ocasiao" class="al-form al-form--inline">
                <?= $csrfField ?><input type="hidden" name="volta" value="/vou-presentear#reserva-<?= $rid ?>">
                <?php $opts = ['' => 'Sem data']; foreach ($occasionChoices as $oc) { $opts[(string) $oc['id']] = $oc['label']; } ?>
                <?= UI::select(['label' => 'Ocasião', 'name' => 'ocasiao', 'value' => (string) ($r['occasion_id'] ?? ''), 'options' => $opts, 'help' => 'Só você vê.']) ?>
                <?= UI::button(['label' => 'Salvar', 'type' => 'submit', 'variant' => 'secondary', 'size' => 'compact']) ?>
              </form>
            </details>
            <?php endif ?>
          </div>
        </div>
        <div class="al-row__actions">
          <?php if ($r['status'] === 'reserved'): ?>
            <form method="post" action="/reservas/<?= $rid ?>/comprei" class="al-inline-form"><?= $csrfField ?><input type="hidden" name="volta" value="/vou-presentear#reserva-<?= $rid ?>"><?= UI::button(['label' => 'Já comprei', 'type' => 'submit', 'variant' => 'secondary', 'size' => 'compact']) ?></form>
          <?php elseif ($r['status'] === 'purchased'): ?>
            <form method="post" action="/reservas/<?= $rid ?>/entreguei" class="al-inline-form"><?= $csrfField ?><input type="hidden" name="volta" value="/vou-presentear#reserva-<?= $rid ?>"><?= UI::button(['label' => 'Já entreguei', 'type' => 'submit', 'variant' => 'secondary', 'size' => 'compact']) ?></form>
          <?php else: ?>
            <form method="post" action="/reservas/<?= $rid ?>/comprei" class="al-inline-form"><?= $csrfField ?><input type="hidden" name="volta" value="/vou-presentear?ver=entregues"><?= UI::button(['label' => 'Ainda não entreguei', 'type' => 'submit', 'variant' => 'ghost', 'size' => 'compact']) ?></form>
          <?php endif ?>
          <?php if ($r['status'] !== 'delivered'): ?>
            <?= UI::button(['label' => 'Desistir', 'variant' => 'ghost', 'size' => 'compact', 'attrs' => ['data-al-dialog-open' => 'liberar-' . $rid]]) ?>
          <?php endif ?>
        </div>
      </li>
      <?php endforeach ?>
    </ul>
  </section>
  <?php foreach ($rows as $r): if ($r['status'] === 'delivered') { continue; } $rid = (int) $r['id']; $bought = $r['status'] === 'purchased'; ?>
    <?= UI::dialog([
        'id' => 'liberar-' . $rid,
        'title' => $bought ? 'Liberar um presente já comprado?' : 'Desistir deste presente?',
        'text' => $bought ? 'Você marcou que já comprou. Ao liberar, outra pessoa pode escolher e você fica com a compra. Nada é cancelado na loja.' : 'A unidade volta a ficar disponível para a família. Ninguém fica sabendo.',
        'content' => ($bought ? '<input type="hidden" name="confirmar_comprado" value="1">' : '') . '<input type="hidden" name="volta" value="/vou-presentear">',
        'action' => '/reservas/' . $rid . '/liberar', 'hidden' => $csrfField,
        'confirm' => ['label' => $bought ? 'Liberar mesmo assim' : 'Desistir', 'variant' => $bought ? 'danger' : 'primary'],
    ]) ?>
  <?php endforeach ?>
  <?php endforeach ?>
<?php endif ?>

<?php if (!empty($pools)): ?>
<section class="al-section">
  <h2>Presentes coletivos</h2>
  <?php foreach ($pools as $pl):
      $role = match ($pl['my_status']) { 'coordinator' => 'coordinator', 'invited' => 'member', default => 'participant' };
      echo UI::collectiveCard([
          'role' => $role,
          'status' => ['purchasing' => 'buying', 'purchased' => 'bought', 'closed_changed' => 'closed'][$pl['status']] ?? $pl['status'], 'title' => $pl['title'], 'recipient' => $pl['recipient_name'],
          'deadline' => $pl['deadline'] ? date('d/m', strtotime($pl['deadline'])) : null,
          'coordinator' => $pl['coordinator_name'], 'goal' => (int) $pl['goal_cents'] / 100, 'committed' => (int) $pl['pledged_total'] / 100,
          'participants' => (int) $pl['participants'], 'mine' => $role === 'participant' ? (int) $pl['my_pledged'] / 100 : null,
          'pending' => $pl['needs_resolution'] ? 'Há valores a resolver.' : null,
          'href' => '/vou-presentear/coletivos/' . (int) $pl['id'], 'joinHref' => '/vou-presentear/coletivos/' . (int) $pl['id'],
      ]);
  endforeach ?>
</section>
<?php endif ?>

<section class="al-section">
  <h2>Ideias para surpreender</h2>
  <p class="al-section__text">Presentes que não estão na lista de ninguém, guardados só para você e quem você chamar.</p>
  <?= UI::button(['label' => 'Ver ideias', 'variant' => 'secondary', 'icon' => 'heart', 'href' => '/vou-presentear/ideias']) ?>
</section>

<?php if ($people !== []): ?>
<section class="al-section">
  <h2>Para quem mais?</h2>
  <ul class="al-rows">
    <?php foreach ($people as $p): ?>
    <li class="al-row">
      <div class="al-row__main"><?= UI::avatar(['name' => $p['display_name'], 'size' => 'sm', 'decorative' => true]) ?><strong><?= $e($p['display_name']) ?></strong></div>
      <?= UI::link(['label' => 'Ver lista', 'href' => '/familia/perfis/' . $p['id'] . '?volta=/vou-presentear']) ?>
    </li>
    <?php endforeach ?>
  </ul>
</section>
<?php endif ?>
<?= UI::privacyNote(['text' => 'Compra e entrega são registros só seus. Quem recebe nunca vê o que está aqui.']) ?>

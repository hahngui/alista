<?php
/**
 * Coletivo conforme o papel (PRD 11.1): coordenador vê participantes e valores; participante vê só a própria parte,
 * o coordenador e as instruções; convidado ou familiar com entrada aberta vê o convite.
 * Variáveis: $pool, $role, $me, $members, $totals, $eligible, $events, $csrf.
 */
use ALista\UI;
use App\Services\CollectiveService;

$id = (int) $pool['id'];
$csrfField = '<input type="hidden" name="_csrf" value="' . $e($csrf) . '">';
$brl = static fn (int $c): string => UI::money($c / 100);
$active = in_array($pool['status'], ['open', 'committed', 'purchasing', 'purchased'], true);
$act = static fn (string $acao): string => '/vou-presentear/coletivos/' . $id . '/' . $acao;
$deadline = $pool['deadline'] ? date('d/m/Y', strtotime($pool['deadline'])) : null;
?>
<header class="al-page-head">
  <?= UI::button(['label' => 'Vou presentear', 'variant' => 'ghost', 'icon' => 'arrow-left', 'href' => $back('/vou-presentear'), 'class' => 'al-back']) ?>
</header>
<h1 class="al-page-title"><?= $e($pool['title']) ?></h1>
<p class="al-section__text">Para <?= $e($pool['recipient_name']) ?><?= $deadline ? ' · até ' . $e($deadline) : '' ?> · <?= $e(CollectiveService::STATUS_LABEL[$pool['status']] ?? '') ?></p>
<?php if ($pool['description']): ?><p class="al-detail__desc"><?= $e($pool['description']) ?></p><?php endif ?>

<?php if ($pool['needs_resolution'] && in_array($role, ['coordinator', 'member'], true)): ?>
  <?= UI::alert(['tone' => 'warning', 'title' => 'Há valores a resolver', 'message' => 'Algumas contribuições confirmadas precisam de devolução ou acordo. Nada é devolvido automaticamente.']) ?>
<?php endif ?>

<?php if (in_array($role, ['coordinator', 'member'], true)): ?>
  <?= UI::progress(['label' => 'Combinado até agora', 'value' => $totals['pledged'], 'max' => max(1, (int) $pool['goal_cents']), 'text' => $brl($totals['pledged']) . ' de ' . $brl((int) $pool['goal_cents'])]) ?>
  <?php if ($role === 'coordinator'): $missing = max(0, (int) $pool['goal_cents'] - $totals['pledged']); ?>
    <?php // U23: combinado (promessa) e recebido (dinheiro na mão) separados. ?>
    <p class="al-section__text">Meta <?= $e($brl((int) $pool['goal_cents'])) ?> · Combinado <?= $e($brl($totals['pledged'])) ?> · Recebido <?= $e($brl($totals['confirmed'])) ?><?= $missing > 0 ? ' · Faltam ' . $e($brl($missing)) . ' em compromissos para cobrir a meta.' : ' · A meta já está coberta em compromissos.' ?></p>
  <?php endif ?>
<?php endif ?>

<?php if ($role === 'invited' || $role === 'viewer' || ($role === 'member' && $me['status'] === 'withdrawn')): ?>
<section class="al-section">
  <h2><?= $role === 'invited' ? 'Você foi convidado' : 'Participar' ?></h2>
  <p class="al-section__text">Organizado por <?= $e($pool['coordinator_name']) ?>. Meta de <?= $e($brl((int) $pool['goal_cents'])) ?>.</p>
  <p class="al-help">A Lista registra o combinado. O pagamento é feito diretamente com quem organiza.</p>
  <?php if ($active): ?>
  <form method="post" action="<?= $e($act('participar')) ?>" class="al-form">
    <?= $csrfField ?>
    <?php if ($pool['mode'] === 'shares'): ?>
      <?= UI::quantityStepper(['label' => 'Quantas cotas de ' . $brl((int) $pool['share_cents']) . '?', 'name' => 'cotas', 'value' => 1, 'max' => max(1, intdiv(max(0, (int) $pool['goal_cents'] - $totals['pledged']), max(1, (int) $pool['share_cents'])))]) ?>
    <?php else: ?>
      <?= UI::textField(['label' => 'Quanto você quer colocar?', 'name' => 'valor', 'mask' => 'moeda', 'required' => true]) ?>
    <?php endif ?>
    <div class="al-actions">
      <?= UI::button(['label' => 'Quero participar', 'type' => 'submit']) ?>
    </div>
  </form>
  <?php if ($role === 'invited'): ?>
    <form method="post" action="<?= $e($act('recusar')) ?>" class="al-inline-form"><?= $csrfField ?><?= UI::button(['label' => 'Agora não', 'type' => 'submit', 'variant' => 'ghost']) ?></form>
  <?php endif ?>
  <?php endif ?>
</section>
<?php endif ?>

<?php if ($role === 'member' && $me['status'] === 'joined'): ?>
<section class="al-section">
  <h2>Sua parte</h2>
  <dl class="al-facts">
    <dt>Você vai colocar</dt><dd><?= $e($brl((int) $me['pledged_cents'])) ?><?= $me['shares'] ? ' (' . ((int) $me['shares'] === 1 ? '1 cota' : (int) $me['shares'] . ' cotas') . ')' : '' ?></dd>
    <dt>Pagamento</dt><dd><?= $me['confirmed_at'] ? 'Recebido por quem organiza: ' . $e($brl((int) $me['confirmed_cents'])) : 'Aguardando confirmação de quem organiza' ?></dd>
    <dt>Organização</dt><dd><?= $e($pool['coordinator_name']) ?></dd>
  </dl>
  <?php if ($pool['instructions']): ?><p class="al-detail__desc"><strong>Como pagar:</strong> <?= $e($pool['instructions']) ?></p><?php endif ?>
  <?php if ($active): ?>
  <details>
    <summary>Mudar valor</summary>
    <form method="post" action="<?= $e($act('participar')) ?>" class="al-form">
      <?= $csrfField ?>
      <?php if ($pool['mode'] === 'shares'): ?>
        <?= UI::quantityStepper(['label' => 'Cotas', 'name' => 'cotas', 'value' => max(1, (int) $me['shares'])]) ?>
      <?php else: ?>
        <?= UI::textField(['label' => 'Novo valor', 'name' => 'valor', 'mask' => 'moeda', 'value' => number_format((int) $me['pledged_cents'] / 100, 2, ',', '.')]) ?>
      <?php endif ?>
      <?= UI::button(['label' => 'Salvar', 'type' => 'submit', 'variant' => 'secondary']) ?>
    </form>
  </details>
  <?php endif ?>
  <?php if ($me['confirmed_at']): ?>
  <details>
    <summary>O valor confirmado está errado</summary>
    <form method="post" action="<?= $e($act('contestar')) ?>" class="al-form">
      <?= $csrfField ?>
      <?= UI::textArea(['label' => 'O que aconteceu?', 'name' => 'nota', 'maxlength' => 500, 'rows' => 2]) ?>
      <?= UI::button(['label' => 'Contestar', 'type' => 'submit', 'variant' => 'secondary']) ?>
    </form>
  </details>
  <?php endif ?>
  <?php if ($active): ?>
    <?= UI::button(['label' => 'Sair do coletivo', 'variant' => 'ghost', 'attrs' => ['data-al-dialog-open' => 'sair']]) ?>
    <?= UI::dialog(['id' => 'sair', 'title' => 'Sair do coletivo?', 'text' => 'Se você já pagou, combine a devolução com quem organiza. Nada é devolvido automaticamente.', 'action' => $act('desistir'), 'hidden' => $csrfField, 'confirm' => ['label' => 'Sair']]) ?>
  <?php endif ?>
</section>
<?php elseif ($role === 'member' && $me['refund_status'] === 'pending'): ?>
  <?= UI::alert(['tone' => 'info', 'message' => 'Sua devolução está pendente com quem organiza.']) ?>
<?php endif ?>

<?php if ($role === 'coordinator'): ?>
<section class="al-section" id="participantes">
  <h2>Participantes</h2>
  <ul class="al-rows">
    <?php foreach ($members as $m): if ($m['status'] === 'declined') { continue; } ?>
    <li class="al-row">
      <div class="al-row__text">
        <strong><?= $e($m['display_name']) ?><?= $m['status'] === 'coordinator' ? ' (você)' : '' ?></strong>
        <small><?= $e(['coordinator' => 'Organiza', 'invited' => 'Convidado', 'joined' => 'Participa', 'withdrawn' => 'Saiu'][$m['status']] ?? '') ?>
          · combinado <?= $e($brl((int) $m['pledged_cents'])) ?>
          · recebido <?= $m['confirmed_at'] ? $e($brl((int) $m['confirmed_cents'])) : 'ainda não' ?></small>
        <?php if ($m['disputed_at']): ?><small>Contestou: <?= $e($m['dispute_note'] ?: 'sem detalhes') ?></small><?php endif ?>
        <?php if ($m['refund_status'] === 'pending'): ?><small>Devolução pendente</small><?php elseif (in_array($m['refund_status'], ['refunded', 'agreed'], true)): ?><small><?= $m['refund_status'] === 'refunded' ? 'Devolvido' : 'Resolvido por acordo' ?></small><?php endif ?>
      </div>
      <div class="al-row__actions">
        <?php // U23: registrar recebimento só quando há algo combinado ou já recebido. ?>
        <?php if (in_array($m['status'], ['joined', 'coordinator', 'withdrawn'], true) && ((int) $m['pledged_cents'] > 0 || $m['confirmed_at'])): $own = $m['status'] === 'coordinator'; ?>
        <form method="post" action="/vou-presentear/coletivos/<?= $id ?>/membros/<?= (int) $m['id'] ?>/confirmar" class="al-inline-form al-confirm-form">
          <?= $csrfField ?>
          <label class="al-sr" for="conf-<?= (int) $m['id'] ?>"><?= $own ? 'Valor do seu próprio aporte' : 'Valor recebido de ' . $e($m['display_name']) ?></label>
          <input class="al-input al-input--compact" id="conf-<?= (int) $m['id'] ?>" name="valor" data-mask="moeda" inputmode="numeric" value="<?= $e(number_format((int) ($m['confirmed_at'] ? $m['confirmed_cents'] : $m['pledged_cents']) / 100, 2, ',', '.')) ?>">
          <?= UI::button(['label' => $own ? 'Registrar meu aporte' : 'Registrar recebimento', 'type' => 'submit', 'variant' => 'secondary', 'size' => 'compact']) ?>
        </form>
        <?php endif ?>
        <?php if ($m['refund_status'] === 'pending'): ?>
          <form method="post" action="/vou-presentear/coletivos/<?= $id ?>/membros/<?= (int) $m['id'] ?>/devolvido" class="al-inline-form"><?= $csrfField ?><?= UI::button(['label' => 'Devolvi', 'type' => 'submit', 'variant' => 'ghost', 'size' => 'compact']) ?></form>
          <form method="post" action="/vou-presentear/coletivos/<?= $id ?>/membros/<?= (int) $m['id'] ?>/acordo" class="al-inline-form"><?= $csrfField ?><?= UI::button(['label' => 'Fizemos acordo', 'type' => 'submit', 'variant' => 'ghost', 'size' => 'compact']) ?></form>
        <?php endif ?>
      </div>
    </li>
    <?php endforeach ?>
  </ul>
  <p class="al-help">Recebido até agora: <?= $e($brl($totals['confirmed'])) ?>. Só você vê os valores de cada pessoa.</p>
</section>

<?php if ($active): ?>
<section class="al-section">
  <h2>Convidar</h2>
  <?php if ($eligible === []): ?>
    <p class="al-section__text">Todos os familiares que podem presentear <?= $e($pool['recipient_name']) ?> já foram convidados.</p>
  <?php else: ?>
  <form method="post" action="<?= $e($act('convidar')) ?>" class="al-form">
    <?= $csrfField ?>
    <?php foreach ($eligible as $p): ?><?= UI::checkbox(['label' => $p['display_name'], 'name' => 'contas[]', 'value' => (string) $p['id']]) ?><?php endforeach ?>
    <?= UI::button(['label' => 'Enviar convites', 'type' => 'submit', 'variant' => 'secondary']) ?>
  </form>
  <?php endif ?>
</section>

<section class="al-section">
  <h2>Organizar</h2>
  <form method="post" action="<?= $e($act('meta')) ?>" class="al-form">
    <?= $csrfField ?>
    <?= UI::textField(['label' => 'Meta em reais', 'name' => 'meta', 'mask' => 'moeda', 'value' => number_format((int) $pool['goal_cents'] / 100, 2, ',', '.'), 'help' => 'Mudar a meta permite que as contribuições passem do valor anterior.']) ?>
    <?= UI::button(['label' => 'Mudar meta', 'type' => 'submit', 'variant' => 'secondary']) ?>
  </form>
  <form method="post" action="<?= $e($act('avancar')) ?>" class="al-form">
    <?= $csrfField ?>
    <?= UI::select(['label' => 'Situação', 'name' => 'para', 'value' => $pool['status'], 'options' => ['committed' => 'Meta comprometida', 'purchasing' => 'Em compra', 'purchased' => 'Comprado', 'delivered' => 'Entregue']]) ?>
    <?= UI::button(['label' => 'Atualizar situação', 'type' => 'submit', 'variant' => 'secondary']) ?>
  </form>
  <?= UI::button(['label' => 'Cancelar coletivo', 'variant' => 'ghost', 'icon' => 'x', 'attrs' => ['data-al-dialog-open' => 'cancelar']]) ?>
  <?= UI::dialog(['id' => 'cancelar', 'title' => 'Cancelar este coletivo?', 'text' => 'As unidades voltam a ficar disponíveis. Valores já confirmados ficam pendentes até você registrar a devolução ou um acordo.', 'action' => $act('cancelar'), 'hidden' => $csrfField, 'confirm' => ['label' => 'Cancelar coletivo', 'variant' => 'danger'], 'cancelLabel' => 'Voltar']) ?>
</section>
<?php endif ?>

<?php if ($events): ?>
<details class="al-section">
  <summary>Histórico</summary>
  <ul class="al-rows">
    <?php foreach ($events as $ev): ?>
      <li class="al-row"><small><?= $e(date('d/m H:i', strtotime($ev['created_at'] . ' UTC'))) ?> · <?= $e($ev['actor']) ?> · <?= $e(str_replace('_', ' ', $ev['kind'])) ?><?= $ev['amount_cents'] !== null ? ' · ' . $e($brl((int) $ev['amount_cents'])) : '' ?></small></li>
    <?php endforeach ?>
  </ul>
</details>
<?php endif ?>
<?php endif ?>

<?= UI::privacyNote(['text' => $pool['recipient_name'] . ' não vê este coletivo, quem participa nem os valores.']) ?>

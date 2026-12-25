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
// Formulário da própria contribuição, igual para quem participa e para quem organiza.
$pledgeForm = static function (string $summary) use ($pool, $me, $totals, $csrfField, $act, $brl, $e): void {
    $mine = (int) $me['pledged_cents'];
    $share = max(1, (int) $pool['share_cents']); ?>
  <details class="al-more-details">
    <summary><?= $e($summary) ?></summary>
    <form method="post" action="<?= $e($act('participar')) ?>" class="al-form">
      <?= $csrfField ?>
      <?php if ($pool['mode'] === 'shares'): $min = $me['status'] === 'coordinator' ? 0 : 1; ?>
        <?= UI::quantityStepper(['label' => 'Quantas cotas de ' . $brl($share) . '?', 'name' => 'cotas', 'value' => max($min, (int) $me['shares']), 'min' => $min, 'max' => max(1, intdiv($totals['remaining'] + $mine, $share))]) ?>
      <?php else: ?>
        <?= UI::textField(['label' => 'Valor', 'name' => 'valor', 'mask' => 'moeda', 'value' => $mine > 0 ? number_format($mine / 100, 2, ',', '.') : '', 'required' => true]) ?>
      <?php endif ?>
      <?= UI::button(['label' => 'Salvar', 'type' => 'submit', 'variant' => 'secondary']) ?>
    </form>
  </details>
<?php };
?>
<header class="al-page-head">
  <?= UI::button(['label' => $backLabel('Vou presentear'), 'variant' => 'ghost', 'icon' => 'arrow-left', 'href' => $back('/vou-presentear'), 'class' => 'al-back']) ?>
</header>
<div class="al-flow">
<h1 class="al-page-title"><?= $e($pool['title']) ?></h1>
<p class="al-section__text">Para <?= $e($pool['recipient_name']) ?><?= $deadline ? ' · até ' . $e($deadline) : '' ?> · <?= $e(CollectiveService::STATUS_LABEL[$pool['status']] ?? '') ?></p>
<?php if ($pool['description']): ?><p class="al-detail__desc"><?= $e($pool['description']) ?></p><?php endif ?>

<?php if ($pool['needs_resolution'] && $role === 'coordinator'): ?>
  <?= UI::alert(['tone' => 'warning', 'title' => 'Há valores a devolver', 'message' => 'Veja em Participantes quem já pagou. Devolva por fora e registre aqui.']) ?>
<?php endif ?>

<?php if (in_array($role, ['coordinator', 'member'], true)): ?>
  <?= UI::progress(['label' => 'Combinado até agora', 'value' => $totals['pledged'], 'max' => max(1, (int) $pool['goal_cents']), 'text' => $brl($totals['pledged']) . ' de ' . $brl((int) $pool['goal_cents'])]) ?>
  <?php if ($role === 'coordinator'): $missing = max(0, (int) $pool['goal_cents'] - $totals['pledged']); ?>
    <?php // U23: combinado (promessa) e recebido (dinheiro na mão) separados. ?>
    <p class="al-section__text">Já recebido: <?= $e($brl($totals['confirmed'])) ?>. <?= $missing > 0 ? 'Falta combinar ' . $e($brl($missing)) . '.' : 'A meta está coberta.' ?></p>
  <?php endif ?>
<?php endif ?>

<?php if ($role === 'invited' || $role === 'viewer' || ($role === 'member' && $me['status'] === 'withdrawn')): ?>
<section class="al-section">
  <h2><?= $role === 'invited' ? 'Vamos dar juntos?' : 'Participar' ?></h2>
  <p class="al-section__text"><?= $role === 'invited' ? $e($pool['coordinator_name']) . ' convidou você.' : 'Organizado por ' . $e($pool['coordinator_name']) . '.' ?> Meta de <?= $e($brl((int) $pool['goal_cents'])) ?><?= $active && $totals['remaining'] > 0 && $totals['pledged'] > 0 ? ', faltam ' . $e($brl($totals['remaining'])) : '' ?>.</p>
  <?php if (!$active): ?>
    <p class="al-section__text">Este coletivo já foi encerrado.</p>
  <?php elseif ($totals['remaining'] <= 0): ?>
    <p class="al-section__text">A meta já foi alcançada, então não falta nada. Se quiser entrar mesmo assim, fale com <?= $e($pool['coordinator_name']) ?>.</p>
  <?php else: ?>
  <p class="al-help">Aqui fica só o combinado. O pagamento é direto com <?= $e($pool['coordinator_name']) ?>, e as instruções aparecem depois que você entrar.</p>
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
  <?php endif ?>
  <?php if ($role === 'invited' && $active): ?>
    <form method="post" action="<?= $e($act('recusar')) ?>" class="al-inline-form"><?= $csrfField ?><?= UI::button(['label' => 'Agora não', 'type' => 'submit', 'variant' => 'ghost']) ?></form>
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
  <?php if ($active): ?><?php $pledgeForm('Mudar valor'); ?><?php endif ?>
  <?php if ($me['confirmed_at']): ?>
  <details class="al-more-details">
    <summary>O valor recebido está errado</summary>
    <form method="post" action="<?= $e($act('contestar')) ?>" class="al-form">
      <?= $csrfField ?>
      <?= UI::textArea(['label' => 'O que aconteceu?', 'name' => 'nota', 'maxlength' => 500, 'rows' => 2]) ?>
      <?= UI::button(['label' => 'Avisar quem organiza', 'type' => 'submit', 'variant' => 'secondary']) ?>
    </form>
  </details>
  <?php endif ?>
  <?php if ($active): ?>
    <?= UI::button(['label' => 'Sair do coletivo', 'variant' => 'ghost', 'attrs' => ['data-al-dialog-open' => 'sair']]) ?>
    <?= UI::dialog(['id' => 'sair', 'title' => 'Sair do coletivo?', 'text' => 'Se você já pagou, combine a devolução com quem organiza. Nada é devolvido automaticamente.', 'action' => $act('desistir'), 'hidden' => $csrfField, 'confirm' => ['label' => 'Sair']]) ?>
  <?php endif ?>
</section>
<?php elseif ($role === 'member' && $me['refund_status'] === 'pending'): ?>
  <?= UI::alert(['tone' => 'info', 'message' => 'Você já tinha pago. Combine a devolução com ' . $pool['coordinator_name'] . '.']) ?>
<?php endif ?>

<?php if ($role === 'coordinator'):
$memberName = array_column($members, 'display_name', 'account_id');
$correct = static function (string $summary) use ($pool, $csrfField, $act, $e): void { ?>
  <details class="al-more-details">
    <summary><?= $e($summary) ?></summary>
    <form method="post" action="<?= $e($act('avancar')) ?>" class="al-form">
      <?= $csrfField ?>
      <?= UI::select(['label' => 'Situação', 'name' => 'para', 'value' => $pool['status'] === 'committed' ? 'open' : $pool['status'], 'options' => ['open' => 'Ainda juntando', 'purchasing' => 'Comprando', 'purchased' => 'Comprado', 'delivered' => 'Entregue']]) ?>
      <?= UI::button(['label' => 'Salvar', 'type' => 'submit', 'variant' => 'secondary']) ?>
    </form>
  </details>
<?php }; ?>
<section class="al-section" id="participantes">
  <h2>Participantes</h2>
  <ul class="al-rows">
    <?php foreach ($members as $m): if ($m['status'] === 'declined') { continue; } ?>
    <li class="al-row">
      <div class="al-row__text">
        <strong><?= $e($m['display_name']) ?><?= $m['status'] === 'coordinator' ? ' (você)' : '' ?></strong>
        <small><?= $e(implode(' · ', array_filter([
            ['coordinator' => 'Organiza', 'invited' => 'Ainda não respondeu', 'joined' => 'Participa', 'withdrawn' => 'Saiu'][$m['status']] ?? '',
            (int) $m['pledged_cents'] > 0 ? 'combinou ' . $brl((int) $m['pledged_cents']) : null,
            $m['confirmed_at'] ? 'recebido ' . $brl((int) $m['confirmed_cents']) : ((int) $m['pledged_cents'] > 0 ? 'falta receber' : null),
        ]))) ?></small>
        <?php if ($m['disputed_at']): ?><small>Avisou que o valor está errado<?= $m['dispute_note'] ? ': ' . $e($m['dispute_note']) : '' ?></small><?php endif ?>
        <?php if ($m['refund_status'] === 'pending'): ?><small>Devolução pendente</small><?php elseif (in_array($m['refund_status'], ['refunded', 'agreed'], true)): ?><small><?= $m['refund_status'] === 'refunded' ? 'Devolvido' : 'Resolvido por acordo' ?></small><?php endif ?>
      </div>
      <div class="al-row__actions">
        <?php // U23: registrar recebimento só quando há algo combinado ou já recebido. ?>
        <?php if (in_array($m['status'], ['joined', 'coordinator', 'withdrawn'], true) && ((int) $m['pledged_cents'] > 0 || $m['confirmed_at'])): $own = $m['status'] === 'coordinator'; ?>
        <form method="post" action="/vou-presentear/coletivos/<?= $id ?>/membros/<?= (int) $m['id'] ?>/confirmar" class="al-inline-form al-confirm-form">
          <?= $csrfField ?>
          <label class="al-sr" for="conf-<?= (int) $m['id'] ?>"><?= $own ? 'Valor da sua parte' : 'Valor recebido de ' . $e($m['display_name']) ?></label>
          <input class="al-input al-input--compact" id="conf-<?= (int) $m['id'] ?>" name="valor" data-mask="moeda" inputmode="numeric" value="<?= $e(number_format((int) ($m['confirmed_at'] ? $m['confirmed_cents'] : $m['pledged_cents']) / 100, 2, ',', '.')) ?>">
          <?= UI::button(['label' => $own ? 'Já separei' : ($m['confirmed_at'] ? 'Corrigir' : 'Recebi'), 'type' => 'submit', 'variant' => 'secondary', 'size' => 'compact']) ?>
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
  <p class="al-help">Só você vê os valores de cada pessoa. Para desfazer um "Recebi", registre R$ 0,00.</p>
  <?php if ($active): ?><?php $pledgeForm((int) $me['pledged_cents'] > 0 ? 'Mudar a minha parte' : 'Colocar a minha parte'); ?><?php endif ?>
</section>

<?php if ($active): ?>
<section class="al-section">
  <h2>Convidar</h2>
  <?php if (!empty($shareUrl)): ?><?= UI::shareLink(['url' => $shareUrl, 'label' => 'Link para a família', 'help' => 'Só abre para quem é da família. Não mande para ' . $pool['recipient_name'] . '.']) ?><?php endif ?>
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
  <?php $next = ['open' => ['purchased', 'Já compramos'], 'committed' => ['purchased', 'Já compramos'], 'purchasing' => ['purchased', 'Já compramos'], 'purchased' => ['delivered', 'Já entregamos']][$pool['status']]; ?>
  <form method="post" action="<?= $e($act('avancar')) ?>" class="al-inline-form"><?= $csrfField ?><input type="hidden" name="para" value="<?= $next[0] ?>"><?= UI::button(['label' => $next[1], 'type' => 'submit', 'variant' => 'secondary', 'icon' => $next[0] === 'delivered' ? 'package-check' : 'shopping-bag']) ?></form>
  <p class="al-help">Quem participa recebe um aviso.</p>
  <details class="al-more-details">
    <summary>Mudar a meta</summary>
    <form method="post" action="<?= $e($act('meta')) ?>" class="al-form">
      <?= $csrfField ?>
      <?= UI::textField(['label' => 'Meta em reais', 'name' => 'meta', 'mask' => 'moeda', 'required' => true, 'value' => number_format((int) $pool['goal_cents'] / 100, 2, ',', '.')]) ?>
      <?= UI::button(['label' => 'Mudar meta', 'type' => 'submit', 'variant' => 'secondary']) ?>
    </form>
  </details>
  <details class="al-more-details">
    <summary>Editar nome, prazo e como pagar</summary>
    <form method="post" action="<?= $e($act('detalhes')) ?>" class="al-form">
      <?= $csrfField ?>
      <?= UI::textField(['label' => 'Nome do coletivo', 'name' => 'title', 'value' => $pool['title'], 'maxlength' => 160, 'required' => true]) ?>
      <?= UI::textField(['label' => 'Prazo', 'name' => 'deadline', 'mask' => 'data', 'value' => $deadline ?? '', 'optional' => true]) ?>
      <?= UI::textArea(['label' => 'Detalhes', 'name' => 'description', 'value' => $pool['description'], 'maxlength' => 1500, 'rows' => 3, 'optional' => true]) ?>
      <?= UI::textArea(['label' => 'Como pagar', 'name' => 'instructions', 'value' => $pool['instructions'], 'maxlength' => 1000, 'rows' => 3, 'optional' => true, 'help' => 'Ex.: chave Pix e até quando. Só quem participa vê.']) ?>
      <?= UI::button(['label' => 'Salvar', 'type' => 'submit', 'variant' => 'secondary']) ?>
    </form>
  </details>
  <?php $correct('Mudar a situação'); ?>
  <?= UI::button(['label' => 'Cancelar coletivo', 'variant' => 'ghost', 'icon' => 'x', 'attrs' => ['data-al-dialog-open' => 'cancelar']]) ?>
  <?= UI::dialog(['id' => 'cancelar', 'title' => 'Cancelar este coletivo?', 'text' => 'O presente volta a ficar disponível e quem participa recebe um aviso. O que já foi pago continua anotado até você registrar a devolução.', 'action' => $act('cancelar'), 'hidden' => $csrfField, 'confirm' => ['label' => 'Cancelar coletivo', 'variant' => 'danger'], 'cancelLabel' => 'Voltar']) ?>
</section>
<?php endif ?>

<?php if ($pool['status'] === 'delivered'): ?><?php $correct('Marcou como entregue por engano?'); ?><?php endif ?>
<?php if ($events): ?>
<details class="al-more-details">
  <summary>Histórico</summary>
  <ul class="al-rows">
    <?php foreach ($events as $ev): ?>
      <li class="al-row"><small><?= $e(date('d/m H:i', strtotime($ev['created_at'] . ' UTC'))) ?> · <?= $e($ev['actor']) ?> · <?= $e(CollectiveService::EVENT_LABEL[$ev['kind']] ?? 'fez uma mudança') ?><?= $ev['kind'] === 'invited' && isset($memberName[(int) $ev['note']]) ? ' ' . $e($memberName[(int) $ev['note']]) : '' ?><?= $ev['amount_cents'] !== null ? ' ' . $e($brl((int) $ev['amount_cents'])) : '' ?></small></li>
    <?php endforeach ?>
  </ul>
</details>
<?php endif ?>
<?php endif ?>

<?= UI::privacyNote(['text' => $pool['recipient_name'] . ' não vê este coletivo, quem participa nem os valores.']) ?>
</div>

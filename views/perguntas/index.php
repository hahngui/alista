<?php
/**
 * Perguntas anônimas (PRD 13.1). Recebidas: nunca mostram quem perguntou.
 * Enviadas: o autor vê a resposta, sem contexto de reserva, sorteio ou coletivo.
 * Variáveis: $sent, $rows, $csrf.
 */
use ALista\UI;

$csrfField = '<input type="hidden" name="_csrf" value="' . $e($csrf) . '">';
$when = static fn (?string $d): string => $d ? date('d/m/Y', strtotime($d . ' UTC')) : '';
?>
<header class="al-page-head">
  <?= UI::button(['label' => $backLabel('Meu perfil'), 'variant' => 'ghost', 'icon' => 'arrow-left', 'href' => $back('/meu-perfil'), 'class' => 'al-back']) ?>
</header>
<h1 class="al-page-title">Perguntas</h1>

<nav class="al-segments" aria-label="Perguntas">
  <a class="al-segment" href="/perguntas"<?= !$sent ? ' aria-current="page"' : '' ?>>Recebidas</a>
  <a class="al-segment" href="/perguntas?ver=enviadas"<?= $sent ? ' aria-current="page"' : '' ?>>Enviadas</a>
</nav>

<div class="al-flow">
<?php if ($rows === []): ?>
  <?= $sent
      ? UI::emptyState(['title' => 'Você ainda não perguntou nada.', 'text' => 'Na lista de alguém da família, toque em "Perguntar sem se identificar" para tirar uma dúvida sobre um desejo.'])
      : UI::emptyState(['title' => 'Nenhuma pergunta por aqui.', 'text' => 'Quando alguém da família perguntar algo sobre um desejo seu, a pergunta aparece aqui sem o nome de quem perguntou.']) ?>
<?php elseif ($sent): ?>
  <ul class="al-rows">
    <?php foreach ($rows as $q): ?>
    <li class="al-row al-row--stack">
      <div class="al-row__text">
        <small>Para <?= $e($q['profile_name']) ?><?= $q['wish_title'] ? ' · sobre ' . $e($q['wish_title']) : '' ?> · <?= $e($when($q['created_at'])) ?></small>
        <p class="al-question"><?= nl2br($e($q['body'])) ?></p>
        <?php if ((string) $q['answer'] !== ''): ?>
          <p class="al-answer"><strong>Resposta:</strong> <?= nl2br($e($q['answer'])) ?></p>
        <?php elseif ($q['status'] === 'open'): ?>
          <small>Aguardando resposta.</small>
        <?php else: ?>
          <small>Encerrada sem resposta.</small>
        <?php endif ?>
      </div>
    </li>
    <?php endforeach ?>
  </ul>
<?php else: ?>
  <ul class="al-rows">
    <?php foreach ($rows as $q): $qid = (int) $q['id']; ?>
    <li class="al-row al-row--stack" id="pergunta-<?= $qid ?>">
      <div class="al-row__text">
        <small>Para <?= $e($q['profile_name']) ?><?= $q['wish_title'] ? ' · sobre ' . $e($q['wish_title']) : '' ?> · <?= $e($when($q['created_at'])) ?></small>
        <p class="al-question"><strong>Alguém da família perguntou:</strong> <?= nl2br($e($q['body'])) ?></p>
        <?php if ($q['status'] === 'answered'): ?>
          <p class="al-answer"><strong>Você respondeu:</strong> <?= nl2br($e($q['answer'])) ?></p>
        <?php endif ?>
      </div>
      <?php if ($q['status'] === 'open'): ?>
      <form method="post" action="/perguntas/<?= $qid ?>/responder" class="al-form">
        <?= $csrfField ?>
        <?= UI::textArea(['label' => 'Sua resposta', 'name' => 'resposta', 'maxlength' => 1000, 'rows' => 2, 'required' => true]) ?>
        <?= UI::button(['label' => 'Responder', 'type' => 'submit', 'size' => 'compact']) ?>
      </form>
      <?php endif ?>
      <details class="al-disclosure">
        <summary>Mais opções</summary>
        <div class="al-row__actions">
          <?php if ($q['status'] === 'open'): ?>
          <form method="post" action="/perguntas/<?= $qid ?>/encerrar" class="al-inline-form"><?= $csrfField ?><?= UI::button(['label' => 'Encerrar sem responder', 'type' => 'submit', 'variant' => 'ghost', 'size' => 'compact']) ?></form>
          <?php endif ?>
          <?= UI::button(['label' => 'Bloquear quem enviou', 'variant' => 'ghost', 'size' => 'compact', 'attrs' => ['data-al-dialog-open' => 'bloquear-' . $qid]]) ?>
          <?= UI::button(['label' => 'Denunciar', 'variant' => 'ghost', 'size' => 'compact', 'attrs' => ['data-al-dialog-open' => 'denunciar-' . $qid]]) ?>
        </div>
      </details>
      <?= UI::dialog(['id' => 'bloquear-' . $qid, 'title' => 'Bloquear quem enviou?', 'text' => 'Essa pessoa não poderá mais mandar perguntas para ' . $q['profile_name'] . '. Ela não fica sabendo do bloqueio, e você continua sem saber quem é.',
          'action' => '/perguntas/' . $qid . '/bloquear', 'hidden' => $csrfField, 'confirm' => ['label' => 'Bloquear', 'variant' => 'danger'], 'cancelLabel' => 'Voltar']) ?>
      <?= UI::dialog(['id' => 'denunciar-' . $qid, 'title' => 'Denunciar esta pergunta?', 'text' => 'Só o texto desta pergunta fica disponível para a equipe analisar. Ela sai da sua lista.',
          'content' => UI::textField(['label' => 'Motivo', 'name' => 'motivo', 'maxlength' => 300, 'optional' => true]),
          'action' => '/perguntas/' . $qid . '/denunciar', 'hidden' => $csrfField, 'confirm' => ['label' => 'Denunciar', 'variant' => 'danger'], 'cancelLabel' => 'Voltar']) ?>
    </li>
    <?php endforeach ?>
  </ul>
<?php endif ?>
<?php foreach ($blocked as $b): ?>
<form method="post" action="/perguntas/desbloquear" class="al-inline-form">
  <?= $csrfField ?><input type="hidden" name="perfil" value="<?= (int) $b['id'] ?>">
  <p class="al-help"><?= (int) $b['n'] === 1 ? '1 pessoa bloqueada' : (int) $b['n'] . ' pessoas bloqueadas' ?> nas perguntas para <?= $e($b['display_name']) ?>.</p>
  <?= UI::button(['label' => 'Desfazer bloqueio', 'type' => 'submit', 'variant' => 'ghost', 'size' => 'compact']) ?>
</form>
<?php endforeach ?>
<?= UI::privacyNote(['text' => $sent ? 'Quem recebe a pergunta não vê o seu nome.' : 'O app não mostra quem perguntou para ninguém.']) ?>
</div>

<?php
/**
 * Amigo-secreto (PRD 12). Cada conta vê só o sorteado dos perfis que controla.
 * Variáveis: $exchange, $organizer, $mine, $participants, $exclusions, $groupProfiles, $csrf.
 */
use ALista\UI;

$id = (int) $exchange['id'];
$csrfField = '<input type="hidden" name="_csrf" value="' . $e($csrf) . '">';
$date = $exchange['event_date'] ? date('d/m/Y', strtotime($exchange['event_date'])) : null;
$budget = $exchange['budget_max_cents'] !== null ? UI::money((int) $exchange['budget_max_cents'] / 100) : null;
$confirmed = count(array_filter($participants, static fn ($p) => $p['status'] === 'accepted'));
$excluded = [];
foreach ($exclusions as $x) { $excluded[$x['giver_profile_id'] . '-' . $x['receiver_profile_id']] = true; }
$labels = ['invited' => 'Ainda não respondeu', 'accepted' => 'Confirmou', 'declined' => 'Não vai participar'];
?>
<header class="al-page-head">
  <?= UI::button(['label' => 'Família', 'variant' => 'ghost', 'icon' => 'arrow-left', 'href' => $back('/familia/grupos/' . (int) $exchange['group_id']), 'class' => 'al-back']) ?>
</header>
<h1 class="al-page-title"><?= $e($exchange['name']) ?></h1>
<p class="al-section__text"><?= $e(implode(' · ', array_filter([$date, $budget ? 'até ' . $budget : null, 'Organização: ' . $exchange['organizer_name']]))) ?></p>
<?php if ($exchange['rules']): ?><p class="al-detail__desc"><?= $e($exchange['rules']) ?></p><?php endif ?>
<?php if ($exchange['status'] === 'cancelled'): ?><?= UI::alert(['tone' => 'info', 'message' => 'Este amigo-secreto foi cancelado.']) ?><?php endif ?>

<?php foreach ($mine as $m): $pid = (int) $m['profile_id']; $who = $m['kind'] === 'managed' ? $m['display_name'] : null; ?>
  <?php if ($exchange['status'] === 'drawn' && $m['receiver_profile_id'] !== null): ?>
    <?= UI::secretSantaCard(['title' => $who ? 'Por ' . $who : 'Seu sorteado', 'state' => (int) $exchange['draw_version'] > 1 ? 'redrawn' : 'drawn', 'drawnName' => $m['receiver_name'], 'drawnHref' => '/familia/perfis/' . (int) $m['receiver_profile_id'], 'date' => $date, 'budget' => $budget]) ?>
  <?php elseif ($m['status'] === 'invited' && $exchange['status'] !== 'cancelled'): ?>
    <?php // U22: quem organiza não "convidou a si mesmo"; a decisão de participar continua individual. ?>
    <?= UI::secretSantaCard(['title' => $who ? 'Responder por ' . $who : ($organizer ? 'Você também vai participar?' : 'Você vai participar?'), 'state' => 'invited', 'inviter' => $exchange['organizer_name'],
        'inviteText' => (!$who && $organizer) ? 'Você organiza este amigo-secreto. Participar do sorteio é opcional.' : null,
        'acceptBy' => $exchange['accept_by'] ? date('d/m', strtotime($exchange['accept_by'])) : null, 'action' => '/amigo-secreto/' . $id . '/responder',
        'hidden' => $csrfField . '<input type="hidden" name="perfil" value="' . $pid . '">']) ?>
  <?php elseif ($exchange['status'] !== 'cancelled'): ?>
    <?= UI::secretSantaCard(['title' => ($who ? $who . ': ' : '') . $labels[$m['status']], 'state' => 'waiting']) ?>
    <?php if ($m['status'] === 'accepted' && $exchange['status'] === 'inviting'): ?>
      <form method="post" action="/amigo-secreto/<?= $id ?>/responder" class="al-inline-form"><?= $csrfField ?><input type="hidden" name="perfil" value="<?= $pid ?>"><input type="hidden" name="resposta" value="nao"><?= UI::button(['label' => 'Desistir de participar', 'type' => 'submit', 'variant' => 'ghost', 'size' => 'compact']) ?></form>
    <?php endif ?>
  <?php endif ?>
<?php endforeach ?>

<section class="al-section">
  <h2>Participação</h2>
  <?= UI::progress(['label' => 'Confirmaram', 'value' => $confirmed, 'max' => max(1, count($participants)), 'text' => $confirmed . ' de ' . count($participants)]) ?>
  <ul class="al-rows">
    <?php foreach ($participants as $p): ?><li class="al-row"><strong><?= $e($p['display_name']) ?></strong><small><?= $e($labels[$p['status']]) ?></small></li><?php endforeach ?>
  </ul>
</section>

<?php if ($organizer && $exchange['status'] !== 'cancelled'): ?>
<section class="al-section">
  <h2>Organizar</h2>
  <?php if ($exchange['status'] === 'drawn'): ?>
    <p class="al-section__text">Sorteio feito<?= (int) $exchange['draw_version'] > 1 ? ' (refeito)' : '' ?>. Você não vê quem tirou quem. Mudar participantes ou restrições exige um novo sorteio, e um novo sorteio não apaga o que alguém já viu.</p>
  <?php endif ?>
  <?php if ($exchange['status'] === 'drawn'): ?>
    <?= UI::button(['label' => 'Refazer sorteio', 'variant' => 'secondary', 'icon' => 'shuffle', 'disabled' => $confirmed < 3, 'attrs' => ['data-al-dialog-open' => 'refazer-as']]) ?>
    <?= UI::dialog(['id' => 'refazer-as', 'title' => 'Refazer o sorteio?', 'text' => 'O resultado anterior perde a validade. Quem já viu o nome pode se lembrar dele. Se o novo sorteio não der certo, o atual continua valendo.',
        'action' => '/amigo-secreto/' . $id . '/sortear', 'hidden' => $csrfField, 'confirm' => ['label' => 'Refazer sorteio'], 'cancelLabel' => 'Manter o atual']) ?>
  <?php else: ?>
  <form method="post" action="/amigo-secreto/<?= $id ?>/sortear" class="al-inline-form">
    <?= $csrfField ?>
    <?= UI::button(['label' => 'Sortear agora', 'type' => 'submit', 'icon' => 'shuffle', 'disabled' => $confirmed < 3, 'attrs' => ['data-al-busy' => 'Sorteando…']]) ?>
  </form>
  <?php endif ?>
  <?php if ($confirmed < 3): ?><p class="al-help"><?= $e($confirmed === 1 ? 'Só 1 pessoa confirmou.' : $confirmed . ' pessoas confirmaram.') ?> São precisas pelo menos três para sortear<?= $confirmed < 3 ? ': falta' . (3 - $confirmed === 1 ? ' 1' : 'm ' . (3 - $confirmed)) : '' ?>.</p><?php endif ?>
  <details>
    <summary>Participantes e restrições</summary>
    <form method="post" action="/amigo-secreto/<?= $id ?>/regras" class="al-form">
      <?= $csrfField ?>
      <fieldset class="al-fieldset"><legend class="al-label">Participantes</legend>
        <?php $in = array_map('intval', array_column($participants, 'profile_id')); foreach ($groupProfiles as $pid => $name): ?>
          <?= UI::checkbox(['label' => $name, 'name' => 'perfis[]', 'value' => (string) $pid, 'checked' => in_array((int) $pid, $in, true)]) ?>
        <?php endforeach ?>
      </fieldset>
      <?php // U22: restrições por pessoa ("Quem X não pode tirar?"), com a lista das que já valem. Direção preservada. ?>
      <fieldset class="al-fieldset"><legend class="al-label">Quem não pode tirar quem</legend>
        <?php $defined = []; foreach ($participants as $g) { foreach ($participants as $r) { if (isset($excluded[$g['profile_id'] . '-' . $r['profile_id']])) { $defined[] = $g['display_name'] . ' não tira ' . $r['display_name']; } } } ?>
        <p class="al-help"><?= $defined === [] ? 'Nenhuma restrição ainda.' : 'Valendo agora: ' . $e(implode('; ', $defined)) . '.' ?></p>
        <?php foreach ($participants as $g): $count = 0; foreach ($participants as $r) { if (isset($excluded[$g['profile_id'] . '-' . $r['profile_id']])) { $count++; } } ?>
          <details class="al-exclusion">
            <summary>Quem <?= $e($g['display_name']) ?> não pode tirar?<?= $count > 0 ? ' (' . $count . ')' : '' ?></summary>
            <?php foreach ($participants as $r): if ($g['profile_id'] === $r['profile_id']) { continue; } $key = $g['profile_id'] . '-' . $r['profile_id']; ?>
              <?= UI::checkbox(['label' => $r['display_name'], 'name' => 'exclusoes[]', 'value' => $key, 'checked' => isset($excluded[$key]), 'attrs' => ['aria-label' => $g['display_name'] . ' não tira ' . $r['display_name']]]) ?>
            <?php endforeach ?>
          </details>
        <?php endforeach ?>
      </fieldset>
      <?= UI::checkbox(['label' => 'Sem pares recíprocos', 'name' => 'no_reciprocal', 'checked' => (bool) $exchange['no_reciprocal']]) ?>
      <?= UI::button(['label' => 'Salvar regras', 'type' => 'submit', 'variant' => 'secondary']) ?>
    </form>
  </details>
  <?= UI::button(['label' => 'Cancelar amigo-secreto', 'variant' => 'ghost', 'attrs' => ['data-al-dialog-open' => 'cancelar-as']]) ?>
  <?= UI::dialog(['id' => 'cancelar-as', 'title' => 'Cancelar o amigo-secreto?', 'text' => 'Todos deixam de ver o sorteio. Reservas feitas nas listas continuam valendo.', 'action' => '/amigo-secreto/' . $id . '/cancelar', 'hidden' => $csrfField, 'confirm' => ['label' => 'Cancelar', 'variant' => 'danger'], 'cancelLabel' => 'Voltar']) ?>
</section>
<?php endif ?>
<?= UI::privacyNote(['text' => 'Presentes já escolhidos nas listas continuam ocupados para todos. Ninguém vê quem tirou você.']) ?>

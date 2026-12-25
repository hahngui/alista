<?php
/**
 * Amigo-secreto (PRD 12). Cada conta vê só o sorteado dos perfis que controla.
 * Variáveis: $exchange, $organizer, $mine, $participants, $exclusions, $groupProfiles, $csrf.
 */
use ALista\UI;

$id = (int) $exchange['id'];
$csrfField = '<input type="hidden" name="_csrf" value="' . $e($csrf) . '">';
$date = $exchange['event_date'] ? date('d/m/Y', strtotime($exchange['event_date'])) : null;
$min = $exchange['budget_min_cents'] !== null ? UI::money((int) $exchange['budget_min_cents'] / 100) : null;
$max = $exchange['budget_max_cents'] !== null ? UI::money((int) $exchange['budget_max_cents'] / 100) : null;
$budget = $min && $max ? 'De ' . $min . ' a ' . $max : ($max ? 'Até ' . $max : ($min ? 'A partir de ' . $min : null));
$confirmed = count(array_filter($participants, static fn ($p) => $p['status'] === 'accepted' && $p['in_group']));
$waiting = array_values(array_filter($participants, static fn ($p) => $p['status'] === 'invited' && $p['in_group']));
$drawn = $exchange['status'] === 'drawn';
$here = '/amigo-secreto/' . (int) $exchange['id'];
$excluded = [];
foreach ($exclusions as $x) { $excluded[$x['giver_profile_id'] . '-' . $x['receiver_profile_id']] = true; }
$labels = ['invited' => 'Ainda não respondeu', 'accepted' => 'Confirmou', 'declined' => 'Não vai participar'];
?>
<header class="al-page-head">
  <?= UI::button(['label' => $backLabel('Grupo'), 'variant' => 'ghost', 'icon' => 'arrow-left', 'href' => $back('/familia/grupos/' . (int) $exchange['group_id']), 'class' => 'al-back']) ?>
</header>
<div class="al-flow">
<h1 class="al-page-title"><?= $e($exchange['name']) ?></h1>
<p class="al-section__text"><?= $e(implode(' · ', array_filter([$date, $budget, 'Organização: ' . $exchange['organizer_name']]))) ?></p>
<?php if ($exchange['rules']): ?><p class="al-detail__desc"><?= $e($exchange['rules']) ?></p><?php endif ?>
<?php if ($exchange['status'] === 'cancelled'): ?><?= UI::alert(['tone' => 'info', 'message' => 'Este amigo-secreto foi cancelado.']) ?><?php endif ?>

<?php foreach ($exchange['status'] === 'cancelled' ? [] : $mine as $m): $pid = (int) $m['profile_id']; $who = $m['kind'] === 'managed' ? $m['display_name'] : null;
    $hidden = $csrfField . '<input type="hidden" name="perfil" value="' . $pid . '">'; ?>
  <?php if ($drawn && $m['receiver_profile_id'] !== null): ?>
    <?= UI::secretSantaCard(['title' => $who ? 'Quem ' . $who . ' tirou' : 'Seu sorteado', 'state' => (int) $exchange['draw_version'] > 1 ? 'redrawn' : 'drawn', 'drawnName' => $m['receiver_name'],
        'revealLabel' => $who ? 'Ver quem ' . $who . ' tirou' : null, 'privacy' => !$m['receiver_in_group'] ? 'Essa pessoa saiu do grupo. Fale com ' . ($organizer ? 'o grupo e sorteie de novo.' : $exchange['organizer_name'] . ' para sortear de novo.') : ($who ? 'Só quem cuida do perfil de ' . $who . ' vê.' : null),
        'drawnHref' => !$m['receiver_in_group'] || (int) $m['receiver_profile_id'] === $myProfileId ? null : '/familia/perfis/' . (int) $m['receiver_profile_id'] . '?volta=' . $here, 'date' => $date, 'budgetText' => $budget]) ?>
    <?= UI::button(['label' => $who ? 'Tirar ' . $who . ' do sorteio' : 'Não vou mais participar', 'variant' => 'ghost', 'size' => 'compact', 'attrs' => ['data-al-dialog-open' => 'sair-as-' . $pid]]) ?>
    <?= UI::dialog(['id' => 'sair-as-' . $pid, 'title' => $who ? 'Tirar ' . $who . ' do sorteio?' : 'Sair do amigo-secreto?', 'text' => 'O sorteio já foi feito. Com a saída, ele deixa de valer para todos e ' . $exchange['organizer_name'] . ' precisa sortear de novo.',
        'action' => $here . '/responder', 'hidden' => $hidden . '<input type="hidden" name="resposta" value="nao">', 'confirm' => ['label' => 'Sair', 'variant' => 'danger'], 'cancelLabel' => 'Voltar']) ?>
  <?php elseif ($m['status'] === 'invited'): ?>
    <?php // U22: quem organiza não "convidou a si mesmo"; a decisão de participar continua individual. ?>
    <?= UI::secretSantaCard(['title' => $who ? $who . ' vai participar?' : ($organizer ? 'Você também vai participar?' : 'Você vai participar?'), 'state' => 'invited', 'inviter' => $exchange['organizer_name'],
        'inviteText' => $drawn ? 'O sorteio já foi feito. Se você entrar agora, ele deixa de valer e precisa ser refeito.' : ($organizer ? 'Você organiza este amigo-secreto. ' . ($who ? 'Responda por ' . $who . '.' : 'Participar do sorteio é opcional.') : null),
        'acceptBy' => !$drawn && $exchange['accept_by'] ? date('d/m', strtotime($exchange['accept_by'])) : null, 'action' => $here . '/responder',
        'hidden' => $hidden]) ?>
  <?php elseif ($m['status'] === 'declined'): ?>
    <?= UI::secretSantaCard(['title' => ($who ?: 'Você') . ' não vai participar', 'state' => 'waiting', 'noteIcon' => 'info', 'note' => $drawn ? 'O sorteio já foi feito.' : 'Dá para mudar de ideia até o sorteio.']) ?>
    <?php if (!$drawn): ?>
      <form method="post" action="<?= $here ?>/responder" class="al-inline-form"><?= $hidden ?><input type="hidden" name="resposta" value="sim"><?= UI::button(['label' => $who ? 'Incluir ' . $who : 'Quero participar', 'type' => 'submit', 'variant' => 'secondary', 'size' => 'compact']) ?></form>
    <?php endif ?>
  <?php else: ?>
    <?= UI::secretSantaCard(['title' => ($who ?: 'Você') . ' vai participar', 'state' => 'waiting', 'date' => $date, 'budgetText' => $budget, 'note' => 'Aguardando o sorteio. Avisamos quando sair.']) ?>
    <form method="post" action="<?= $here ?>/responder" class="al-inline-form"><?= $hidden ?><input type="hidden" name="resposta" value="nao"><?= UI::button(['label' => $who ? $who . ' não vai mais' : 'Não vou mais participar', 'type' => 'submit', 'variant' => 'ghost', 'size' => 'compact']) ?></form>
  <?php endif ?>
<?php endforeach ?>

<section class="al-section">
  <h2>Participação</h2>
  <?= UI::progress(['label' => 'Confirmaram', 'value' => $confirmed, 'max' => max(1, count($participants)), 'text' => $confirmed . ' de ' . count($participants)]) ?>
  <ul class="al-rows">
    <?php foreach ($participants as $p): ?><li class="al-row"><strong><?= $e($p['display_name']) ?></strong><small><?= $e($p['in_group'] ? $labels[$p['status']] : 'Saiu do grupo') ?></small></li><?php endforeach ?>
  </ul>
</section>

<?php if ($organizer && $exchange['status'] !== 'cancelled'): ?>
<section class="al-section" id="organizar">
  <h2>Organizar</h2>
  <?php if ($gone !== []): ?>
    <?= UI::alert(['tone' => 'warning', 'title' => 'Sorteie de novo', 'message' => implode(', ', $gone) . (count($gone) === 1 ? ' estava no sorteio e saiu do grupo.' : ' estavam no sorteio e saíram do grupo.') . ' Alguém ficou sem ter para quem dar.']) ?>
  <?php endif ?>
  <?php if ($exchange['status'] === 'drawn'): ?>
    <p class="al-section__text">Sorteio feito<?= (int) $exchange['draw_version'] > 1 ? ' (refeito)' : '' ?>. Você não vê quem tirou quem. Mudar participantes ou restrições exige um novo sorteio, e um novo sorteio não apaga o que alguém já viu.</p>
  <?php endif ?>
  <?php if ($exchange['status'] === 'drawn'): ?>
    <?= UI::button(['label' => 'Refazer sorteio', 'variant' => 'secondary', 'icon' => 'shuffle', 'disabled' => $confirmed < 3, 'attrs' => ['data-al-dialog-open' => 'refazer-as']]) ?>
    <?= UI::dialog(['id' => 'refazer-as', 'title' => 'Refazer o sorteio?', 'text' => 'O resultado anterior perde a validade. Quem já viu o nome pode se lembrar dele. Se o novo sorteio não der certo, o atual continua valendo.',
        'action' => '/amigo-secreto/' . $id . '/sortear', 'hidden' => $csrfField, 'confirm' => ['label' => 'Refazer sorteio'], 'cancelLabel' => 'Manter o atual']) ?>
  <?php elseif ($waiting !== [] && $confirmed >= 3): $names = array_column($waiting, 'display_name'); $last = array_pop($names); ?>
    <?= UI::button(['label' => 'Sortear agora', 'icon' => 'shuffle', 'attrs' => ['data-al-dialog-open' => 'sortear-as']]) ?>
    <?= UI::dialog(['id' => 'sortear-as', 'title' => 'Sortear sem quem não respondeu?', 'text' => ($names ? implode(', ', $names) . ' e ' . $last . ' ainda não responderam e ficam' : $last . ' ainda não respondeu e fica') . ' de fora. Se alguém entrar depois, será preciso sortear de novo.',
        'action' => $here . '/sortear', 'hidden' => $csrfField, 'confirm' => ['label' => 'Sortear com ' . $confirmed . ' pessoas'], 'cancelLabel' => 'Esperar']) ?>
  <?php else: ?>
  <form method="post" action="<?= $here ?>/sortear" class="al-inline-form">
    <?= $csrfField ?>
    <?= UI::button(['label' => 'Sortear agora', 'type' => 'submit', 'icon' => 'shuffle', 'disabled' => $confirmed < 3, 'attrs' => ['data-al-busy' => 'Sorteando…']]) ?>
  </form>
  <?php endif ?>
  <?php if ($confirmed < 3): ?><p class="al-help"><?= $e($confirmed === 0 ? 'Ninguém confirmou ainda.' : ($confirmed === 1 ? 'Só 1 pessoa confirmou.' : $confirmed . ' pessoas confirmaram.')) ?> O sorteio precisa de pelo menos três.</p><?php endif ?>
  <details class="al-more-details">
    <summary>Participantes e restrições</summary>
    <form method="post" action="/amigo-secreto/<?= $id ?>/regras" class="al-form">
      <?= $csrfField ?>
      <fieldset class="al-fieldset"><legend class="al-label">Participantes</legend>
        <p class="al-help">Quem entrar agora recebe um convite para confirmar.</p>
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
      <?= UI::checkbox(['label' => 'Duas pessoas não podem tirar uma à outra', 'help' => 'Se Ana tirar Beto, Beto não tira Ana.', 'name' => 'no_reciprocal', 'checked' => (bool) $exchange['no_reciprocal']]) ?>
      <?php if ($drawn): ?><p class="al-help">O sorteio já foi feito: qualquer mudança aqui faz ele deixar de valer para todos.</p><?php endif ?>
      <?= UI::button(['label' => 'Salvar', 'type' => 'submit', 'variant' => 'secondary']) ?>
    </form>
  </details>
  <?= UI::button(['label' => 'Cancelar amigo-secreto', 'variant' => 'ghost', 'attrs' => ['data-al-dialog-open' => 'cancelar-as']]) ?>
  <?= UI::dialog(['id' => 'cancelar-as', 'title' => 'Cancelar o amigo-secreto?', 'text' => 'Todos deixam de ver o sorteio. Quem participa recebe um aviso. Reservas feitas nas listas continuam valendo.', 'action' => '/amigo-secreto/' . $id . '/cancelar', 'hidden' => $csrfField, 'confirm' => ['label' => 'Cancelar amigo-secreto', 'variant' => 'danger'], 'cancelLabel' => 'Voltar']) ?>
</section>
<?php endif ?>
<?= UI::privacyNote(['text' => 'Presentes já escolhidos nas listas continuam ocupados para todos. Ninguém vê quem tirou você.']) ?>
</div>

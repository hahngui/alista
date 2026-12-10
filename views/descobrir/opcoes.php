<?php
/**
 * Resultado da pesquisa de opções (PRD 6.3; CA-52). Links vêm das fontes citadas e passaram pela validação.
 * Preço só aparece quando lido na loja; o resto é opção a conferir. Escolher não altera reserva nem desejo.
 * Variáveis: $search, $wish, $owner, $csrf.
 */
use ALista\UI;

$similar = $search['mode'] === 'similar';
$csrfField = '<input type="hidden" name="_csrf" value="' . $e($csrf) . '">';
$errors = [
    'disabled' => 'A pesquisa automática ainda não está ligada. Você pode procurar na loja de sua preferência e colar o link.',
    'user_limit' => 'Você chegou ao limite de pesquisas de hoje. Tente amanhã.',
    'budget' => 'A pesquisa automática está pausada por hoje. Tente amanhã.',
    'no_results' => 'Não encontramos páginas de loja que desse para conferir.',
];
?>
<header class="al-page-head">
  <?= UI::button(['label' => 'Voltar ao desejo', 'variant' => 'ghost', 'icon' => 'arrow-left', 'href' => $back('/desejos/' . (int) $wish['id']), 'class' => 'al-back']) ?>
</header>
<p class="al-section__text"><?= $e($wish['title']) ?></p>
<h1 class="al-page-title"><?= $similar ? 'Algo parecido' : 'Opções de compra' ?></h1>

<?php if ($search['results'] === []): ?>
  <?= UI::emptyState(['title' => 'Nada para mostrar agora.', 'text' => $errors[$search['error']] ?? 'A pesquisa não respondeu a tempo. Tente de novo mais tarde.']) ?>
<?php else: ?>
  <ul class="al-rows">
    <?php foreach ($search['results'] as $i => $o): ?>
    <li class="al-row al-row--stack">
      <div class="al-row__text">
        <strong><?= $e($o['title']) ?></strong>
        <small><?= $e($o['merchant'] ?? '') ?></small>
        <?php if ($o['price_cents'] !== null): ?>
          <small><?= $e(UI::money($o['price_cents'] / 100, (string) $o['currency'])) ?> · lido na loja em <?= $e(date('d/m', strtotime((string) $o['checked_at'] . ' UTC'))) ?>. Pode ter mudado.</small>
        <?php else: ?>
          <small>Opção a conferir: abra a loja para ver preço e disponibilidade.</small>
        <?php endif ?>
        <?php if ($o['reason']): ?><small><?= $e($o['reason']) ?></small><?php endif ?>
      </div>
      <div class="al-row__actions">
        <?= UI::button(['label' => 'Abrir loja', 'variant' => 'secondary', 'size' => 'compact', 'iconEnd' => 'external-link', 'href' => $o['url'], 'attrs' => ['target' => '_blank', 'rel' => 'noopener noreferrer nofollow']]) ?>
        <?php if ($owner && !$similar): ?>
        <form method="post" action="/pesquisas/<?= (int) $search['id'] ?>/adicionar" class="al-inline-form"><?= $csrfField ?><input type="hidden" name="opcao" value="<?= (int) $i ?>"><?= UI::button(['label' => 'Guardar no desejo', 'type' => 'submit', 'variant' => 'ghost', 'size' => 'compact', 'icon' => 'plus']) ?></form>
        <?php endif ?>
      </div>
    </li>
    <?php endforeach ?>
  </ul>
<?php endif ?>
<p class="al-help">Os resultados vêm de uma pesquisa na web e não garantem o menor preço. Abrir uma loja não reserva nem marca nada.<?= $similar && !$owner ? ' Um presente parecido não muda o desejo da lista.' : '' ?></p>

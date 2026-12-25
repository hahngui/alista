<?php
/**
 * Minha lista (PRD 4.1, 5.5): desejos do perfil em uso. O dono nunca vê reservas.
 * Variáveis: $cards, $total, $page, $perPage, $tab, $filters, $counts, $isManaged, $profileName.
 */
use ALista\UI;
use App\Services\WishInput;

$tabs = ['active' => 'Na lista', 'draft' => 'Rascunhos', 'received' => 'Recebidos', 'archived' => 'Arquivados'];
$q = static fn (array $extra): string => '/minha-lista?' . http_build_query(array_filter($extra + ['ver' => $tab !== 'active' ? $tab : null], static fn ($v) => $v !== null && $v !== '' && $v !== false));
$hasFilter = $filters['q'] !== '' || $filters['category'] !== '' || $filters['type'] !== '' || $filters['favorites'] || $filters['min'] !== null || $filters['max'] !== null;
$money = static fn (?int $c): string => $c === null ? '' : number_format($c / 100, 2, ',', '.');
// U14: estado atual da lista (busca, filtros, página) para a volta do detalhe e para tirar um filtro por vez.
$state = ['q' => $filters['q'], 'categoria' => $filters['category'], 'tipo' => $filters['type'], 'favoritos' => $filters['favorites'] ? 1 : null,
    'de' => $money($filters['min']), 'ate' => $money($filters['max']), 'sem_preco' => $filters['unknown_price'] ? 1 : null];
$here = $q($state + ['pagina' => $page > 1 ? $page : null]);
$here = rtrim($here, '?');
$chips = array_filter([
    'q' => $filters['q'] !== '' ? '“' . $filters['q'] . '”' : null,
    'categoria' => $filters['category'] !== '' ? $filters['category'] : null,
    'tipo' => $filters['type'] !== '' ? (WishInput::TYPES[$filters['type']] ?? null) : null,
    'favoritos' => $filters['favorites'] ? 'Só favoritos' : null,
    'de' => $filters['min'] !== null ? 'A partir de R$ ' . $money($filters['min']) : null,
    'ate' => $filters['max'] !== null ? 'Até R$ ' . $money($filters['max']) : null,
    'sem_preco' => $filters['unknown_price'] ? 'Inclui sem preço' : null,
]);
$cards = array_map(static function (array $c) use ($csrf, $here): array {
    $c['csrf'] = $csrf;
    $c['favoriteReturn'] = $here;
    if (isset($c['href'], $c['id'])) {
        $c['href'] .= (str_contains($c['href'], '?') ? '&' : '?') . 'volta=' . rawurlencode($here . '#desejo-' . (int) $c['id']);
    }
    return $c;
}, $cards);
?>
<header class="al-page-head">
  <h1 class="al-page-title"><?= $isManaged ? 'Lista de ' . $e($profileName) : 'Minha lista' ?></h1>
  <div class="al-actions al-list-actions">
    <?= UI::button(['label' => 'Novo desejo', 'icon' => 'plus', 'href' => '/minha-lista/novo']) ?>
    <?php if (!empty($tease)) { require __DIR__ . '/../provocar/_botao.php'; } ?>
  </div>
</header>

<?php $tabs = array_filter($tabs, static fn ($label, $key) => $key === 'active' || $tab === $key || (int) ($counts[$key] ?? 0) > 0, ARRAY_FILTER_USE_BOTH); ?>
<?php if (count($tabs) > 1): ?>
<nav class="al-segments" aria-label="Situação dos desejos">
<?php foreach ($tabs as $key => $label): $n = (int) ($counts[$key] ?? 0); ?>
  <a class="al-segment" href="<?= $e($key === 'active' ? '/minha-lista' : '/minha-lista?ver=' . $key) ?>"<?= $tab === $key ? ' aria-current="page"' : '' ?>><?= $e($label) ?><?php if ($n > 0): ?> <span class="al-segment__n"><?= $n ?></span><?php endif ?></a>
<?php endforeach ?>
</nav>
<?php endif ?>

<?php if ($priceChecks !== [] && !$hasFilter) { require __DIR__ . '/../desejo/_confira-preco.php'; } ?>

<?php if ($hasFilter || $total > 6): ?>
<?php if ($chips !== []): ?>
<ul class="al-chips" aria-label="Filtros em uso">
  <?php foreach ($chips as $key => $label): ?>
  <li><a class="al-chip-remove" href="<?= $e(rtrim($q(array_diff_key($state, [$key => 1])), '?')) ?>" aria-label="Tirar o filtro <?= $e($label) ?>"><?= $e($label) ?><?= UI::icon('x') ?></a></li>
  <?php endforeach ?>
  <li><a class="al-link" href="<?= $e($tab === 'active' ? '/minha-lista' : '/minha-lista?ver=' . $tab) ?>">Limpar</a></li>
</ul>
<?php endif ?>
<details class="al-filters">
  <summary><?= UI::icon('filter') ?> <?= $hasFilter ? 'Mudar busca e filtros' : 'Buscar e filtrar' ?></summary>
  <form method="get" action="/minha-lista" class="al-form al-filters__form" role="search">
    <?php if ($tab !== 'active'): ?><input type="hidden" name="ver" value="<?= $e($tab) ?>"><?php endif ?>
    <?= UI::textField(['label' => 'Buscar', 'name' => 'q', 'value' => $filters['q'], 'type' => 'search', 'placeholder' => 'Nome, loja ou detalhe', 'maxlength' => 80]) ?>
    <div class="al-form__row">
      <?= UI::select(['label' => 'Categoria', 'name' => 'categoria', 'value' => $filters['category'], 'options' => ['' => 'Todas'] + array_combine(WishInput::CATEGORIES, WishInput::CATEGORIES)]) ?>
      <?= UI::select(['label' => 'Tipo', 'name' => 'tipo', 'value' => $filters['type'], 'options' => ['' => 'Todos'] + WishInput::TYPES]) ?>
    </div>
    <fieldset class="al-form__row">
      <legend class="al-label">Faixa de preço em reais</legend>
      <?= UI::textField(['label' => 'De', 'name' => 'de', 'mask' => 'moeda', 'value' => $money($filters['min'])]) ?>
      <?= UI::textField(['label' => 'Até', 'name' => 'ate', 'mask' => 'moeda', 'value' => $money($filters['max'])]) ?>
    </fieldset>
    <?= UI::checkbox(['label' => 'Incluir desejos sem preço ou em outra moeda', 'name' => 'sem_preco', 'checked' => $filters['unknown_price']]) ?>
    <?= UI::checkbox(['label' => 'Só favoritos', 'name' => 'favoritos', 'checked' => $filters['favorites']]) ?>
    <div class="al-actions">
      <?= UI::button(['label' => 'Aplicar', 'type' => 'submit', 'variant' => 'secondary']) ?>
      <?php if ($hasFilter): ?><?= UI::link(['label' => 'Limpar filtros', 'href' => $tab === 'active' ? '/minha-lista' : '/minha-lista?ver=' . $tab, 'chevron' => false]) ?><?php endif ?>
    </div>
  </form>
</details>
<?php endif ?>

<?php if ($cards === []): ?>
  <?php if ($hasFilter): ?>
    <?= UI::emptyState(['title' => 'Nenhum desejo com esses filtros.', 'text' => 'Tente outra busca ou limpe os filtros.', 'level' => 2, 'action' => ['label' => 'Limpar filtros', 'href' => $tab === 'active' ? '/minha-lista' : '/minha-lista?ver=' . $tab, 'variant' => 'secondary']]) ?>
  <?php elseif ($tab === 'active'): ?>
    <?= UI::emptyState(['title' => $isManaged ? 'A lista de ' . $profileName . ' começa aqui.' : 'Sua lista começa aqui.', 'text' => 'Cole o link de um produto, envie uma foto ou descreva uma ideia. Você revisa tudo antes de a família ver.', 'action' => ['label' => 'Adicionar primeiro desejo', 'href' => '/minha-lista/novo', 'icon' => 'plus']]) ?>
  <?php elseif ($tab === 'draft'): ?>
    <?= UI::emptyState(['title' => 'Nenhum rascunho.', 'text' => 'Rascunhos guardam o que você começou a cadastrar e ainda não salvou. Só você vê.']) ?>
  <?php elseif ($tab === 'received'): ?>
    <?= UI::emptyState(['title' => 'Nada recebido ainda.', 'text' => 'Quando você marcar um desejo como recebido, ele aparece aqui com a data.']) ?>
  <?php else: ?>
    <?= UI::emptyState(['title' => 'Nada arquivado.', 'text' => 'Desejos arquivados saem da lista da família e ficam guardados aqui.']) ?>
  <?php endif ?>
<?php else: ?>
  <p class="al-section__text" role="status" id="resultados" tabindex="-1" data-al-results><?= $total === 1 ? '1 desejo' . ($hasFilter ? ' encontrado' : '') : $e($total) . ' desejos' . ($hasFilter ? ' encontrados' : '') ?></p>
  <?php if ($tab === 'draft'): ?>
    <?= UI::privacyNote(['text' => 'Rascunhos são só seus. A família só vê o que você salvar e compartilhar com um grupo.']) ?>
  <?php endif ?>
  <?= UI::wishList(['role' => 'owner', 'items' => $cards]) ?>
  <?php if ($total > $page * $perPage): $lastId = preg_match('/volta=/', (string) (end($cards)['href'] ?? '')) ? '#desejo-' . (int) end($cards)['id'] : ''; ?>
    <div class="al-more"><?= UI::button(['label' => 'Ver mais', 'variant' => 'secondary', 'href' => $q(['q' => $filters['q'], 'categoria' => $filters['category'], 'tipo' => $filters['type'], 'favoritos' => $filters['favorites'] ? 1 : null, 'de' => $money($filters['min']), 'ate' => $money($filters['max']), 'sem_preco' => $filters['unknown_price'] ? 1 : null, 'pagina' => $page + 1]) . $lastId]) ?></div>
  <?php endif ?>
<?php endif ?>

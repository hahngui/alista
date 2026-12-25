<?php
/**
 * Desejos de outra pessoa, para quem presenteia (PRD 3.1, 7). Incluído em family/profile.
 * Variáveis: $wishes (cards de WishPresenter::giverCard), $wishFilters, $profile.
 */
use ALista\UI;
use App\Services\WishInput;

$f = $wishFilters;
$hasFilter = $f['q'] !== '' || $f['category'] !== '' || $f['type'] !== '' || $f['favorites'] || $f['min'] !== null || $f['max'] !== null || $f['availability'] !== '';
$money = static fn (?int $c): string => $c === null ? '' : number_format($c / 100, 2, ',', '.');
$base = '/familia/perfis/' . (int) $profile['id'];
// U14: estado da lista para voltar do detalhe ao mesmo ponto e tirar um filtro por vez.
$state = array_filter(['q' => $f['q'], 'categoria' => $f['category'], 'tipo' => $f['type'], 'disponibilidade' => $f['availability'],
    'favoritos' => $f['favorites'] ? 1 : null, 'de' => $money($f['min']), 'ate' => $money($f['max']), 'sem_preco' => $f['unknown_price'] ? 1 : null,
    'volta' => $_GET['volta'] ?? null], static fn ($v) => $v !== null && $v !== '' && is_scalar($v));
$url = static fn (array $st): string => $base . ($st ? '?' . http_build_query($st) : '');
$here = $url(array_diff_key($state, ['volta' => 1]));
$chips = array_filter([
    'q' => $f['q'] !== '' ? '“' . $f['q'] . '”' : null,
    'categoria' => $f['category'] !== '' ? $f['category'] : null,
    'disponibilidade' => $f['availability'] === 'available' ? 'Ainda disponíveis' : ($f['availability'] === 'chosen' ? 'Já escolhidos' : null),
    'favoritos' => $f['favorites'] ? 'Só favoritos' : null,
    'de' => $f['min'] !== null ? 'A partir de R$ ' . $money($f['min']) : null,
    'ate' => $f['max'] !== null ? 'Até R$ ' . $money($f['max']) : null,
    'sem_preco' => $f['unknown_price'] ? 'Inclui sem preço' : null,
]);
$wishes = array_map(static function (array $c) use ($here): array {
    if (isset($c['href'], $c['id'])) {
        $c['href'] .= '?volta=' . rawurlencode($here . '#desejo-' . (int) $c['id']);
    }
    return $c;
}, $wishes);
?>
<section class="al-section" aria-labelledby="desejos">
  <h2 id="desejos">Desejos</h2>
  <?php if ($chips !== []): ?>
  <ul class="al-chips" aria-label="Filtros em uso">
    <?php foreach ($chips as $key => $label): ?>
    <li><a class="al-chip-remove" href="<?= $e($url(array_diff_key($state, [$key => 1]))) ?>" aria-label="Tirar o filtro <?= $e($label) ?>"><?= $e($label) ?><?= UI::icon('x') ?></a></li>
    <?php endforeach ?>
    <li><a class="al-link" href="<?= $e($url(array_intersect_key($state, ['volta' => 1]))) ?>">Limpar</a></li>
  </ul>
  <?php elseif (count($wishes) > 3): ?>
  <p><a class="al-chip-remove" href="<?= $e($url($state + ['disponibilidade' => 'available'])) ?>">Só os ainda disponíveis</a></p>
  <?php endif ?>
  <?php if ($hasFilter || count($wishes) > 6): ?>
  <details class="al-filters">
    <summary><?= UI::icon('filter') ?> <?= $hasFilter ? 'Mudar busca e filtros' : 'Buscar e filtrar' ?></summary>
    <form method="get" action="<?= $e($base) ?>" class="al-form al-filters__form" role="search">
      <?php if (!empty($state['volta'])): ?><input type="hidden" name="volta" value="<?= $e($state['volta']) ?>"><?php endif ?>
      <?= UI::textField(['label' => 'Buscar', 'name' => 'q', 'value' => $f['q'], 'type' => 'search', 'maxlength' => 80]) ?>
      <div class="al-form__row">
        <?= UI::select(['label' => 'Categoria', 'name' => 'categoria', 'value' => $f['category'], 'options' => ['' => 'Todas'] + array_combine(WishInput::CATEGORIES, WishInput::CATEGORIES)]) ?>
        <?= UI::select(['label' => 'Disponibilidade', 'name' => 'disponibilidade', 'value' => $f['availability'], 'options' => ['' => 'Todos', 'available' => 'Ainda disponíveis', 'chosen' => 'Já escolhidos']]) ?>
      </div>
      <fieldset class="al-form__row">
        <legend class="al-label">Faixa de preço em reais</legend>
        <?= UI::textField(['label' => 'De', 'name' => 'de', 'mask' => 'moeda', 'value' => $money($f['min'])]) ?>
        <?= UI::textField(['label' => 'Até', 'name' => 'ate', 'mask' => 'moeda', 'value' => $money($f['max'])]) ?>
      </fieldset>
      <?= UI::checkbox(['label' => 'Incluir desejos sem preço ou em outra moeda', 'name' => 'sem_preco', 'checked' => $f['unknown_price']]) ?>
      <?= UI::checkbox(['label' => 'Só favoritos', 'name' => 'favoritos', 'checked' => $f['favorites']]) ?>
      <div class="al-actions">
        <?= UI::button(['label' => 'Aplicar', 'type' => 'submit', 'variant' => 'secondary']) ?>
        <?php if ($hasFilter): ?><?= UI::link(['label' => 'Limpar filtros', 'href' => $base, 'chevron' => false]) ?><?php endif ?>
      </div>
    </form>
  </details>
  <?php endif ?>
  <?php if ($wishes === [] && !$hasFilter && !empty($canManage)): ?>
    <?= UI::emptyState(['level' => 3, 'title' => 'Nenhum desejo compartilhado ainda.', 'text' => 'Você cuida da lista de ' . $profile['display_name'] . '. Abra a lista para adicionar o primeiro desejo.', 'action' => ['label' => 'Cuidar da lista', 'href' => '/meu-perfil/perfis/' . (int) $profile['id'], 'variant' => 'secondary']]) ?>
  <?php elseif ($wishes === []): ?>
    <?= UI::emptyState(['level' => 3, 'title' => $hasFilter ? 'Nenhum desejo com esses filtros.' : 'Nenhum desejo compartilhado ainda.', 'text' => $hasFilter ? 'Tente outra busca.' : 'Quando ' . $profile['display_name'] . ' compartilhar desejos com um grupo seu, eles aparecem aqui.', 'action' => $hasFilter ? ['label' => 'Limpar filtros', 'href' => $url(array_intersect_key($state, ['volta' => 1])), 'variant' => 'secondary'] : null]) ?>
  <?php else: ?>
    <?php if ($hasFilter): ?><p class="al-section__text" role="status" id="resultados" tabindex="-1"><?= count($wishes) === 1 ? '1 desejo encontrado' : count($wishes) . ' desejos encontrados' ?></p><?php endif ?>
    <?= UI::wishList(['role' => 'giver', 'items' => $wishes]) ?>
  <?php endif ?>
  <?= UI::privacyNote(['text' => $profile['display_name'] . ' não vê quem escolheu nem quando.']) ?>
</section>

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
?>
<section class="al-section" aria-labelledby="desejos">
  <h2 id="desejos">Lista de desejos</h2>
  <details class="al-filters"<?= $hasFilter ? ' open' : '' ?>>
    <summary><?= UI::icon('filter') ?> Buscar e filtrar<?= $hasFilter ? ' (filtros ativos)' : '' ?></summary>
    <form method="get" action="<?= $e($base) ?>" class="al-form al-filters__form" role="search">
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
  <?php if ($wishes === []): ?>
    <?= UI::emptyState(['title' => $hasFilter ? 'Nenhum desejo com esses filtros.' : 'Nenhum desejo compartilhado ainda.', 'text' => $hasFilter ? 'Tente outra busca.' : 'Quando ' . $profile['display_name'] . ' compartilhar desejos com um grupo seu, eles aparecem aqui.']) ?>
  <?php else: ?>
    <?= UI::wishList(['role' => 'giver', 'items' => $wishes]) ?>
  <?php endif ?>
  <p><?= UI::link(['label' => 'Organizar um presente coletivo para ' . $profile['display_name'], 'href' => '/coletivos/novo?perfil=' . (int) $profile['id']]) ?></p>
  <?= UI::privacyNote(['text' => $profile['display_name'] . ' não vê quem escolheu nem quando.']) ?>
</section>

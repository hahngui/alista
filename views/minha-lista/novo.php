<?php
/**
 * Novo desejo (PRD 5.1) em um campo só: cole um ou vários links, escreva o que quer ou mande uma foto.
 * Com link, o servidor importa; sem link, o texto vira o nome do desejo. Nada vai para a família antes da revisão.
 * Variáveis: $link, $idem, $aiAvailable, $csrf.
 */
use ALista\UI;
?>
<header class="al-page-head">
  <?= UI::button(['label' => 'Minha lista', 'variant' => 'ghost', 'icon' => 'arrow-left', 'href' => $back('/minha-lista'), 'class' => 'al-back']) ?>
  <h1 class="al-page-title">O que você quer ganhar?</h1>
</header>

<form method="post" action="/minha-lista/importar" enctype="multipart/form-data" class="al-quick" id="importar" data-al-quick>
  <input type="hidden" name="_csrf" value="<?= $e($csrf) ?>">
  <input type="hidden" name="_idem" value="<?= $e($idem) ?>">
  <label class="al-quick__label" for="importar-link">Cole o link da loja ou escreva com suas palavras</label>
  <textarea class="al-input al-quick__input" id="importar-link" name="link" rows="2" maxlength="8000" autocomplete="off" autocapitalize="sentences"
    placeholder="Ex.: https://loja.com.br/produto ou “aula de cerâmica”" aria-describedby="importar-ajuda"><?= $e($link) ?></textarea>
  <p class="al-help" id="importar-ajuda">Com link, a gente busca nome, foto e preço. Pode colar vários links de uma vez.</p>
  <?= UI::button(['label' => 'Continuar', 'type' => 'submit', 'block' => true, 'iconEnd' => 'chevron-right', 'attrs' => ['data-al-busy' => 'Buscando…']]) ?>
  <div class="al-quick__alt">
    <span class="al-quick__or">ou</span>
    <span hidden data-al-clip-wrap><?= UI::button(['label' => 'Colar link copiado', 'variant' => 'secondary', 'icon' => 'copy', 'attrs' => ['data-al-paste' => 'importar-link']]) ?></span>
    <label class="al-btn al-btn--secondary al-quick__photo" for="importar-foto"><?= UI::icon('image') ?><span>Mandar uma foto</span></label>
    <input class="al-sr" id="importar-foto" type="file" name="imagem" accept="image/jpeg,image/png,image/webp">
  </div>
</form>

<p class="al-quick__ideas">Sem ideias? <?= UI::link(['label' => 'Ver sugestões de presente', 'href' => '/minha-lista/inspiracao?volta=/minha-lista/novo']) ?></p>

<?= UI::privacyNote(['text' => 'Ninguém da família vê nada antes de você conferir e salvar.']) ?>

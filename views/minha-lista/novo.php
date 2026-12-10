<?php
/**
 * Novo desejo (PRD 5.1): colar ou soltar link, vários links, imagem, ou digitar.
 * Nada vai para a família antes da revisão. Variáveis: $link, $idem, $aiAvailable, $csrf.
 */
use ALista\UI;

$hidden = '<input type="hidden" name="_csrf" value="' . $e($csrf) . '"><input type="hidden" name="_idem" value="' . $e($idem) . '">';
?>
<header class="al-page-head">
  <?= UI::button(['label' => 'Voltar', 'variant' => 'ghost', 'icon' => 'arrow-left', 'href' => '/minha-lista', 'attrs' => ['data-al-back' => '/minha-lista']]) ?>
  <h1 class="al-page-title">Novo desejo</h1>
</header>

<?php
// O DS não recebe valor inicial no link; o compartilhamento do celular (/compartilhar) chega com ?link=.
$dropzone = UI::importDropzone([
    'id' => 'importar',
    'action' => '/minha-lista/importar',
    'hidden' => $hidden,
    'help' => 'Cole o link da loja. A gente preenche o que conseguir e você revisa antes de salvar. Pode colar vários links de uma vez.',
    'class' => 'al-import--novo',
    'manualHref' => '#digitar',
]);
if ($link !== '') {
    $dropzone = preg_replace('/name="link"/', 'name="link" value="' . $e($link) . '"', $dropzone, 1);
}
echo $dropzone;
?>
<p class="al-import__clip" hidden data-al-clip-wrap><?= UI::button(['label' => 'Colar link copiado', 'variant' => 'secondary', 'size' => 'compact', 'icon' => 'copy', 'attrs' => ['data-al-paste' => 'importar-link']]) ?></p>

<details class="al-section al-batch">
  <summary>Tenho vários links</summary>
  <form method="post" action="/minha-lista/importar" class="al-form">
    <?= $hidden ?>
    <?= UI::textArea(['label' => 'Links, um por linha', 'name' => 'links', 'rows' => 5, 'maxlength' => 8000, 'help' => 'Até 10 links por vez. Cada um vira um rascunho para você revisar.']) ?>
    <?= UI::button(['label' => 'Buscar todos', 'type' => 'submit', 'variant' => 'secondary', 'attrs' => ['data-al-busy' => 'Buscando…']]) ?>
  </form>
</details>

<section class="al-section" id="digitar">
  <h2>Prefere digitar?</h2>
  <p class="al-section__text">Serve para ideias abertas, experiências e coisas sem link. Você completa os detalhes na próxima tela.</p>
  <form method="post" action="/minha-lista/manual" class="al-form">
    <input type="hidden" name="_csrf" value="<?= $e($csrf) ?>">
    <?= UI::textField(['label' => 'O que você quer ganhar?', 'name' => 'title', 'maxlength' => 160, 'placeholder' => 'Ex.: Aula de cerâmica, livro de receitas', 'optional' => true]) ?>
    <?= UI::button(['label' => 'Continuar', 'type' => 'submit', 'variant' => 'secondary', 'iconEnd' => 'chevron-right']) ?>
  </form>
</section>

<section class="al-section" id="inspiracao">
  <h2>Sem ideias?</h2>
  <p class="al-section__text">Responda algumas perguntas rápidas e receba sugestões para começar.</p>
  <?= UI::button(['label' => 'Buscar inspiração', 'variant' => 'ghost', 'icon' => 'gift', 'href' => '/minha-lista/inspiracao']) ?>
</section>

<?php if (!$aiAvailable): ?>
<?= UI::privacyNote(['text' => 'A leitura de imagens depende da ajuda automática, que está desligada agora. Links e digitação continuam funcionando.']) ?>
<?php endif ?>
<?= UI::privacyNote(['text' => 'Ninguém da família vê este desejo até você revisar, salvar e escolher os grupos.']) ?>

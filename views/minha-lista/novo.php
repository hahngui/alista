<?php
/**
 * Novo desejo (PRD 5.1) em um campo só: cole um ou vários links, escreva o que quer ou junte uma foto.
 * Com link, o servidor importa; sem link, a primeira linha vira o nome e o resto, os detalhes (U04).
 * O destino (perfil) aparece no título e vai no formulário: se outra aba trocar o perfil, nada é gravado
 * antes de a pessoa confirmar (U01). Nada vai para a família antes da revisão.
 * Variáveis: $link, $idem, $aiAvailable, $csrf, $profileId, $destName, $canSwitch, $error, $conflict, $hadFile.
 */
use ALista\UI;

$conflict ??= null;
$error ??= null;
?>
<header class="al-page-head">
  <?= UI::button(['label' => 'Minha lista', 'variant' => 'ghost', 'icon' => 'arrow-left', 'href' => $back('/minha-lista'), 'class' => 'al-back']) ?>
  <p class="al-dest" data-al-dest="<?= (int) $profileId ?>">
    <?= UI::icon('user') ?><span><?= $destName !== null ? 'Na lista de <strong>' . $e($destName) . '</strong>' : 'Na <strong>sua</strong> lista' ?></span>
    <?php if ($canSwitch): ?><a class="al-link" href="/meu-perfil/perfis?volta=/minha-lista/novo">Trocar perfil</a><?php endif ?>
  </p>
  <h1 class="al-page-title"><?= $destName !== null ? 'O que ' . $e($destName) . ' quer ganhar?' : 'O que você quer ganhar?' ?></h1>
</header>

<div class="al-dest-warn" role="alert" hidden data-al-dest-warn>
  <?= UI::alert(['tone' => 'warning', 'title' => 'O perfil mudou em outra aba', 'message' => 'Nada foi salvo. Ao continuar, você vai poder escolher em qual lista guardar.']) ?>
</div>

<?php if ($conflict !== null): ?>
<div id="destino">
  <?= UI::alert(['tone' => 'warning', 'title' => 'O perfil mudou em outra aba. Este desejo ainda não foi salvo.',
      'message' => $conflict['expectedName'] !== null
          ? 'Você começou na lista de ' . $conflict['expectedName'] . ', mas agora o perfil em uso é ' . $conflict['currentName'] . '. Escolha onde guardar.'
          : 'O perfil em que você começou não está mais disponível para você. Confira se quer guardar na lista de ' . $conflict['currentName'] . '.']) ?>
  <?php if ($hadFile): ?><p class="al-help">Se tinha escolhido uma foto, escolha de novo antes de continuar.</p><?php endif ?>
</div>
<?php elseif ($error !== null): ?>
<div id="erros"><?= UI::alert(['tone' => 'error', 'message' => $error]) ?></div>
<?php endif ?>

<form method="post" action="/minha-lista/importar" enctype="multipart/form-data" class="al-quick" id="importar" data-al-quick>
  <input type="hidden" name="_csrf" value="<?= $e($csrf) ?>">
  <input type="hidden" name="_idem" value="<?= $e($idem) ?>">
  <input type="hidden" name="perfil" value="<?= (int) ($conflict['expected'] ?? $profileId) ?>">
  <label class="al-quick__label" for="importar-link">Link da loja ou descrição</label>
  <textarea class="al-input al-quick__input" id="importar-link" name="link" rows="3" maxlength="8000" autocomplete="off" autocapitalize="sentences"
    placeholder="Ex.: https://loja.com.br/produto ou “aula de cerâmica”" aria-describedby="importar-ajuda"<?= $error !== null ? ' aria-invalid="true"' : '' ?>><?= $e($link) ?></textarea>
  <p class="al-help" id="importar-ajuda">Cole ou arraste até 10 links. Sem link, a primeira linha vira o nome e o resto, os detalhes.</p>

  <div class="al-quick__file" data-al-file-preview hidden>
    <img alt="" data-al-file-thumb>
    <span data-al-file-name></span>
    <label class="al-btn al-btn--ghost al-btn--compact" for="importar-foto">Trocar foto</label>
    <button type="button" class="al-btn al-btn--ghost al-btn--compact" data-al-file-clear>Tirar foto</button>
  </div>

  <?php if ($conflict !== null): ?>
    <div class="al-actions al-actions--stack">
      <?php if ($conflict['expectedName'] !== null): ?>
        <?= UI::button(['label' => 'Guardar na lista de ' . $conflict['expectedName'], 'type' => 'submit', 'name' => 'destino', 'value' => (string) $conflict['expected'], 'block' => true]) ?>
      <?php endif ?>
      <?= UI::button(['label' => 'Guardar na lista de ' . $conflict['currentName'], 'type' => 'submit', 'name' => 'destino', 'value' => (string) $profileId, 'variant' => $conflict['expectedName'] !== null ? 'secondary' : 'primary', 'block' => true]) ?>
    </div>
  <?php else: ?>
    <?= UI::button(['label' => 'Continuar', 'type' => 'submit', 'block' => true, 'iconEnd' => 'chevron-right', 'attrs' => ['data-al-busy' => 'Preparando desejo…']]) ?>
  <?php endif ?>
  <p class="al-help al-quick__next">Primeiro você confere. Depois escolhe quem vê.</p>
  <div class="al-quick__alt">
    <span class="al-quick__or">ou</span>
    <span hidden data-al-clip-wrap><?= UI::button(['label' => 'Colar link copiado', 'variant' => 'secondary', 'icon' => 'copy', 'attrs' => ['data-al-paste' => 'importar-link']]) ?></span>
    <label class="al-btn al-btn--secondary al-quick__photo" for="importar-foto"><?= UI::icon('image') ?><span>Juntar uma foto</span></label>
    <input class="al-sr al-file-trigger" id="importar-foto" type="file" name="imagem" accept="image/jpeg,image/png,image/webp" aria-describedby="importar-foto-ajuda">
  </div>
  <p class="al-help" id="importar-foto-ajuda">Foto é opcional: JPG, PNG ou WebP de até 5 MB.</p>
</form>

<p class="al-quick__ideas">Sem ideias? <?= UI::link(['label' => 'Ver sugestões de presente', 'href' => '/minha-lista/inspiracao?volta=/minha-lista/novo']) ?></p>

<?= UI::privacyNote(['text' => 'Ninguém da família vê nada antes de você conferir e salvar. Se a loja não deixar ler, você completa à mão.']) ?>

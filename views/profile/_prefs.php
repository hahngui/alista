<?php
/** Formulários de preferências e tamanhos de um perfil. Variáveis: $pid, $prefs, $csrf, $whose. */
use ALista\UI;
use App\Core\Form;
?>
<section class="al-section" id="preferencias" aria-labelledby="prefs-titulo">
  <h2 id="prefs-titulo">Preferências</h2>
  <?= UI::privacyNote(['text' => 'Visível só para quem participa de um grupo em comum com ' . $whose . '. Tudo é opcional; apague um campo para remover a informação.']) ?>
  <form method="post" action="/meu-perfil/preferencias/<?= (int) $pid ?>" class="al-form">
    <?= Form::csrf($csrf) ?>
    <?= UI::textArea(['label' => 'Gosta de', 'name' => 'likes', 'value' => $prefs['likes'] ?? '', 'maxlength' => 1000, 'rows' => 3, 'optional' => true, 'placeholder' => 'Ex.: livros de ficção, café, plantas']) ?>
    <?= UI::textArea(['label' => 'Prefere evitar', 'name' => 'avoid', 'value' => $prefs['avoid'] ?? '', 'maxlength' => 1000, 'rows' => 3, 'optional' => true, 'placeholder' => 'Ex.: perfumes fortes, lã']) ?>
    <?= UI::textField(['label' => 'Cores', 'name' => 'colors', 'value' => $prefs['colors'] ?? '', 'maxlength' => 300, 'optional' => true, 'placeholder' => 'Ex.: verde, tons terrosos']) ?>
    <?= UI::textArea(['label' => 'Observações', 'name' => 'notes', 'value' => $prefs['notes'] ?? '', 'maxlength' => 1000, 'rows' => 3, 'optional' => true]) ?>
    <?= UI::button(['label' => 'Salvar preferências', 'type' => 'submit', 'variant' => 'secondary', 'attrs' => ['data-al-busy' => 'Salvando…']]) ?>
  </form>
</section>

<section class="al-section" id="tamanhos" aria-labelledby="tamanhos-titulo">
  <h2 id="tamanhos-titulo">Tamanhos</h2>
  <p class="al-section__text">Informe a marca quando o tamanho variar entre marcas. Nada é deduzido do que não foi informado.</p>
  <?php if (($prefs['sizes'] ?? []) !== []): ?>
  <ul class="al-rows">
    <?php foreach ($prefs['sizes'] as $s): ?>
    <li class="al-row">
      <span class="al-row__text"><strong><?= $e($s['item']) ?>: <?= $e($s['size']) ?></strong>
        <?php if ($s['brand'] || $s['note']): ?><small><?= $e(trim(($s['brand'] ?? '') . ($s['brand'] && $s['note'] ? ' · ' : '') . ($s['note'] ?? ''))) ?></small><?php endif ?></span>
      <?= Form::post("/meu-perfil/tamanhos/$pid/{$s['id']}/remover", $csrf, ['label' => 'Remover']) ?>
    </li>
    <?php endforeach ?>
  </ul>
  <?php endif ?>
  <form method="post" action="/meu-perfil/tamanhos/<?= (int) $pid ?>" class="al-form">
    <?= Form::csrf($csrf) ?>
    <div class="al-form__row">
      <?= UI::textField(['label' => 'Peça', 'name' => 'item', 'maxlength' => 60, 'required' => true, 'placeholder' => 'Ex.: camiseta']) ?>
      <?= UI::textField(['label' => 'Tamanho', 'name' => 'size', 'maxlength' => 30, 'required' => true, 'placeholder' => 'Ex.: M, 38']) ?>
    </div>
    <div class="al-form__row">
      <?= UI::textField(['label' => 'Marca', 'name' => 'brand', 'maxlength' => 60, 'optional' => true]) ?>
      <?= UI::textField(['label' => 'Observação', 'name' => 'note', 'maxlength' => 200, 'optional' => true, 'placeholder' => 'Ex.: prefere folgado']) ?>
    </div>
    <?= UI::button(['label' => 'Adicionar tamanho', 'type' => 'submit', 'variant' => 'secondary', 'icon' => 'plus']) ?>
  </form>
</section>

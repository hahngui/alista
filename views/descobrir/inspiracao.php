<?php
/**
 * Ajuda para descobrir desejos (PRD 6.2): fluxo pulável; ideias são conceituais e editáveis.
 * Variáveis: $result (ou null), $examples, $aiAvailable, $forName, $csrf.
 */
use ALista\UI;

$csrfField = '<input type="hidden" name="_csrf" value="' . $e($csrf) . '">';
$typeLabel = ['product' => 'Produto', 'experience' => 'Experiência', 'idea' => 'Ideia aberta'];
$ideas = $result['ideas'] ?? $examples;
?>
<header class="al-page-head">
  <?= UI::button(['label' => 'Minha lista', 'variant' => 'ghost', 'icon' => 'arrow-left', 'href' => $back('/minha-lista'), 'class' => 'al-back']) ?>
</header>
<h1 class="al-page-title">Ideias para <?= $forName ? 'a lista de ' . $e($forName) : 'sua lista' ?></h1>
<p class="al-section__text">Responda o que quiser, pule o resto. As ideias viram rascunhos que você ajusta antes de publicar.</p>

<details class="al-disclosure"<?= $result === null ? ' open' : '' ?>>
  <summary>Contar um pouco <?= $forName ? 'sobre ' . $e($forName) : 'sobre você' ?></summary>
  <form method="post" action="/minha-lista/inspiracao" class="al-form">
    <?= $csrfField ?>
    <?= UI::textField(['label' => 'Hobbies', 'name' => 'hobbies', 'maxlength' => 300, 'optional' => true, 'placeholder' => 'Ex.: cozinhar, correr, jogos de tabuleiro']) ?>
    <?= UI::textField(['label' => 'Algo que precisa trocar', 'name' => 'replace', 'maxlength' => 300, 'optional' => true, 'placeholder' => 'Ex.: mochila velha, fone com defeito']) ?>
    <?= UI::textField(['label' => 'Experiências que gostaria de viver', 'name' => 'experiences', 'maxlength' => 300, 'optional' => true, 'placeholder' => 'Ex.: show, aula de cerâmica, viagem curta']) ?>
    <?= UI::textField(['label' => 'Do que gosta', 'name' => 'likes', 'maxlength' => 300, 'optional' => true, 'placeholder' => 'Ex.: cores neutras, café, plantas']) ?>
    <?= UI::textField(['label' => 'Faixa de valor', 'name' => 'budget', 'maxlength' => 60, 'optional' => true, 'placeholder' => 'Ex.: até R$ 200']) ?>
    <?= UI::button(['label' => $aiAvailable ? 'Sugerir ideias' : 'Ver exemplos', 'type' => 'submit', 'icon' => 'gift', 'attrs' => ['data-al-busy' => 'Pensando…']]) ?>
  </form>
</details>

<section class="al-section" id="ideias">
  <h2><?= $result === null ? 'Exemplos para começar' : (($result['source'] ?? '') === 'ai' ? 'Ideias sugeridas' : 'Exemplos') ?></h2>
  <?php if ($result !== null && ($result['source'] ?? '') !== 'ai'): ?>
    <p class="al-help">As sugestões automáticas não estão disponíveis agora. Estes exemplos ajudam a começar.</p>
  <?php endif ?>
  <ul class="al-rows">
    <?php foreach ($ideas as $i): ?>
    <li class="al-row">
      <div class="al-row__text">
        <strong><?= $e($i['title']) ?></strong>
        <small><?= $e($typeLabel[$i['type']] ?? 'Ideia') ?> · ideia conceitual, sem loja nem preço</small>
        <?php if (!empty($i['why'])): ?><small><?= $e($i['why']) ?></small><?php endif ?>
      </div>
      <form method="post" action="/minha-lista/inspiracao/adicionar" class="al-inline-form">
        <?= $csrfField ?>
        <input type="hidden" name="title" value="<?= $e($i['title']) ?>"><input type="hidden" name="type" value="<?= $e($i['type']) ?>"><input type="hidden" name="why" value="<?= $e($i['why'] ?? '') ?>">
        <?= UI::button(['label' => 'Usar', 'type' => 'submit', 'variant' => 'secondary', 'size' => 'compact', 'icon' => 'plus']) ?>
      </form>
    </li>
    <?php endforeach ?>
  </ul>
</section>

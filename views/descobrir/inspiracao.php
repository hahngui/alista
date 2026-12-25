<?php
/**
 * Ajuda para descobrir desejos (PRD 6.2): fluxo pulável; ideias são conceituais e editáveis.
 * Variáveis: $result (ou null), $examples, $aiAvailable, $forName, $csrf.
 */
use ALista\UI;

$csrfField = '<input type="hidden" name="_csrf" value="' . $e($csrf) . '">';
$typeLabel = ['product' => 'Produto', 'experience' => 'Experiência', 'idea' => 'Ideia aberta'];
$ideas = $result['ideas'] ?? $examples;
// U25: na primeira tela, três exemplos de assuntos diferentes; o resto fica em "Ver mais exemplos".
$first = $ideas; $more = [];
if ($result === null) {
    $first = []; $seen = [];
    foreach ($ideas as $i) {
        if (count($first) < 3 && !isset($seen[$i['why'] ?? ''])) { $first[] = $i; $seen[$i['why'] ?? ''] = true; } else { $more[] = $i; }
    }
}
?>
<header class="al-page-head">
  <?= UI::button(['label' => 'Minha lista', 'variant' => 'ghost', 'icon' => 'arrow-left', 'href' => $back('/minha-lista'), 'class' => 'al-back']) ?>
</header>
<h1 class="al-page-title">Ideias para <?= $forName ? 'a lista de ' . $e($forName) : 'sua lista' ?></h1>
<p class="al-section__text">Escolha uma ideia para começar. Você ajusta tudo antes de alguém ver.</p>



<section class="al-section" id="ideias">
  <h2><?= $result === null ? 'Exemplos para começar' : (($result['source'] ?? '') === 'ai' ? 'Ideias sugeridas' : 'Exemplos') ?></h2>
  <?php if ($result !== null && ($result['source'] ?? '') !== 'ai'): ?>
    <p class="al-help">As sugestões automáticas não estão disponíveis agora. Estes exemplos ajudam a começar.</p>
  <?php endif ?>
  <ul class="al-rows">
    <?php foreach ($first as $i): ?>
    <li class="al-row">
      <div class="al-row__text">
        <strong><?= $e($i['title']) ?></strong>
        <small><?= $e($typeLabel[$i['type']] ?? 'Ideia') ?></small>
        <?php if (!empty($i['why']) && !str_starts_with($i['why'], 'Exemplo de ')): ?><small><?= $e($i['why']) ?></small><?php endif ?>
      </div>
      <form method="post" action="/minha-lista/inspiracao/adicionar" class="al-inline-form">
        <?= $csrfField ?>
        <input type="hidden" name="title" value="<?= $e($i['title']) ?>"><input type="hidden" name="type" value="<?= $e($i['type']) ?>"><input type="hidden" name="why" value="<?= $e($i['why'] ?? '') ?>">
        <?= UI::button(['label' => 'Quero algo assim', 'type' => 'submit', 'variant' => 'secondary', 'size' => 'compact', 'icon' => 'plus', 'attrs' => ['aria-label' => 'Quero algo assim: ' . $i['title']]]) ?>
      </form>
    </li>
    <?php endforeach ?>
  </ul>
  <?php if ($more !== []): ?>
  <details class="al-disclosure">
    <summary>Ver mais exemplos (<?= count($more) ?>)</summary>
    <ul class="al-rows">
    <?php foreach ($more as $i): ?>
    <li class="al-row">
      <div class="al-row__text">
        <strong><?= $e($i['title']) ?></strong>
        <small><?= $e($typeLabel[$i['type']] ?? 'Ideia') ?></small>
        <?php if (!empty($i['why']) && !str_starts_with($i['why'], 'Exemplo de ')): ?><small><?= $e($i['why']) ?></small><?php endif ?>
      </div>
      <form method="post" action="/minha-lista/inspiracao/adicionar" class="al-inline-form">
        <?= $csrfField ?>
        <input type="hidden" name="title" value="<?= $e($i['title']) ?>"><input type="hidden" name="type" value="<?= $e($i['type']) ?>"><input type="hidden" name="why" value="<?= $e($i['why'] ?? '') ?>">
        <?= UI::button(['label' => 'Quero algo assim', 'type' => 'submit', 'variant' => 'secondary', 'size' => 'compact', 'icon' => 'plus', 'attrs' => ['aria-label' => 'Quero algo assim: ' . $i['title']]]) ?>
      </form>
    </li>
    <?php endforeach ?>
    </ul>
  </details>
  <?php endif ?>
  <p class="al-help">São ideias gerais, sem loja nem preço. A loja você põe depois, se quiser.</p>
</section>

<?php // U25: exemplos primeiro; personalizar só quando as respostas mudam o resultado (há serviço de sugestões). ?>
<?php if ($aiAvailable): ?>
<details class="al-disclosure">
  <summary>Personalizar sugestões</summary>
  <p class="al-help">Conte um pouco <?= $forName ? 'sobre ' . $e($forName) : 'sobre você' ?>. Só o que você escrever aqui vai para um serviço externo de sugestões, sem nome nem e-mail.</p>
  <form method="post" action="/minha-lista/inspiracao" class="al-form">
    <?= $csrfField ?>
    <?= UI::textField(['label' => 'Hobbies', 'name' => 'hobbies', 'maxlength' => 300, 'optional' => true, 'placeholder' => 'Ex.: cozinhar, correr, jogos de tabuleiro']) ?>
    <?= UI::textField(['label' => 'Algo que precisa trocar', 'name' => 'replace', 'maxlength' => 300, 'optional' => true, 'placeholder' => 'Ex.: mochila velha, fone com defeito']) ?>
    <?= UI::textField(['label' => 'Experiências que gostaria de viver', 'name' => 'experiences', 'maxlength' => 300, 'optional' => true, 'placeholder' => 'Ex.: show, aula de cerâmica, viagem curta']) ?>
    <?= UI::textField(['label' => 'Do que gosta', 'name' => 'likes', 'maxlength' => 300, 'optional' => true, 'placeholder' => 'Ex.: cores neutras, café, plantas']) ?>
    <?= UI::textField(['label' => 'Faixa de valor', 'name' => 'budget', 'maxlength' => 60, 'optional' => true, 'placeholder' => 'Ex.: até R$ 200']) ?>
    <?= UI::button(['label' => 'Sugerir ideias', 'type' => 'submit', 'icon' => 'gift', 'attrs' => ['data-al-busy' => 'Pensando…']]) ?>
  </form>
</details>
<?php endif ?>
<p class="al-section__text"><?= UI::link(['label' => 'Prefiro escrever o desejo do meu jeito', 'href' => '/minha-lista/novo']) ?></p>

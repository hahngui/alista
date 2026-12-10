<?php use ALista\UI; ?>
<div class="al-landing-wrap">
<?= UI::appHeader([]) ?>
<?= UI::landingHero([
    'cta' => ['label' => 'Entrar', 'href' => '/entrar'],
]) ?>
<section aria-labelledby="como-funciona">
  <h2 id="como-funciona">Como funciona</h2>
  <?= UI::stepCard(['number' => '1', 'title' => 'Adicione um desejo', 'text' => 'Cole um link e revise o cartão preenchido.']) ?>
  <?= UI::stepCard(['number' => '2', 'title' => 'Compartilhe com quem você ama', 'text' => 'Escolha os grupos que podem ver cada desejo.']) ?>
  <?= UI::stepCard(['number' => '3', 'title' => 'A surpresa fica guardada', 'text' => 'Quem presenteia combina a escolha. Você não vê o que já foi escolhido.']) ?>
</section>
</div>

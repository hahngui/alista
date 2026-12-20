<?php
/**
 * Página inicial pública (U19): proposta, entrada e um exemplo fictício de como pedir e presentear funcionam.
 * O exemplo usa dados inventados e não tem botões que pareçam funcionar.
 */
use ALista\UI;
?>
<div class="al-landing-wrap">
<?= UI::appHeader(['homeHref' => '/']) ?>
<section class="al-hero al-hero--demo">
  <div>
    <?= UI::eyebrow('Seu app de desejos e presentes') ?>
    <h1 class="al-hero__title">Peça o que você quer. Guarde a surpresa.</h1>
    <p class="al-hero__text">Cole um link ou escreva uma ideia. Sua família combina os presentes entre si, e você só descobre o que ganhou quando receber.</p>
    <?= UI::button(['label' => 'Entrar ou criar conta', 'href' => '/entrar', 'variant' => 'primary', 'block' => true, 'class' => 'al-hero__cta']) ?>
    <p class="al-hero__note">Com seu e-mail, sem senha.</p>
  </div>
  <figure class="al-demo" aria-label="Exemplo ilustrativo com dados inventados">
    <div class="al-demo__panel">
      <p class="al-demo__label">Na sua lista</p>
      <div class="al-demo__card">
        <span class="al-demo__icon"><?= UI::icon('gift') ?></span>
        <span><strong>Aula de cerâmica</strong><small>Para duas pessoas · Família Oliveira</small></span>
      </div>
    </div>
    <div class="al-demo__panel">
      <p class="al-demo__label">Para quem vai presentear</p>
      <div class="al-demo__card">
        <span class="al-demo__icon"><?= UI::icon('gift') ?></span>
        <span><strong>Aula de cerâmica</strong><small class="al-demo__chosen"><?= UI::icon('check') ?>Já foi escolhido</small></span>
      </div>
      <p class="al-demo__caption">A família vê que alguém já escolheu. Você não.</p>
    </div>
    <figcaption class="al-sr">Exemplo inventado: o mesmo desejo na lista de quem pede e na tela de quem presenteia.</figcaption>
  </figure>
</section>
<section aria-labelledby="como-funciona">
  <h2 id="como-funciona">Como funciona</h2>
  <div class="al-steps">
  <?= UI::stepCard(['number' => '1', 'title' => 'Adicione um desejo', 'text' => 'Cole um link ou escreva com suas palavras e confira o cartão.']) ?>
  <?= UI::stepCard(['number' => '2', 'title' => 'Escolha quem vê', 'text' => 'Seus grupos da família veem o que você salvar.']) ?>
  <?= UI::stepCard(['number' => '3', 'title' => 'A surpresa fica guardada', 'text' => 'Quem presenteia combina a escolha. Você não vê o que já foi escolhido.']) ?>
  </div>
</section>
<footer class="al-landing-foot"><a href="/ajuda">Ajuda: como A Lista funciona</a></footer>
</div>

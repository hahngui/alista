<?php use ALista\UI; use App\Core\Form; ?>
<header class="al-profile-head">
  <?= UI::avatar(['name' => $profile['display_name'], 'decorative' => true, 'size' => 'lg']) ?>
  <div>
    <h1 class="al-page-title" data-al-about-name><?= $e($profile['display_name']) ?></h1>
    <p class="al-section__text" data-al-about-birthday><?= ($b = Form::birthday($profile['birth_day'], $profile['birth_month'])) ? 'Aniversário: ' . $e($b) : 'Conte seu aniversário logo abaixo' ?></p>
  </div>
</header>

<?php $nameLabel = 'Como a família te chama'; $whose = 'você'; require __DIR__ . '/_about.php'; ?>

<?php // U21: atalhos separados por assunto. ?>
<section class="al-section" aria-labelledby="listas-datas">
  <h2 id="listas-datas">Listas e datas</h2>
  <?= UI::groupRow(['name' => 'Perfis que você organiza', 'icon' => 'users-round', 'meta' => 'Listas de quem não usa o app, como crianças', 'href' => '/meu-perfil/perfis']) ?>
  <?= UI::groupRow(['name' => 'Datas e lembretes', 'icon' => 'calendar', 'meta' => 'Aniversários, ocasiões e quando avisar', 'href' => '/ocasioes']) ?>
  <?= UI::groupRow(['name' => 'Perguntas', 'icon' => 'message-circle-question', 'meta' => 'Perguntas da família, sem saber quem perguntou', 'href' => '/perguntas']) ?>
  <?= UI::groupRow(['name' => 'Preços acompanhados', 'icon' => 'trending-down', 'meta' => 'Aviso quando um preço cair', 'href' => '/precos']) ?>
</section>

<section class="al-section" aria-labelledby="avisos-conexoes">
  <h2 id="avisos-conexoes">Avisos e conexões</h2>
  <?= UI::groupRow(['name' => 'Preferências de avisos', 'icon' => 'bell', 'meta' => 'Escolha o que chega por e-mail e no celular', 'href' => '/avisos/preferencias?volta=/meu-perfil']) ?>
  <?= UI::groupRow(['name' => 'Ajuda', 'icon' => 'message-circle-question', 'meta' => 'Respostas curtas sobre como A Lista funciona', 'href' => '/ajuda']) ?>
  <?= UI::groupRow(['name' => 'ChatGPT e Claude', 'icon' => 'message-circle', 'meta' => 'Use sua lista conversando com um assistente', 'href' => '/meu-perfil/assistentes']) ?>
</section>

<details class="al-more-details al-more-details--section" id="conta">
  <summary>Conta e segurança</summary>
  <?= UI::groupRow(['name' => 'E-mail de acesso', 'icon' => 'mail', 'meta' => $email, 'href' => '/meu-perfil/email']) ?>
  <?= UI::groupRow(['name' => 'Aparelhos conectados', 'icon' => 'settings', 'meta' => 'Veja e desconecte aparelhos', 'href' => '/meu-perfil/sessoes']) ?>
  <?= UI::groupRow(['name' => 'Baixar meus dados', 'icon' => 'list', 'meta' => 'Arquivo com seus perfis, desejos e preferências', 'href' => '/meu-perfil/exportar']) ?>
  <?= UI::groupRow(['name' => 'Excluir conta', 'icon' => 'trash-2', 'meta' => 'Veja o que acontece antes de confirmar', 'href' => '/meu-perfil/excluir']) ?>
</details>

<form method="post" action="/sair" class="al-form al-logout">
  <?= Form::csrf($csrf) ?>
  <?= UI::button(['label' => 'Sair deste aparelho', 'type' => 'submit', 'variant' => 'secondary', 'icon' => 'log-out']) ?>
</form>

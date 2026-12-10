<?php use ALista\UI; use App\Core\Form; ?>
<header class="al-profile-head">
  <?= UI::avatar(['name' => $profile['display_name'], 'decorative' => true, 'size' => 'lg']) ?>
  <div>
    <h1 class="al-page-title"><?= $e($profile['display_name']) ?></h1>
    <p class="al-section__text"><?= ($b = Form::birthday($profile['birth_day'], $profile['birth_month'])) ? 'Aniversário: ' . $e($b) : 'Aniversário não informado' ?></p>
  </div>
</header>

<details class="al-more-details al-more-details--section" id="dados">
  <summary>Mudar nome ou aniversário</summary>
  <?php $action = '/meu-perfil'; $nameLabel = 'Como a família te chama'; require __DIR__ . '/_basics.php'; ?>
</details>

<details class="al-more-details al-more-details--section" id="gostos">
  <summary>Seus gostos e tamanhos</summary>
  <p class="al-section__text">Ajuda a família a acertar no presente.</p>
  <?php $pid = $profile['id']; $whose = 'você'; require __DIR__ . '/_prefs.php'; ?>
</details>

<section class="al-section" aria-labelledby="atalhos">
  <h2 id="atalhos" class="al-sr">Mais</h2>
  <?= UI::groupRow(['name' => 'Datas e lembretes', 'icon' => 'calendar', 'meta' => 'Aniversários, ocasiões e quando avisar', 'href' => '/ocasioes']) ?>
  <?= UI::groupRow(['name' => 'Perguntas', 'icon' => 'message-circle-question', 'meta' => 'Perguntas da família, sem saber quem perguntou', 'href' => '/perguntas']) ?>
  <?= UI::groupRow(['name' => 'Perfis que você organiza', 'icon' => 'users-round', 'meta' => 'Listas de quem não usa o app, como crianças', 'href' => '/meu-perfil/perfis']) ?>
  <?= UI::groupRow(['name' => 'Preços acompanhados', 'icon' => 'trending-down', 'meta' => 'Aviso quando um preço cair', 'href' => '/precos']) ?>
  <?= UI::groupRow(['name' => 'Avisos', 'icon' => 'bell', 'meta' => 'Escolha o que chega por e-mail e no celular', 'href' => '/avisos/preferencias?volta=/meu-perfil']) ?>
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

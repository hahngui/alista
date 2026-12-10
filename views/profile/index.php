<?php use ALista\UI; use App\Core\Form; ?>
<h1 class="al-page-title">Meu perfil</h1>

<section class="al-section" aria-labelledby="dados">
  <h2 id="dados">Seus dados</h2>
  <?php $action = '/meu-perfil'; $nameLabel = 'Nome de exibição'; require __DIR__ . '/_basics.php'; ?>
</section>

<?php $pid = $profile['id']; $whose = 'você'; require __DIR__ . '/_prefs.php'; ?>

<section class="al-section" aria-labelledby="conta">
  <h2 id="conta">Conta</h2>
  <?= UI::groupRow(['name' => 'Preços acompanhados', 'meta' => 'Avisos de queda de preço, só para você', 'href' => '/precos']) ?>
  <?= UI::groupRow(['name' => 'Datas e lembretes', 'meta' => 'Aniversários, ocasiões e horário dos avisos', 'href' => '/ocasioes']) ?>
  <?= UI::groupRow(['name' => 'Perguntas', 'meta' => 'Responda e veja respostas sem identificar ninguém', 'href' => '/perguntas']) ?>
  <?= UI::groupRow(['name' => 'Perfis que você organiza', 'meta' => 'Crie e gerencie perfis administrados', 'href' => '/meu-perfil/perfis']) ?>
  <?= UI::groupRow(['name' => 'E-mail de acesso', 'meta' => $email, 'href' => '/meu-perfil/email']) ?>
  <?= UI::groupRow(['name' => 'Aparelhos conectados', 'meta' => 'Veja e desconecte sessões', 'href' => '/meu-perfil/sessoes']) ?>
  <?= UI::groupRow(['name' => 'Baixar meus dados', 'meta' => 'Arquivo com seus perfis, desejos e preferências', 'href' => '/meu-perfil/exportar']) ?>
  <?= UI::groupRow(['name' => 'Excluir conta', 'meta' => 'Veja o que acontece antes de confirmar', 'href' => '/meu-perfil/excluir']) ?>
  <form method="post" action="/sair" class="al-form">
    <?= Form::csrf($csrf) ?>
    <?= UI::button(['label' => 'Sair deste aparelho', 'type' => 'submit', 'variant' => 'secondary', 'icon' => 'log-out']) ?>
  </form>
</section>

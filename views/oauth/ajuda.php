<?php
/** Como conectar o ChatGPT ou o Claude. Variáveis: $mcpUrl, $public (sem login: traz o próprio topo). */
use ALista\UI;
?>
<?php if ($public): ?>
<div class="al-landing-wrap al-help-page">
<?= UI::appHeader(['homeHref' => '/']) ?>
<?php else: ?>
<header class="al-page-head al-page-head--back">
  <?= UI::button(['label' => $backLabel('Assistentes conectados'), 'variant' => 'ghost', 'icon' => 'arrow-left', 'href' => $back('/meu-perfil/assistentes'), 'class' => 'al-back']) ?>
</header>
<?php endif ?>
<h1 class="al-page-title">Usar A Lista no ChatGPT ou no Claude</h1>
<p class="al-section__text">Depois de conectar, é só pedir: "o que a minha mãe quer de Natal?", "adiciona este link na minha lista", "reserva o livro para o meu primo".
O assistente pede para você entrar em A Lista uma vez e confirmar.</p>

<section class="al-section" aria-labelledby="endereco">
  <h2 id="endereco" class="al-sr">Endereço de A Lista</h2>
  <?= UI::shareLink(['id' => 'mcp-url', 'url' => $mcpUrl, 'label' => 'Endereço para colar', 'copiedMessage' => 'Endereço copiado.']) ?>
</section>

<section class="al-section" aria-labelledby="chatgpt">
  <h2 id="chatgpt">No ChatGPT</h2>
  <ul class="al-rows">
    <li class="al-row"><span class="al-row__text"><strong>1. Abra Configurações, Aplicativos</strong><small>Em alguns planos aparece como Conectores. Pode ser preciso ligar o modo desenvolvedor em Configurações avançadas.</small></span></li>
    <li class="al-row"><span class="al-row__text"><strong>2. Crie um aplicativo</strong><small>Nome: A Lista. Endereço: o de cima. Autenticação: OAuth.</small></span></li>
    <li class="al-row"><span class="al-row__text"><strong>3. Entre e toque em Permitir</strong><small>Use o mesmo e-mail de A Lista.</small></span></li>
  </ul>
</section>

<section class="al-section" aria-labelledby="claude">
  <h2 id="claude">No Claude</h2>
  <ul class="al-rows">
    <li class="al-row"><span class="al-row__text"><strong>1. Abra Configurações, Conectores</strong><small>Toque em Adicionar conector personalizado.</small></span></li>
    <li class="al-row"><span class="al-row__text"><strong>2. Cole o endereço de cima</strong><small>Nome: A Lista.</small></span></li>
    <li class="al-row"><span class="al-row__text"><strong>3. Entre e toque em Permitir</strong><small>Use o mesmo e-mail de A Lista.</small></span></li>
  </ul>
</section>

<?= UI::alert(['tone' => 'success', 'title' => 'A surpresa continua', 'message' => 'Nem o assistente fica sabendo o que reservaram para você.']) ?>
<?php if ($public): ?></div><?php endif ?>

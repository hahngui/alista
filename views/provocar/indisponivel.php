<?php
/** Link de desejo ou de lista que não vale mais. Variáveis: $title, $list. */
use ALista\UI;
?>
<div class="al-auth">
  <a class="al-auth__home" href="/" aria-label="A Lista, ir para o início"><?= UI::logo(['layout' => 'horizontal', 'label' => null]) ?></a>
  <h1 class="al-auth__title"><?= $e($title) ?></h1>
  <p class="al-auth__text"><?= $list ? 'Pode ser que a pessoa não tenha desejos compartilhados agora.' : 'Pode ser que já tenha sido recebido ou que a pessoa tenha tirado da lista.' ?> Peça um link novo para quem mandou.</p>
  <?= UI::button(['label' => 'Ir para A Lista', 'href' => '/', 'variant' => 'secondary']) ?>
</div>

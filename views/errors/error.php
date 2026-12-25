<?php
/**
 * Página de erro: diz o que houve e sempre oferece um próximo passo.
 * Variáveis: $title, $message, $from (tela de onde a pessoa veio), $retry (mesmo endereço, em falha nossa), $ref (referência do log).
 */
use ALista\UI;

$next = !empty($retry) ? ['label' => 'Tentar de novo', 'href' => $retry]
    : (!empty($from) ? ['label' => 'Voltar para a tela anterior', 'href' => $from, 'icon' => 'arrow-left'] : null);
?>
<div class="al-auth">
  <a class="al-auth__home" href="/" aria-label="A Lista, ir para o início"><?= UI::logo(['layout' => 'horizontal', 'label' => null]) ?></a>
  <h1 class="al-auth__title"><?= $e($title ?? 'Algo deu errado') ?></h1>
  <p class="al-auth__text"><?= $e($message ?? '') ?></p>
  <?php if ($next !== null): ?><?= UI::button($next + ['block' => true]) ?><?php endif ?>
  <?= UI::button(['label' => 'Ir para o início', 'href' => '/', 'variant' => $next !== null ? 'secondary' : 'primary', 'block' => true]) ?>
  <?php if (!empty($ref)): ?><p class="al-auth__text al-tease__small">Se continuar acontecendo, avise quem cuida de A Lista e informe o código <strong><?= $e($ref) ?></strong>.</p><?php endif ?>
</div>

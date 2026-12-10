<?php use ALista\UI; ?>
<div class="al-landing-wrap">
<?= UI::appHeader([]) ?>
<?= UI::emptyState([
    'title' => $title ?? 'Algo deu errado',
    'text' => $message ?? '',
    'action' => ['label' => 'Voltar ao início', 'href' => '/'],
]) ?>
</div>

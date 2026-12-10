<?php
/**
 * Layout das áreas autenticadas: cabeçalho, conteúdo e as cinco áreas do PRD 4.1.
 * Variáveis: $content, $title, $area (chave em App\Core\Nav), $user (nome de exibição),
 * $actingAs (nome do perfil em nome de quem a pessoa atua, PRD 4.1), $csrf.
 */
use ALista\UI;
use App\Core\Nav;
?>
<!doctype html>
<html lang="pt-BR" data-theme="light">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<meta name="csrf-token" content="<?= $e($csrf ?? '') ?>">
<meta name="robots" content="noindex, nofollow">
<title><?= $e(($title ?? '') !== '' ? $title . ' · A Lista' : 'A Lista') ?></title>
<?= UI::head() ?>
<link rel="stylesheet" href="/app.css">
<script src="/app.js" defer></script>
<script src="/desejos.js" defer></script>
</head>
<body class="al-root al-page">
<a class="al-sr al-skip" href="#conteudo">Pular para o conteúdo</a>
<div class="al-screen">
<?= UI::appHeader(['user' => $user ?? null, 'end' => isset($user) ? UI::avatar(['name' => $user]) : '']) ?>
<main id="conteudo" class="al-screen__content">
<?php if (!empty($actingAs)): ?>
<?= UI::actingAs(['name' => $actingAs, 'kind' => 'managed', 'switchHref' => '/meu-perfil/perfis', 'class' => 'al-acting-bar']) ?>
<?php endif ?>
<?= $content ?>
</main>
<?= UI::bottomNav(['items' => Nav::items($area ?? null)]) ?>
</div>
<?= UI::toastRegion(['items' => !empty($flash) ? [$flash] : []]) ?>
</body>
</html>

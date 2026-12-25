<?php
/**
 * Layout das áreas autenticadas: cabeçalho, conteúdo e as cinco áreas do PRD 4.1.
 * Variáveis: $content, $title, $area (chave em App\Core\Nav), $user (nome de exibição),
 * $actingAs (nome do perfil em nome de quem a pessoa atua, PRD 4.1), $unread (avisos não lidos), $csrf.
 */
use ALista\UI;
use App\Core\Assets;
use App\Core\Nav;
?>
<!doctype html>
<html lang="pt-BR" data-theme="light">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">
<meta name="csrf-token" content="<?= $e($csrf ?? '') ?>">
<meta name="robots" content="noindex, nofollow">
<title><?= $e(($title ?? '') !== '' ? $title . ' · A Lista' : 'A Lista') ?></title>
<?= UI::head() ?>
<link rel="manifest" href="/manifest.webmanifest">
<link rel="stylesheet" href="<?= $e(Assets::url('/app.css')) ?>">
<script src="<?= $e(Assets::url('/app.js')) ?>" defer></script>
<script src="<?= $e(Assets::url('/desejos.js')) ?>" defer></script>
</head>
<body class="al-root al-page">
<a class="al-sr al-skip" href="#conteudo">Pular para o conteúdo</a>
<div class="al-screen">
<?php
$bell = '<a class="al-iconbtn al-bell" href="/avisos" aria-label="' . $e(!empty($unread) ? 'Avisos, ' . $unread . ((int) $unread === 1 ? ' aviso não lido' : ' avisos não lidos') : 'Avisos') . '">' . UI::icon('bell')
    . (!empty($unread) ? '<span class="al-bell__count" aria-hidden="true">' . ($unread > 9 ? '9+' : (int) $unread) . '</span>' : '') . '</a>';
?>
<?= UI::appHeader(['user' => $user ?? null, 'end' => isset($user) ? '<div class="al-header-end">' . $bell . '<a href="/meu-perfil" aria-label="Meu perfil">' . UI::avatar(['name' => $user, 'decorative' => true]) . '</a></div>' : '']) ?>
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

<?php
/** Layout das páginas públicas (entrada, convite, ajuda, erros). @var string $content */
use ALista\UI;
use App\Core\Assets;
?>
<!doctype html>
<html lang="pt-BR" data-theme="light">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">
<title><?= $e(str_contains($title ?? 'A Lista', 'A Lista') ? ($title ?? 'A Lista') : $title . ' · A Lista') ?></title>
<meta name="description" content="Seu app de desejos e presentes.">
<?php if (!empty($og)): ?>
<meta property="og:type" content="website">
<meta property="og:site_name" content="A Lista">
<meta property="og:locale" content="pt_BR">
<meta property="og:title" content="<?= $e($og['title']) ?>">
<meta property="og:description" content="<?= $e($og['description']) ?>">
<meta property="og:image" content="<?= $e($og['image']) ?>">
<meta property="og:url" content="<?= $e($og['url']) ?>">
<meta name="twitter:card" content="summary_large_image">
<?php endif ?>
<?php if (!empty($noindex)): ?><meta name="robots" content="noindex, nofollow"><?php endif ?>
<?= UI::head() ?>
<link rel="manifest" href="/manifest.webmanifest">
<link rel="stylesheet" href="<?= $e(Assets::url('/app.css')) ?>">
<script src="<?= $e(Assets::url('/app.js')) ?>" defer></script>
</head>
<body class="al-root al-page">
<main id="conteudo">
<?= $content ?>
</main>
<?= UI::toastRegion(['items' => !empty($flash) ? [$flash] : []]) ?>
</body>
</html>

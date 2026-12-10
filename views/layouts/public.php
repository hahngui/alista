<?php
/** Layout das páginas públicas (entrada, convite, ajuda, erros). @var string $content */
use ALista\UI;
?>
<!doctype html>
<html lang="pt-BR" data-theme="light">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title><?= $e($title ?? 'A Lista') ?></title>
<meta name="description" content="Seu app de desejos e presentes.">
<?= UI::head() ?>
<link rel="stylesheet" href="/app.css">
</head>
<body class="al-root al-page">
<main id="conteudo">
<?= $content ?>
</main>
<?= UI::toastRegion() ?>
</body>
</html>

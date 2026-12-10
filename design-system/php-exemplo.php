<?php

declare(strict_types=1);

/*
 * A Lista — página de exemplo com a biblioteca de componentes.
 * Mostra a lista de uma pessoa do ponto de vista de quem presenteia, com reserva confirmada por diálogo.
 * Dados fictícios. Em produção, o papel (owner/giver) e os estados vêm do backend já filtrados.
 */

require __DIR__ . '/ALista.php';

use ALista\UI;
use ALista\Mask;

UI::configure(['base' => '/alista']);

$papel = ($_GET['ver'] ?? 'giver') === 'owner' ? 'owner' : 'giver';
$aviso = null;

if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST' && $papel === 'giver' && isset($_POST['reservar'])) {
    // Aqui: validar sessão, CSRF e permissão; gravar a reserva; redirecionar (PRG).
    $aviso = ['message' => 'Reservado. Só você sabe que vai dar esse presente.', 'tone' => 'success'];
}

$desejos = [
    ['id' => '101', 'title' => 'Fone de ouvido', 'description' => 'Sem fio · cor neutra · até ' . Mask::apply('moeda', 450), 'thumb' => 'produto-fone', 'state' => 'free'],
    ['id' => '102', 'title' => 'Livro', 'description' => 'Romance ou ficção', 'thumb' => 'produto-livro', 'state' => 'chosen'],
    ['id' => '103', 'title' => 'Caneca', 'description' => 'Cerâmica artesanal', 'thumb' => 'produto-caneca', 'state' => 'free'],
];

// Cada "Vou dar esse!" abre o diálogo de confirmação do item. Para o dono, nem estados nem diálogos saem do servidor.
$itens = array_map(static fn (array $d): array => $d + [
    'reserveAttrs' => ['data-al-dialog-open' => 'reservar-' . $d['id']],
], $desejos);

$dialogos = '';
foreach ($papel === 'giver' ? $desejos : [] as $d) {
    if ($d['state'] !== 'free') {
        continue;
    }
    $dialogos .= UI::dialog([
        'id' => 'reservar-' . $d['id'],
        'title' => 'Vou dar esse!',
        'text' => $d['title'] . ' fica reservado por você. Marina não vai saber, e os outros familiares veem “Já foi escolhido”.',
        'confirm' => ['label' => 'Confirmar reserva'],
        'cancelLabel' => 'Agora não',
        'action' => '?ver=giver',
        'hidden' => '<input type="hidden" name="reservar" value="' . UI::e($d['id']) . '">',
    ]);
}

$conteudo = $papel === 'owner'
    ? UI::wishList(['role' => 'owner', 'items' => array_map(static fn (array $d): array => array_diff_key($d, ['state' => true]), $desejos)]) . '<div style="margin-top:16px">' . UI::button(['label' => 'Novo desejo', 'icon' => 'plus', 'block' => true, 'href' => '#novo']) . '</div>'
    : UI::wishList(['role' => 'giver', 'items' => $itens]) . '<div style="margin-top:16px">' . UI::privacyNote(['text' => 'As escolhas não aparecem para Marina.']) . '</div>';
?>
<!doctype html>
<html lang="pt-BR" data-theme="light">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title><?= $papel === 'owner' ? 'Minha lista' : 'Lista da Marina' ?> · A Lista</title>
<?= UI::head() ?>
</head>
<body class="al-root" style="margin:0;background:var(--background)">
<main style="max-width:420px;margin:24px auto;padding:0 16px">
<?= UI::screen([
    'title' => $papel === 'owner' ? 'Minha lista' : 'Lista da Marina',
    'description' => $papel === 'owner' ? 'Meus desejos e ideias de presente.' : 'Ideias de presente para ela.',
    'content' => $conteudo,
]) ?>
</main>
<?= $dialogos ?>
<?= UI::toastRegion(['items' => $aviso ? [$aviso] : []]) ?>
</body>
</html>

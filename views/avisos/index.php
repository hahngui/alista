<?php
/** Central de avisos (PRD 15.2). Variáveis: $notices, $more, $pageNo, $csrf. */
use ALista\UI;

$cat = ['group' => 'invite', 'reservation' => 'reminder', 'collective' => 'collective', 'exchange' => 'secret', 'question' => 'question', 'occasion' => 'occasion', 'price' => 'price', 'account' => 'system', 'security' => 'system', 'system' => 'system'];
$when = static function (string $d): string {
    $t = strtotime($d . ' UTC');
    $diff = time() - $t;
    $hours = intdiv($diff, 3600);
    return match (true) {
        $diff < 3600 => 'agora há pouco',
        date('Y-m-d', $t) === date('Y-m-d') => 'há ' . $hours . ($hours === 1 ? ' hora' : ' horas'),
        date('Y-m-d', $t) === date('Y-m-d', strtotime('-1 day')) => 'ontem',
        date('Y', $t) !== date('Y') => date('d/m/Y', $t),
        default => date('d/m', $t),
    };
};
$items = array_map(static fn ($n) => [
    'category' => $cat[$n['category']] ?? 'system', 'title' => $n['title'], 'text' => $n['body'], 'time' => $when((string) $n['created_at']),
    'unread' => $n['read_at'] === null, 'href' => '/avisos/' . (int) $n['id'],
], $notices);
$hasUnread = array_filter($notices, static fn ($n) => $n['read_at'] === null) !== [];
?>
<header class="al-page-head">
  <h1 class="al-page-title">Avisos</h1>
  <?= UI::button(['label' => 'Preferências', 'variant' => 'ghost', 'size' => 'compact', 'icon' => 'settings', 'href' => '/avisos/preferencias']) ?>
</header>
<?php if ($hasUnread): ?>
<div class="al-actions">
  <form method="post" action="/avisos/lidos" class="al-inline-form"><input type="hidden" name="_csrf" value="<?= $e($csrf) ?>"><?= UI::button(['label' => 'Marcar tudo como lido', 'type' => 'submit', 'variant' => 'ghost', 'size' => 'compact', 'icon' => 'check']) ?></form>
</div>
<?php endif ?>
<?= UI::noticeList(['items' => $items]) ?>
<?php if ($more || $pageNo > 1): ?>
<nav class="al-actions" aria-label="Páginas">
  <?php if ($pageNo > 1): ?><?= UI::link(['label' => 'Mais recentes', 'href' => '/avisos?pagina=' . ($pageNo - 1)]) ?><?php endif ?>
  <?php if ($more): ?><?= UI::link(['label' => 'Mais antigos', 'href' => '/avisos?pagina=' . ($pageNo + 1)]) ?><?php endif ?>
</nav>
<?php endif ?>

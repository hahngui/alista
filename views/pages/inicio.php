<?php use ALista\UI; ?>
<h1 class="al-page-title">Olá, <?= $e($user) ?></h1>
<?php if ($welcome): ?>
<?= UI::alert(['tone' => 'success', 'title' => 'Conta criada', 'message' => 'Agora é só adicionar o que você quer ganhar e chamar a família.']) ?>
<?php endif ?>

<?php foreach ($pending as $g): ?>
<?= UI::alert(['title' => 'Aguardando aprovação', 'message' => 'Seu pedido para entrar em ' . $g['name'] . ' foi enviado. Enquanto espera, você já pode montar sua lista.']) ?>
<?php endforeach ?>

<?php if (!empty($lastDraft)): ?>
<a class="al-home-resume" href="/desejos/<?= (int) $lastDraft['id'] ?>/editar?volta=/inicio">
  <?= UI::icon('pencil') ?><span><small>Continuar de onde parou</small><strong><?= $e($lastDraft['title'] === 'Novo desejo' ? 'Rascunho sem nome' : $lastDraft['title']) ?></strong></span><?= UI::icon('chevron-right') ?>
</a>
<?php endif ?>

<div class="al-home-actions">
  <a class="al-home-action al-home-action--primary" href="/minha-lista/novo">
    <?= UI::icon('plus') ?><span><strong>Pedir um presente</strong><small>Cole um link ou escreva o que você quer</small></span>
  </a>
  <?php if ($approved === []): ?>
  <a class="al-home-action" href="/familia/grupos/novo">
    <?= UI::icon('users') ?><span><strong>Chamar a família</strong><small>Crie um grupo e mande o convite</small></span>
  </a>
  <?php else: ?>
  <a class="al-home-action" href="/vou-presentear">
    <?= UI::icon('gift') ?><span><strong>Presentes que vou dar</strong><small>O que você já escolheu para alguém</small></span>
  </a>
  <?php endif ?>
</div>

<?php if ($people !== []): ?>
<section class="al-section" aria-labelledby="familia">
  <h2 id="familia">Listas da família</h2>
  <?php $allPeople = $people; $people = array_slice($people, 0, 6); $volta = '/inicio'; require __DIR__ . '/../partials/pessoas.php'; ?>
  <?php if (count($allPeople) > 6): ?><?= UI::link(['label' => 'Ver toda a família (' . count($allPeople) . ')', 'href' => '/familia']) ?><?php endif ?>
</section>
<?php elseif ($approved !== []): ?>
<section class="al-section" aria-labelledby="familia">
  <h2 id="familia">Listas da família</h2>
  <p class="al-section__text">Ainda não tem mais ninguém no grupo. Mande o convite para a família.</p>
  <?= UI::button(['label' => 'Convidar a família', 'href' => '/familia/grupos/' . (int) $approved[0]['id'] . '#convidar', 'variant' => 'secondary', 'icon' => 'message-circle']) ?>
</section>
<?php endif ?>

<?php if ($approved !== []): ?>
<section class="al-section" aria-labelledby="datas">
  <h2 id="datas">Próximas datas</h2>
  <?php if (empty($upcoming)): ?>
    <p class="al-section__text">Nada nos próximos dois meses.</p>
  <?php else: ?>
  <ul class="al-rows">
    <?php foreach ($upcoming as $i): ?>
    <li class="al-row">
      <a class="al-row__main al-row__link" href="<?= $e($i['href']) ?>"><?= UI::icon($i['kind'] === 'birthday' ? 'gift' : 'calendar', ['size' => 24]) ?>
        <span class="al-row__text"><strong><?= $e($i['title']) ?></strong><small><?= $e(ucfirst(\App\Services\OccasionService::whenText($i['days'], $i['date']))) ?></small></span>
      </a>
    </li>
    <?php endforeach ?>
  </ul>
  <?php endif ?>
  <?= UI::link(['label' => 'Ver todas as datas', 'href' => '/ocasioes?volta=/inicio']) ?>
</section>
<?php endif ?>

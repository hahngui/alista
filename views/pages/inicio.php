<?php use ALista\UI; ?>
<h1 class="al-page-title">Olá, <?= $e($user) ?></h1>
<?php if ($welcome): ?>
<?= UI::alert(['tone' => 'success', 'title' => 'Conta criada', 'message' => 'Sua família vê o que ainda está disponível. Você continua vendo sua lista normalmente.']) ?>
<?php endif ?>

<?php foreach ($pending as $g): ?>
<?= UI::alert(['title' => 'Aguardando aprovação', 'message' => 'Seu pedido para entrar em ' . $g['name'] . ' foi enviado. Um administrador do grupo precisa aprovar.']) ?>
<?php endforeach ?>

<?php if ($approved === []): ?>
<section class="al-section" aria-labelledby="comecar">
  <h2 id="comecar">Por onde começar</h2>
  <p class="al-section__text">Crie um grupo para sua família ou comece organizando seus desejos. Eles ficam privados até você escolher com quem compartilhar.</p>
  <div class="al-actions">
    <?= UI::button(['label' => 'Criar um grupo', 'href' => '/familia/grupos/novo', 'icon' => 'users']) ?>
    <?= UI::button(['label' => 'Organizar meus desejos', 'href' => '/minha-lista', 'variant' => 'secondary', 'icon' => 'list']) ?>
  </div>
</section>
<?php else: ?>
<section class="al-section" aria-labelledby="atalhos">
  <h2 id="atalhos">Atalhos</h2>
  <div class="al-actions">
    <?= UI::button(['label' => 'Adicionar meus desejos', 'href' => '/minha-lista', 'icon' => 'plus']) ?>
    <?= UI::button(['label' => 'Ver a família', 'href' => '/familia', 'variant' => 'secondary', 'icon' => 'users']) ?>
  </div>
</section>
<section class="al-section" aria-labelledby="datas">
  <h2 id="datas">Próximas datas</h2>
  <?php if (empty($upcoming)): ?>
    <p class="al-section__text">Nada nos próximos dois meses.</p>
  <?php else: ?>
  <ul class="al-rows">
    <?php foreach ($upcoming as $i): ?>
    <li class="al-row">
      <div class="al-row__main"><?= UI::icon($i['kind'] === 'birthday' ? 'gift' : 'calendar', ['size' => 20]) ?>
        <div class="al-row__text"><a href="<?= $e($i['href']) ?>"><strong><?= $e($i['title']) ?></strong></a><small><?= $e(ucfirst(\App\Services\OccasionService::whenText($i['days'], $i['date']))) ?></small></div>
      </div>
    </li>
    <?php endforeach ?>
  </ul>
  <?php endif ?>
  <?= UI::link(['label' => 'Datas e lembretes', 'href' => '/ocasioes']) ?>
</section>
<section class="al-section" aria-labelledby="grupos">
  <h2 id="grupos">Seus grupos</h2>
  <?php foreach ($approved as $g): ?>
  <?= UI::groupRow(['name' => $g['name'], 'href' => '/familia/grupos/' . $g['id'], 'meta' => $g['members'] . ((int) $g['members'] === 1 ? ' pessoa' : ' pessoas') . ((int) $g['pending'] > 0 ? ' · ' . $g['pending'] . ' pedido(s) de entrada' : '')]) ?>
  <?php endforeach ?>
</section>
<?php endif ?>

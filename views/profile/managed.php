<?php use ALista\UI; use App\Core\Form; ?>
<header class="al-page-head al-page-head--back">
  <?= UI::button(['label' => 'Perfis', 'variant' => 'ghost', 'icon' => 'arrow-left', 'href' => $back('/meu-perfil/perfis'), 'class' => 'al-back']) ?>
  <h1 class="al-page-title" data-al-about-name><?= $e($profile['display_name']) ?></h1>
</header>
<p class="al-section__text">Quem cuida desta lista: <?= $e(implode(', ', array_column($managers, 'display_name'))) ?>.</p>
<div class="al-actions">
  <?= Form::post('/meu-perfil/perfis/atuar', $csrf, ['label' => 'Abrir a lista de ' . $profile['display_name'], 'variant' => 'primary', 'size' => 'md', 'icon' => 'list'], ['profile_id' => $profile['id'], 'volta' => '/minha-lista']) ?>
</div>

<?php $nameLabel = 'Nome'; $whose = $profile['display_name']; require __DIR__ . '/_about.php'; ?>

<section class="al-section" id="grupos" aria-labelledby="grupos-titulo">
  <h2 id="grupos-titulo">Grupos que veem esta lista</h2>
  <?php if ($groups === []): ?>
    <p class="al-section__text">Você ainda não está em nenhum grupo. Crie um para a família ver esta lista.</p>
    <?= UI::button(['label' => 'Criar um grupo', 'href' => '/familia/grupos/novo', 'variant' => 'secondary', 'icon' => 'plus']) ?>
  <?php else: ?>
  <ul class="al-rows">
    <?php foreach ($groups as $g): $in = in_array((int) $g['id'], $inGroups, true); ?>
    <li class="al-row">
      <span class="al-row__text"><strong><?= $e($g['name']) ?></strong><small><?= $in ? 'Vê os desejos, gostos e tamanhos' : 'Não vê esta lista' ?></small></span>
      <?= Form::post('/familia/grupos/' . (int) $g['id'] . '/perfis' . ($in ? '/' . (int) $profile['id'] . '/remover' : ''), $csrf, ['label' => $in ? 'Parar de mostrar' : 'Mostrar', 'attrs' => ['aria-label' => ($in ? 'Parar de mostrar para ' : 'Mostrar para ') . $g['name']]], ['profile_id' => $profile['id'], 'volta' => '/meu-perfil/perfis/' . (int) $profile['id'] . '#grupos']) ?>
    </li>
    <?php endforeach ?>
  </ul>
  <?php endif ?>
</section>

<section class="al-section" id="responsaveis" aria-labelledby="resp-titulo">
  <h2 id="resp-titulo">Quem cuida desta lista</h2>
  <ul class="al-rows">
    <?php foreach ($managers as $m): $self = (int) $m['account_id'] === $accountId; ?>
    <li class="al-row">
      <span class="al-row__main"><?= UI::avatar(['name' => $m['display_name'], 'decorative' => true]) ?><span class="al-row__text"><strong><?= $e($m['display_name']) ?><?= $self ? ' (você)' : '' ?></strong></span></span>
      <?php if (count($managers) > 1): ?>
        <?= UI::button(['label' => $self ? 'Deixar de ser responsável' : 'Retirar', 'variant' => 'secondary', 'size' => 'compact', 'attrs' => ['data-al-dialog-open' => 'resp-' . (int) $m['account_id']]]) ?>
        <?= UI::dialog([
            'id' => 'resp-' . (int) $m['account_id'],
            'title' => $self ? 'Deixar de organizar a lista de ' . $profile['display_name'] . '?' : 'Retirar ' . $m['display_name'] . ' como responsável?',
            'text' => ($self ? 'Você' : $m['display_name']) . ' deixa de administrar os desejos de ' . $profile['display_name'] . ' e de ver o que está disponível nesse perfil, na hora, em todos os aparelhos. Para voltar, precisa de um convite novo.',
            'action' => "/meu-perfil/perfis/{$profile['id']}/responsaveis/{$m['account_id']}/remover", 'hidden' => Form::csrf($csrf),
            'confirm' => ['label' => $self ? 'Deixar de ser responsável' : 'Retirar'],
        ]) ?>
      <?php endif ?>
    </li>
    <?php endforeach ?>
  </ul>

  <?php if ($newLink): ?>
    <?= UI::shareLink(['id' => 'link-perfil', 'url' => $newLink, 'label' => 'Link do convite', 'help' => 'Só funciona para quem entrar com o e-mail convidado. Vale por 7 dias.']) ?>
  <?php endif ?>

  <?php foreach ($requests as $r): ?>
    <div class="al-row">
      <span class="al-row__text"><strong><?= $r['kind'] === 'transfer' ? 'Transferência para ' : 'Convite de responsável para ' ?><?= $e($r['email']) ?></strong>
        <small><?= $r['status'] === 'accepted' ? 'Aceito por ' . $e($r['accepted_name']) . '. Falta sua confirmação.' : 'Aguardando aceite' ?></small></span>
      <span class="al-row__actions">
        <?php if ($r['kind'] === 'transfer' && $r['status'] === 'accepted'): ?>
          <?= UI::button(['label' => 'Confirmar transferência', 'size' => 'compact', 'attrs' => ['data-al-dialog-open' => 'transferir-' . $r['id']]]) ?>
          <?= UI::dialog([
              'id' => 'transferir-' . $r['id'],
              'title' => 'Transferir o perfil?',
              'text' => $r['accepted_name'] . ' passa a organizar a própria lista. Você deixa de ser responsável e deixa de ver o que está disponível nesse perfil. A pessoa não vê quem já escolheu presentes.',
              'action' => "/meu-perfil/perfis/{$profile['id']}/pedidos/{$r['id']}/confirmar",
              'hidden' => Form::csrf($csrf),
              'confirm' => ['label' => 'Transferir'],
          ]) ?>
        <?php endif ?>
        <?= Form::post("/meu-perfil/perfis/{$profile['id']}/pedidos/{$r['id']}/cancelar", $csrf, ['label' => 'Cancelar']) ?>
      </span>
    </div>
  <?php endforeach ?>

  <details class="al-more-details">
  <summary>Chamar outra pessoa ou passar a lista</summary>
  <form method="post" action="/meu-perfil/perfis/<?= (int) $profile['id'] ?>/pedidos" class="al-form" novalidate>
    <?= Form::csrf($csrf) ?>
    <?= UI::textField(['label' => 'E-mail da pessoa', 'name' => 'email', 'type' => 'email', 'required' => true, 'autocomplete' => 'off']) ?>
    <?= UI::select(['label' => 'O que essa pessoa vai fazer', 'name' => 'kind', 'options' => ['co_manager' => 'Cuidar junto comigo', 'transfer' => 'Passar a lista para a pessoa'], 'value' => 'co_manager', 'help' => 'Passe a lista quando a própria pessoa, como um filho que cresceu, for usar A Lista com o e-mail dela.']) ?>
    <?= UI::button(['label' => 'Enviar convite', 'type' => 'submit', 'variant' => 'secondary', 'icon' => 'mail', 'attrs' => ['data-al-busy' => 'Enviando…']]) ?>
  </form>
  </details>
</section>

<section class="al-section" aria-labelledby="excluir">
  <h2 id="excluir">Excluir perfil</h2>
  <p class="al-section__text">O perfil sai de todos os grupos e a família deixa de ver os desejos.</p>
  <?= UI::button(['label' => 'Excluir perfil', 'variant' => 'secondary', 'icon' => 'trash-2', 'attrs' => ['data-al-dialog-open' => 'excluir-perfil']]) ?>
  <?= UI::dialog([
      'id' => 'excluir-perfil',
      'title' => 'Excluir o perfil de ' . $profile['display_name'] . '?',
      'text' => 'O perfil sai de todos os grupos, e gostos, tamanhos e desejos deixam de existir para a família. Quem já escolheu um presente recebe um aviso. Não dá para desfazer.',
      'action' => '/meu-perfil/perfis/' . $profile['id'] . '/excluir',
      'hidden' => Form::csrf($csrf),
      'confirm' => ['label' => 'Excluir perfil'],
  ]) ?>
</section>

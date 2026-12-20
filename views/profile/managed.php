<?php use ALista\UI; use App\Core\Form; ?>
<header class="al-page-head al-page-head--back">
  <?= UI::button(['label' => 'Perfis', 'variant' => 'ghost', 'icon' => 'arrow-left', 'href' => $back('/meu-perfil/perfis'), 'class' => 'al-back']) ?>
  <h1 class="al-page-title" data-al-about-name><?= $e($profile['display_name']) ?></h1>
</header>
<p class="al-section__text">Perfil administrado por <?= $e(implode(', ', array_column($managers, 'display_name'))) ?>.</p>

<?php $nameLabel = 'Nome'; $whose = $profile['display_name']; require __DIR__ . '/_about.php'; ?>

<section class="al-section" id="responsaveis" aria-labelledby="resp-titulo">
  <h2 id="resp-titulo">Responsáveis</h2>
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

  <form method="post" action="/meu-perfil/perfis/<?= (int) $profile['id'] ?>/pedidos" class="al-form" novalidate>
    <?= Form::csrf($csrf) ?>
    <?= UI::textField(['label' => 'E-mail da pessoa', 'name' => 'email', 'type' => 'email', 'required' => true, 'autocomplete' => 'off']) ?>
    <?= UI::select(['label' => 'O que você quer fazer', 'name' => 'kind', 'options' => ['co_manager' => 'Convidar para ser responsável também', 'transfer' => 'Transferir o perfil para a conta da própria pessoa'], 'value' => 'co_manager']) ?>
    <?= UI::button(['label' => 'Enviar convite', 'type' => 'submit', 'variant' => 'secondary', 'icon' => 'mail', 'attrs' => ['data-al-busy' => 'Enviando…']]) ?>
  </form>
</section>

<section class="al-section" aria-labelledby="excluir">
  <h2 id="excluir">Excluir perfil</h2>
  <p class="al-section__text">O perfil sai de todos os grupos e os desejos deixam de ser compartilhados.</p>
  <?= UI::button(['label' => 'Excluir perfil', 'variant' => 'secondary', 'icon' => 'trash-2', 'attrs' => ['data-al-dialog-open' => 'excluir-perfil']]) ?>
  <?= UI::dialog([
      'id' => 'excluir-perfil',
      'title' => 'Excluir o perfil de ' . $profile['display_name'] . '?',
      'text' => 'Ele sai de todos os grupos, preferências e tamanhos são apagados e os desejos deixam de ser compartilhados. Não dá para desfazer.',
      'action' => '/meu-perfil/perfis/' . $profile['id'] . '/excluir',
      'hidden' => Form::csrf($csrf),
      'confirm' => ['label' => 'Excluir perfil'],
  ]) ?>
</section>

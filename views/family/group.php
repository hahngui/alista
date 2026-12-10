<?php
use ALista\UI;
use App\Core\Form;
$roleLabel = ['owner' => 'Responsável', 'admin' => 'Administra', 'member' => 'Participa'];
$isOwner = $role === 'owner';
?>
<h1 class="al-page-title"><?= $e($group['name']) ?></h1>

<?php if ($isAdmin && $pendingRequests !== []): ?>
<section class="al-section" aria-labelledby="pedidos">
  <h2 id="pedidos">Pedidos de entrada</h2>
  <p class="al-section__text">Aprove só quem você reconhece. A pessoa só vê o grupo depois da aprovação.</p>
  <ul class="al-rows">
  <?php foreach ($pendingRequests as $r): ?>
    <li class="al-row">
      <span class="al-row__main"><?= UI::avatar(['name' => $r['display_name'], 'decorative' => true]) ?>
        <span class="al-row__text"><strong><?= $e($r['display_name']) ?></strong><small><?= $e($r['email_masked']) ?> · <?= $e(Form::when($r['requested_at'])) ?></small></span></span>
      <span class="al-row__actions">
        <?= Form::post("/familia/grupos/{$group['id']}/pedidos/{$r['membership_id']}/aprovar", $csrf, ['label' => 'Aprovar', 'variant' => 'primary']) ?>
        <?= Form::post("/familia/grupos/{$group['id']}/pedidos/{$r['membership_id']}/recusar", $csrf, ['label' => 'Recusar']) ?>
      </span>
    </li>
  <?php endforeach ?>
  </ul>
</section>
<?php endif ?>

<section class="al-section" aria-labelledby="membros">
  <h2 id="membros">Quem participa</h2>
  <ul class="al-rows">
  <?php foreach ($members as $m): $self = (int) $m['account_id'] === $accountId; ?>
    <li class="al-row">
      <span class="al-row__main"><?= UI::avatar(['name' => $m['display_name'], 'decorative' => true]) ?>
        <span class="al-row__text"><strong><?php if (!$self && $m['profile_id']): ?><a href="/familia/perfis/<?= (int) $m['profile_id'] ?>"><?= $e($m['display_name']) ?></a><?php else: ?><?= $e($m['display_name']) ?><?= $self ? ' (você)' : '' ?><?php endif ?></strong>
        <small><?= $e($roleLabel[$m['role']] ?? '') ?></small></span></span>
      <?php if (!$self && $m['role'] !== 'owner' && ($isOwner || ($isAdmin && $m['role'] === 'member'))): ?>
      <span class="al-row__actions">
        <?php if ($isOwner): ?>
          <?= Form::post("/familia/grupos/{$group['id']}/membros/{$m['membership_id']}/papel", $csrf, ['label' => $m['role'] === 'admin' ? 'Tirar administração' : 'Tornar administrador'], ['role' => $m['role'] === 'admin' ? 'member' : 'admin']) ?>
          <?= Form::post("/familia/grupos/{$group['id']}/membros/{$m['membership_id']}/transferir", $csrf, ['label' => 'Passar responsabilidade']) ?>
        <?php endif ?>
        <?= Form::post("/familia/grupos/{$group['id']}/membros/{$m['membership_id']}/remover", $csrf, ['label' => 'Remover']) ?>
      </span>
      <?php endif ?>
    </li>
  <?php endforeach ?>
  </ul>
</section>

<section class="al-section" aria-labelledby="administrados">
  <h2 id="administrados">Perfis administrados no grupo</h2>
  <?php if ($managedInGroup === []): ?>
    <p class="al-section__text">Nenhum perfil administrado neste grupo.</p>
  <?php else: ?>
  <ul class="al-rows">
    <?php foreach ($managedInGroup as $p): ?>
    <li class="al-row">
      <span class="al-row__main"><?= UI::avatar(['name' => $p['display_name'], 'decorative' => true]) ?>
        <span class="al-row__text"><strong><a href="/familia/perfis/<?= (int) $p['id'] ?>"><?= $e($p['display_name']) ?></a></strong><small>Responsável: <?= $e($p['managers'] ?? '') ?></small></span></span>
      <?php if (in_array((int) $p['id'], $myManagedIds, true)): ?>
      <span class="al-row__actions"><?= Form::post("/familia/grupos/{$group['id']}/perfis/{$p['id']}/remover", $csrf, ['label' => 'Retirar do grupo']) ?></span>
      <?php endif ?>
    </li>
    <?php endforeach ?>
  </ul>
  <?php endif ?>
  <?php if ($myManagedNotInGroup !== []): ?>
  <form method="post" action="/familia/grupos/<?= (int) $group['id'] ?>/perfis" class="al-form">
    <?= Form::csrf($csrf) ?>
    <?= UI::select(['label' => 'Incluir um perfil que você organiza', 'name' => 'profile_id', 'options' => array_column($myManagedNotInGroup, 'display_name', 'id'), 'help' => 'O grupo passa a ver as preferências e os desejos que você compartilhar com ele.']) ?>
    <?= UI::button(['label' => 'Incluir no grupo', 'type' => 'submit', 'variant' => 'secondary']) ?>
  </form>
  <?php endif ?>
</section>

<section class="al-section" aria-labelledby="ocasioes">
  <h2 id="ocasioes">Ocasiões</h2>
  <?php if (empty($occasions)): ?>
    <p class="al-section__text">Nenhuma ocasião marcada. Aniversários aparecem sozinhos em Datas e lembretes.</p>
  <?php else: ?>
    <ul class="al-rows">
      <?php foreach ($occasions as $o): ?>
        <li class="al-row"><div class="al-row__text"><strong><?= $e($o['name']) ?></strong><small><?= $e(date('d/m/Y', strtotime($o['date']))) ?></small></div><?= UI::link(['label' => 'Abrir', 'href' => '/ocasioes/' . (int) $o['id']]) ?></li>
      <?php endforeach ?>
    </ul>
  <?php endif ?>
  <?php if ($isAdmin): ?>
    <?= UI::button(['label' => 'Marcar ocasião', 'variant' => 'secondary', 'icon' => 'calendar', 'href' => '/familia/grupos/' . $group['id'] . '/ocasioes/nova']) ?>
  <?php endif ?>
</section>

<?php if ($isAdmin): ?>
<section class="al-section" aria-labelledby="amigo-secreto">
  <h2 id="amigo-secreto">Amigo-secreto</h2>
  <?php if (empty($exchanges)): ?>
    <p class="al-section__text">Nenhum amigo-secreto em andamento neste grupo.</p>
  <?php else: ?>
    <ul class="al-rows">
      <?php foreach ($exchanges as $x): ?>
        <li class="al-row"><strong><?= $e($x['name']) ?></strong><?= UI::link(['label' => $x['status'] === 'drawn' ? 'Ver sorteio' : 'Abrir', 'href' => '/amigo-secreto/' . (int) $x['id']]) ?></li>
      <?php endforeach ?>
    </ul>
  <?php endif ?>
  <?= UI::button(['label' => 'Criar amigo-secreto', 'variant' => 'secondary', 'icon' => 'shuffle', 'href' => '/familia/grupos/' . $group['id'] . '/amigo-secreto/novo']) ?>
</section>

<section class="al-section" id="convidar" aria-labelledby="convidar-titulo">
  <h2 id="convidar-titulo">Convidar</h2>
  <?php if ($newLink): ?>
    <?= UI::shareLink(['id' => 'link-convite', 'url' => $newLink, 'help' => 'Vale por 7 dias. Quem abrir pede entrada e você aprova.']) ?>
    <div class="al-actions">
      <?= UI::button(['label' => 'Enviar pelo WhatsApp', 'href' => 'https://wa.me/?text=' . rawurlencode('Entre no nosso grupo em A Lista: ' . $newLink), 'variant' => 'secondary', 'icon' => 'message-circle', 'attrs' => ['target' => '_blank', 'rel' => 'noopener noreferrer']]) ?>
      <?= UI::button(['label' => 'Compartilhar', 'variant' => 'secondary', 'icon' => 'share-2', 'attrs' => ['data-al-share' => 'link-convite', 'data-al-share-text' => 'Entre no nosso grupo em A Lista']]) ?>
    </div>
  <?php endif ?>
  <form method="post" action="/familia/grupos/<?= (int) $group['id'] ?>/convites" class="al-form" novalidate>
    <?= Form::csrf($csrf) ?>
    <?= UI::textField(['label' => 'E-mail da pessoa', 'name' => 'email', 'type' => 'email', 'optional' => true, 'autocomplete' => 'off', 'help' => 'Deixe em branco para só gerar o link e compartilhar você mesmo.']) ?>
    <?= UI::button(['label' => 'Criar convite', 'type' => 'submit', 'icon' => 'link', 'attrs' => ['data-al-busy' => 'Criando…']]) ?>
  </form>
  <?php if ($invitations !== []): ?>
  <h3>Convites válidos</h3>
  <ul class="al-rows">
    <?php foreach ($invitations as $i): ?>
    <li class="al-row">
      <span class="al-row__text"><strong><?= $i['email'] ? $e($i['email']) : 'Link para compartilhar' ?></strong>
        <small>Criado por <?= $e($i['created_by_name']) ?> · vale até <?= $e(Form::when($i['expires_at'])) ?> · <?= (int) $i['requests'] ?> pedido(s)<?= $i['email_status'] === 'failed' ? ' · e-mail não enviado' : '' ?></small></span>
      <?= Form::post("/familia/grupos/{$group['id']}/convites/{$i['id']}/revogar", $csrf, ['label' => 'Cancelar convite']) ?>
    </li>
    <?php endforeach ?>
  </ul>
  <?php endif ?>
</section>

<section class="al-section" id="administrar" aria-labelledby="administrar-titulo">
  <h2 id="administrar-titulo">Nome do grupo</h2>
  <form method="post" action="/familia/grupos/<?= (int) $group['id'] ?>/nome" class="al-form">
    <?= Form::csrf($csrf) ?>
    <?= UI::textField(['label' => 'Nome', 'name' => 'name', 'value' => $group['name'], 'maxlength' => 80, 'required' => true]) ?>
    <?= UI::button(['label' => 'Salvar nome', 'type' => 'submit', 'variant' => 'secondary']) ?>
  </form>
</section>
<?php endif ?>

<section class="al-section" id="sair" aria-labelledby="sair-titulo">
  <h2 id="sair-titulo"><?= $isOwner ? 'Sair ou encerrar' : 'Sair do grupo' ?></h2>
  <?php if ($isOwner): ?>
    <p class="al-section__text">Você é responsável por este grupo. Para sair, passe a responsabilidade para outra pessoa na lista acima, ou encerre o grupo.</p>
    <?= UI::button(['label' => 'Encerrar grupo', 'variant' => 'secondary', 'icon' => 'trash-2', 'attrs' => ['data-al-dialog-open' => 'encerrar']]) ?>
    <?= UI::dialog([
        'id' => 'encerrar',
        'title' => 'Encerrar ' . $group['name'] . '?',
        'text' => 'Todos perdem o acesso, os convites deixam de funcionar e os desejos deixam de ser compartilhados com este grupo. Desejos compartilhados com outros grupos continuam lá. Não dá para desfazer.',
        'action' => '/familia/grupos/' . $group['id'] . '/encerrar',
        'hidden' => Form::csrf($csrf),
        'content' => UI::textField(['label' => 'Digite o nome do grupo para confirmar', 'name' => 'confirm_name', 'autocomplete' => 'off', 'required' => true]),
        'confirm' => ['label' => 'Encerrar grupo'],
    ]) ?>
  <?php else: ?>
    <p class="al-section__text">Ao sair, seus desejos deixam de ser compartilhados com este grupo. Para voltar, você precisa de um novo convite.</p>
    <?= UI::button(['label' => 'Sair do grupo', 'variant' => 'secondary', 'attrs' => ['data-al-dialog-open' => 'sair-dialogo']]) ?>
    <?= UI::dialog([
        'id' => 'sair-dialogo',
        'title' => 'Sair de ' . $group['name'] . '?',
        'text' => 'Seus desejos deixam de aparecer para este grupo. Seus compromissos de presente continuam com você.',
        'action' => '/familia/grupos/' . $group['id'] . '/sair',
        'hidden' => Form::csrf($csrf),
        'confirm' => ['label' => 'Sair do grupo'],
    ]) ?>
  <?php endif ?>
</section>

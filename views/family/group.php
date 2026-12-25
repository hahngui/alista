<?php
use ALista\UI;
use App\Core\Form;
$roleLabel = ['owner' => 'Responsável', 'admin' => 'Administra', 'member' => 'Participa'];
$isOwner = $role === 'owner';
?>
<header class="al-page-head al-page-head--back">
  <?= UI::button(['label' => 'Família', 'variant' => 'ghost', 'icon' => 'arrow-left', 'href' => $back('/familia'), 'class' => 'al-back']) ?>
  <h1 class="al-page-title"><?= $e($group['name']) ?></h1>
</header>
<?php // U17: tarefas do grupo a um toque, antes da lista de participantes (que cresce com o grupo). ?>
<nav class="al-shortcuts" aria-label="Neste grupo">
  <a href="#membros"><?= UI::icon('users') ?><span>Participantes</span></a>
  <?php if ($isAdmin): ?><a href="#convidar"><?= UI::icon('link') ?><span>Convidar</span></a><?php endif ?>
  <a href="#ocasioes"><?= UI::icon('calendar') ?><span>Ocasiões</span></a>
  <a href="#amigo-secreto"><?= UI::icon('shuffle') ?><span>Amigo-secreto</span></a>
</nav>
<?php if (!empty($joined)): ?>
<?= UI::alert(['tone' => 'success', 'title' => 'Você entrou em ' . $group['name'] . '.', 'message' => 'Agora você vê as listas de quem está aqui, e o grupo vê os seus desejos.']) ?>
<div class="al-actions">
  <?= UI::button(['label' => 'Adicionar meus desejos', 'href' => '/minha-lista/novo', 'icon' => 'plus']) ?>
  <?= UI::button(['label' => 'Ver quem participa', 'href' => '#membros', 'variant' => 'secondary']) ?>
</div>
<?php endif ?>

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

<?php if ($isAdmin): ?>
<section class="al-section" id="convidar" aria-labelledby="convidar-titulo">
  <h2 id="convidar-titulo">Chamar mais gente</h2>
  <?php if ($newLink): ?>
    <?= UI::shareLink(['id' => 'link-convite', 'url' => $newLink, 'help' => 'Vale por 30 dias. Quem abrir entra no grupo na hora.']) ?>
    <div class="al-actions">
      <?= UI::button(['label' => 'Enviar pelo WhatsApp', 'href' => 'https://wa.me/?text=' . rawurlencode('Entre no nosso grupo ' . $group['name'] . ' em A Lista para trocar ideias de presente: ' . $newLink), 'icon' => 'message-circle', 'attrs' => ['target' => '_blank', 'rel' => 'noopener noreferrer']]) ?>
      <?= UI::button(['label' => 'Compartilhar', 'variant' => 'secondary', 'icon' => 'share-2', 'attrs' => ['data-al-share' => 'link-convite', 'data-al-share-text' => 'Entre no nosso grupo em A Lista']]) ?>
    </div>
  <?php endif ?>
  <?php if (!$newLink): ?>
  <p class="al-section__text">Gere um link e mande no WhatsApp da família. Quem abrir entra no grupo na hora.</p>
  <form method="post" action="/familia/grupos/<?= (int) $group['id'] ?>/convites" class="al-form" novalidate>
    <?= Form::csrf($csrf) ?>
    <?= UI::button(['label' => 'Gerar link de convite', 'type' => 'submit', 'icon' => 'link', 'attrs' => ['data-al-busy' => 'Gerando…']]) ?>
  </form>
  <?php endif ?>
  <details class="al-more-details">
    <summary>Mandar convite por e-mail</summary>
    <form method="post" action="/familia/grupos/<?= (int) $group['id'] ?>/convites" class="al-form" novalidate>
      <?= Form::csrf($csrf) ?>
      <?= UI::textField(['label' => 'E-mail da pessoa', 'name' => 'email', 'type' => 'email', 'autocomplete' => 'off']) ?>
      <?= UI::button(['label' => 'Mandar convite', 'type' => 'submit', 'variant' => 'secondary', 'icon' => 'mail', 'attrs' => ['data-al-busy' => 'Mandando…']]) ?>
    </form>
  </details>
  <?php if ($invitations !== []): ?>
  <details class="al-more-details"><summary>Convites ainda válidos <span>(<?= count($invitations) ?>)</span></summary>
  <ul class="al-rows">
    <?php foreach ($invitations as $i): ?>
    <li class="al-row">
      <span class="al-row__text"><strong><?= $i['email'] ? $e($i['email']) : 'Link para compartilhar' ?></strong>
        <small>Criado por <?= $e($i['created_by_name']) ?> · vale até <?= $e(Form::when($i['expires_at'])) ?> · <?= (int) $i['requests'] === 0 ? 'ninguém entrou ainda' : ((int) $i['requests'] === 1 ? '1 pessoa entrou' : (int) $i['requests'] . ' pessoas entraram') ?><?= $i['email_status'] === 'failed' ? ' · e-mail não enviado' : '' ?></small></span>
      <?= Form::post("/familia/grupos/{$group['id']}/convites/{$i['id']}/revogar", $csrf, ['label' => 'Cancelar convite']) ?>
    </li>
    <?php endforeach ?>
  </ul>
  </details>
  <?php endif ?>
</section>
<?php endif ?>

<section class="al-section" aria-labelledby="membros">
  <h2 id="membros">Quem participa</h2>
  <p class="al-section__text"><?= count($members) > 1 ? 'Toque no nome para ver a lista da pessoa.' : 'Por enquanto, só você.' ?></p>
  <ul class="al-rows">
  <?php $memberDialogs = []; foreach ($members as $m): $self = (int) $m['account_id'] === $accountId; ?>
    <li class="al-row">
      <span class="al-row__main"><?= UI::avatar(['name' => $m['display_name'], 'decorative' => true]) ?>
        <span class="al-row__text"><strong><?php if (!$self && $m['profile_id']): ?><a href="/familia/perfis/<?= (int) $m['profile_id'] ?>?volta=/familia/grupos/<?= (int) $group['id'] ?>"><?= $e($m['display_name']) ?></a><?php else: ?><?= $e($m['display_name']) ?><?= $self ? ' (você)' : '' ?><?php endif ?></strong>
        <small><?= $e($roleLabel[$m['role']] ?? '') ?></small></span></span>
      <?php if (!$self && $m['role'] !== 'owner' && ($isOwner || ($isAdmin && $m['role'] === 'member'))): ?>
      <details class="al-member-menu">
        <summary aria-label="Opções para <?= $e($m['display_name']) ?>"><?= UI::icon('ellipsis') ?></summary>
        <div class="al-member-menu__panel">
        <?php if ($isOwner): ?>
          <?= Form::post("/familia/grupos/{$group['id']}/membros/{$m['membership_id']}/papel", $csrf, ['label' => $m['role'] === 'admin' ? 'Voltar a só participar' : 'Tornar administrador (convida e organiza)'], ['role' => $m['role'] === 'admin' ? 'member' : 'admin']) ?>
          <?= UI::button(['label' => 'Passar responsabilidade', 'variant' => 'secondary', 'attrs' => ['data-al-dialog-open' => 'transferir-' . (int) $m['membership_id']]]) ?>
        <?php endif ?>
        <?= UI::button(['label' => 'Tirar do grupo', 'variant' => 'secondary', 'attrs' => ['data-al-dialog-open' => 'remover-' . (int) $m['membership_id']]]) ?>
        </div>
      </details>
      <?php // U21: ações que não dá para desfazer sozinho pedem confirmação com nome, grupo e consequência.
        $memberDialogs[] = UI::dialog([
          'id' => 'remover-' . (int) $m['membership_id'], 'title' => 'Tirar ' . $m['display_name'] . ' de ' . $group['name'] . '?',
          'text' => $m['display_name'] . ' deixa de ver as listas deste grupo, e o grupo deixa de ver a lista de ' . $m['display_name'] . '. Para voltar, precisa de um convite novo.',
          'action' => "/familia/grupos/{$group['id']}/membros/{$m['membership_id']}/remover", 'hidden' => Form::csrf($csrf), 'confirm' => ['label' => 'Tirar do grupo'],
        ]);
        if ($isOwner) {
          $memberDialogs[] = UI::dialog([
            'id' => 'transferir-' . (int) $m['membership_id'], 'title' => 'Passar ' . $group['name'] . ' para ' . $m['display_name'] . '?',
            'text' => $m['display_name'] . ' vira responsável pelo grupo e pode encerrá-lo. Você continua participando como administrador. Só ' . $m['display_name'] . ' pode devolver a responsabilidade.',
            'action' => "/familia/grupos/{$group['id']}/membros/{$m['membership_id']}/transferir", 'hidden' => Form::csrf($csrf), 'confirm' => ['label' => 'Passar responsabilidade'],
          ]);
        } ?>
      <?php endif ?>
    </li>
  <?php endforeach ?>
  </ul>
  <?php if (!$isAdmin): $hosts = array_column(array_filter($members, static fn ($m) => $m['role'] !== 'member'), 'display_name'); ?>
  <p class="al-section__text">Quer chamar mais alguém? Peça o convite a <?= $e(implode(' ou ', $hosts)) ?>.</p>
  <?php endif ?>
</section>
<?= implode('', $memberDialogs) ?>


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
  <?php if ($isAdmin): ?>
  <?= UI::button(['label' => 'Criar amigo-secreto', 'variant' => 'secondary', 'icon' => 'shuffle', 'href' => '/familia/grupos/' . $group['id'] . '/amigo-secreto/novo']) ?>
  <?php endif ?>
</section>

<details class="al-more-details al-more-details--section" id="configurar">
  <summary>Configurações do grupo</summary>
<div id="administrados">
  <h3 class="al-subtitle">Quem participa sem ter conta</h3>
  <?php if ($managedInGroup === []): ?>
    <p class="al-section__text">Crianças ou outras pessoas que têm a lista cuidada por alguém aparecem aqui. Nenhuma neste grupo ainda.</p>
  <?php else: ?>
  <ul class="al-rows">
    <?php foreach ($managedInGroup as $p): ?>
    <li class="al-row">
      <span class="al-row__main"><?= UI::avatar(['name' => $p['display_name'], 'decorative' => true]) ?>
        <span class="al-row__text"><strong><a href="/familia/perfis/<?= (int) $p['id'] ?>?volta=/familia/grupos/<?= (int) $group['id'] ?>"><?= $e($p['display_name']) ?></a></strong><small>Quem cuida da lista: <?= $e($p['managers'] ?? '') ?></small></span></span>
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
</div>
<?php if ($isAdmin): ?>
<div id="administrar">
  <h3 class="al-subtitle">Nome do grupo</h3>
  <form method="post" action="/familia/grupos/<?= (int) $group['id'] ?>/nome" class="al-form">
    <?= Form::csrf($csrf) ?>
    <?= UI::textField(['label' => 'Nome', 'name' => 'name', 'value' => $group['name'], 'maxlength' => 80, 'required' => true]) ?>
    <?= UI::button(['label' => 'Salvar nome', 'type' => 'submit', 'variant' => 'secondary']) ?>
  </form>
</div>
<?php endif ?>
<div id="sair">
  <h3 class="al-subtitle"><?= $isOwner ? 'Sair ou encerrar' : 'Sair do grupo' ?></h3>
  <?php if ($isOwner): ?>
    <p class="al-section__text">Você é responsável por este grupo. Para sair, passe a responsabilidade para outra pessoa na lista acima, ou encerre o grupo.</p>
    <?= UI::button(['label' => 'Encerrar grupo', 'variant' => 'secondary', 'icon' => 'trash-2', 'attrs' => ['data-al-dialog-open' => 'encerrar']]) ?>
    <?= UI::dialog([
        'id' => 'encerrar',
        'title' => 'Encerrar ' . $group['name'] . '?',
        'text' => 'Todos perdem o acesso, os convites deixam de funcionar e os desejos deixam de ser compartilhados com este grupo. Desejos compartilhados com outros grupos continuam lá. Não dá para desfazer.',
        'action' => '/familia/grupos/' . $group['id'] . '/encerrar',
        'hidden' => Form::csrf($csrf),
        'content' => UI::textField(['label' => 'Digite ' . $group['name'] . ' para confirmar', 'name' => 'confirm_name', 'autocomplete' => 'off', 'required' => true]),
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
</div>
</details>

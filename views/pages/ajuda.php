<?php
/**
 * Ajuda pública (U28, PRD 4.4): só instruções factuais sobre como o app funciona hoje.
 * Termos de uso, privacidade e canal de suporte ainda dependem de texto aprovado por Gui:
 * não são inventados aqui e nenhum link vazio é exibido.
 */
use ALista\UI;

$faq = [
    ['convite', 'Como entro no grupo da família?', [
        'Abra o link de convite que alguém do grupo mandou e entre com seu e-mail. Você recebe um código, digita e já entra no grupo, sem esperar aprovação.',
        'Cada link de convite vale por 30 dias. Se venceu, peça um novo para quem convidou.',
    ]],
    ['quem-ve', 'Quem vê os meus desejos?', [
        'Ao salvar um desejo, ele fica marcado para todos os seus grupos. Antes de salvar, você pode desmarcar algum grupo. A tela mostra "Quem vai ver" perto do botão de salvar.',
        'Ao entrar num grupo novo, seus desejos ativos passam a aparecer para ele. Você pode tirar um desejo de um grupo quando quiser, editando o desejo.',
    ]],
    ['surpresa', 'Como a surpresa fica guardada?', [
        'Quem presenteia reserva o desejo na lista. A família vê que ele já foi escolhido, para ninguém comprar repetido.',
        'Você, que pediu, nunca vê se alguém escolheu nem quem foi. Você só descobre quando receber.',
    ]],
    ['importar', 'Como adiciono um desejo com um link?', [
        'Em Minha lista, toque em adicionar e cole o link da loja. A Lista tenta ler nome, foto e preço. Confira o que veio e corrija o que precisar antes de salvar.',
        'Algumas lojas não deixam ler as informações. Nesse caso, preencha com suas palavras. Dá para colar até 10 links de uma vez.',
    ]],
    ['dica', 'O que aparece quando mando uma dica pelo WhatsApp?', [
        'O link da dica mostra só o que você escolheu mandar: seu nome, o título e a foto. Nunca mostra reserva, preço ou loja.',
        'Quem já está no seu grupo vai direto ao desejo. Antes de mandar, toque em "Ver a prévia que a pessoa vai ver".',
    ]],
    ['coletivo', 'Como funciona um presente coletivo?', [
        'Uma pessoa organiza, define a meta e convida a família. Cada participante registra quanto vai colocar, em valor livre ou em cotas.',
        'A Lista registra o combinado. O pagamento é feito diretamente com quem organiza, que marca o que recebeu. Nada é cobrado nem devolvido automaticamente.',
        'Quem vai ganhar o presente não vê o coletivo, os participantes nem os valores.',
    ]],
    ['avisos', 'Como escolho os avisos que recebo?', [
        'Em Meu perfil, abra "Preferências de avisos". Tudo aparece na central de avisos do app. Lá você escolhe o que também chega por e-mail e no celular.',
        'Para avisos no celular, toque em "Ativar neste aparelho" e permita as notificações. No iPhone e no iPad, primeiro adicione A Lista à Tela de Início.',
        'Códigos de acesso e avisos de segurança sempre chegam por e-mail.',
    ]],
    ['excluir', 'Como excluo minha conta?', [
        'Em Meu perfil, abra "Conta e segurança" e depois "Excluir conta". A tela mostra o que acontece antes de você confirmar, e pede um código enviado ao seu e-mail.',
        'Antes, se quiser, baixe uma cópia dos seus dados em "Baixar meus dados". A exclusão não pode ser desfeita.',
    ]],
];
?>
<div class="al-landing-wrap al-help-page">
<?= UI::appHeader(['homeHref' => '/']) ?>
<h1 class="al-page-title">Ajuda</h1>
<p class="al-section__text">Respostas curtas sobre como A Lista funciona.</p>
<nav aria-label="Assuntos da ajuda">
  <ul class="al-help-index">
    <?php foreach ($faq as [$id, $q]): ?><li><a href="#<?= $e($id) ?>"><?= $e($q) ?></a></li><?php endforeach ?>
  </ul>
</nav>
<?php foreach ($faq as [$id, $q, $answers]): ?>
<section class="al-section" id="<?= $e($id) ?>" aria-labelledby="<?= $e($id) ?>-t">
  <h2 id="<?= $e($id) ?>-t"><?= $e($q) ?></h2>
  <?php foreach ($answers as $a): ?><p class="al-section__text"><?= $e($a) ?></p><?php endforeach ?>
</section>
<?php endforeach ?>
<p class="al-section__text"><?= UI::link(['label' => 'Usar A Lista com o ChatGPT ou o Claude', 'href' => '/conectar-assistente']) ?></p>
<p class="al-section__text"><?= UI::link(['label' => $loggedIn ? 'Voltar ao início' : 'Entrar ou criar conta', 'href' => $loggedIn ? '/inicio' : '/entrar']) ?></p>
</div>

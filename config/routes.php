<?php
declare(strict_types=1);

use App\Controllers\AuthController;
use App\Controllers\CollectiveController;
use App\Controllers\DiscoveryController;
use App\Controllers\ExchangeController;
use App\Controllers\FamilyController;
use App\Controllers\HealthController;
use App\Controllers\HomeController;
use App\Controllers\IdeaController;
use App\Controllers\QuestionController;
use App\Controllers\ImportController;
use App\Controllers\MediaController;
use App\Controllers\MyListController;
use App\Controllers\NoticeController;
use App\Controllers\OpsController;
use App\Controllers\OccasionController;
use App\Controllers\PriceController;
use App\Controllers\WishController;
use App\Controllers\InviteController;
use App\Controllers\ProfileController;
use App\Controllers\ReservationController;
use App\Controllers\TeaseController;
use App\Controllers\McpController;
use App\Controllers\OAuthController;
use App\Core\Router;

/** Todas as rotas da aplicação. Agrupe por área do PRD (4.1). */
return static function (Router $r): void {
    $r->get('/', [HomeController::class, 'index']);
    $r->get('/ajuda', [HomeController::class, 'help']);

    // Entrada (E1, PRD 4.2 e 18.2)
    $r->get('/entrar', [AuthController::class, 'form']);
    $r->post('/entrar', [AuthController::class, 'send']);
    $r->get('/entrar/codigo', [AuthController::class, 'codeForm']);
    $r->post('/entrar/codigo', [AuthController::class, 'verify']);
    $r->post('/entrar/reenviar', [AuthController::class, 'resend']);
    $r->get('/entrar/nome', [AuthController::class, 'nameForm']);
    $r->post('/entrar/nome', [AuthController::class, 'createAccount']);
    $r->post('/sair', [AuthController::class, 'logout']);

    // Início
    $r->get('/inicio', [HomeController::class, 'inicio']);

    // Convites (E1, PRD 3.3)
    $r->get('/convite/{token:[A-Za-z0-9_-]+}', [InviteController::class, 'show']);
    $r->post('/convite/{token:[A-Za-z0-9_-]+}', [InviteController::class, 'request']);
    $r->get('/perfil-convite/{token:[A-Za-z0-9_-]+}', [ProfileController::class, 'requestShow']);
    $r->post('/perfil-convite/{token:[A-Za-z0-9_-]+}', [ProfileController::class, 'requestAccept']);

    // Família (E1)
    $r->get('/familia', [FamilyController::class, 'index']);
    $r->get('/familia/grupos/novo', [FamilyController::class, 'createForm']);
    $r->post('/familia/grupos', [FamilyController::class, 'create']);
    $r->get('/familia/grupos/{id:\d+}', [FamilyController::class, 'show']);
    $r->post('/familia/grupos/{id:\d+}/nome', [FamilyController::class, 'rename']);
    $r->post('/familia/grupos/{id:\d+}/convites', [FamilyController::class, 'invite']);
    $r->post('/familia/grupos/{id:\d+}/convites/{inv:\d+}/revogar', [FamilyController::class, 'revokeInvite']);
    $r->post('/familia/grupos/{id:\d+}/pedidos/{m:\d+}/aprovar', [FamilyController::class, 'approve']);
    $r->post('/familia/grupos/{id:\d+}/pedidos/{m:\d+}/recusar', [FamilyController::class, 'decline']);
    $r->post('/familia/grupos/{id:\d+}/membros/{m:\d+}/remover', [FamilyController::class, 'remove']);
    $r->post('/familia/grupos/{id:\d+}/membros/{m:\d+}/papel', [FamilyController::class, 'role']);
    $r->post('/familia/grupos/{id:\d+}/membros/{m:\d+}/transferir', [FamilyController::class, 'transfer']);
    $r->post('/familia/grupos/{id:\d+}/perfis', [FamilyController::class, 'addProfile']);
    $r->post('/familia/grupos/{id:\d+}/perfis/{p:\d+}/remover', [FamilyController::class, 'removeProfile']);
    $r->post('/familia/grupos/{id:\d+}/sair', [FamilyController::class, 'leave']);
    $r->post('/familia/grupos/{id:\d+}/encerrar', [FamilyController::class, 'close']);
    $r->get('/familia/perfis/{id:\d+}', [FamilyController::class, 'profile']);

    // Meu perfil (E1)
    $r->get('/meu-perfil', [ProfileController::class, 'index']);
    $r->post('/meu-perfil', [ProfileController::class, 'updateBasics']);
    $r->post('/meu-perfil/preferencias/{id:\d+}', [ProfileController::class, 'savePreferences']);
    $r->post('/meu-perfil/sobre/{id:\d+}', [ProfileController::class, 'saveAbout']);
    $r->post('/meu-perfil/tamanhos/{id:\d+}', [ProfileController::class, 'addSize']);
    $r->post('/meu-perfil/tamanhos/{id:\d+}/{size:\d+}/remover', [ProfileController::class, 'removeSize']);
    $r->get('/meu-perfil/perfis', [ProfileController::class, 'managed']);
    $r->post('/meu-perfil/perfis', [ProfileController::class, 'createManaged']);
    $r->post('/meu-perfil/perfis/atuar', [ProfileController::class, 'act']);
    $r->get('/meu-perfil/em-uso', [ProfileController::class, 'current']);
    $r->get('/meu-perfil/perfis/{id:\d+}', [ProfileController::class, 'showManaged']);
    $r->post('/meu-perfil/perfis/{id:\d+}', [ProfileController::class, 'updateManaged']);
    $r->post('/meu-perfil/perfis/{id:\d+}/excluir', [ProfileController::class, 'deleteManaged']);
    $r->post('/meu-perfil/perfis/{id:\d+}/responsaveis/{acc:\d+}/remover', [ProfileController::class, 'removeManager']);
    $r->post('/meu-perfil/perfis/{id:\d+}/pedidos', [ProfileController::class, 'createRequest']);
    $r->post('/meu-perfil/perfis/{id:\d+}/pedidos/{req:\d+}/cancelar', [ProfileController::class, 'revokeRequest']);
    $r->post('/meu-perfil/perfis/{id:\d+}/pedidos/{req:\d+}/confirmar', [ProfileController::class, 'confirmTransfer']);
    $r->get('/meu-perfil/sessoes', [ProfileController::class, 'sessions']);
    $r->post('/meu-perfil/sessoes/encerrar-todas', [ProfileController::class, 'revokeAll']);
    $r->post('/meu-perfil/sessoes/{sid:\d+}/encerrar', [ProfileController::class, 'revokeSession']);
    $r->get('/meu-perfil/email', [ProfileController::class, 'emailForm']);
    $r->post('/meu-perfil/email', [ProfileController::class, 'emailChangeSend']);
    $r->post('/meu-perfil/email/codigo', [ProfileController::class, 'emailChangeVerify']);
    $r->post('/meu-perfil/email/confirmar', [ProfileController::class, 'emailReauthSend']);
    $r->post('/meu-perfil/email/confirmar/codigo', [ProfileController::class, 'emailReauthVerify']);
    $r->post('/meu-perfil/email/cancelar', [ProfileController::class, 'cancelEmailChange']);
    $r->get('/meu-perfil/exportar', [ProfileController::class, 'exportData']);
    $r->get('/meu-perfil/excluir', [ProfileController::class, 'deleteForm']);
    $r->post('/meu-perfil/excluir', [ProfileController::class, 'deleteAccount']);
    $r->post('/meu-perfil/excluir/confirmar', [ProfileController::class, 'deleteReauthSend']);
    $r->post('/meu-perfil/excluir/confirmar/codigo', [ProfileController::class, 'deleteReauthVerify']);

    // Minha lista e desejos (E2, PRD 5)
    $r->get('/minha-lista', [MyListController::class, 'index']);
    $r->get('/minha-lista/novo', [MyListController::class, 'create']);
    $r->post('/minha-lista/importar', [MyListController::class, 'import']);
    $r->post('/minha-lista/manual', [MyListController::class, 'manual']);
    $r->get('/minha-lista/lote/{id:\d+}', [MyListController::class, 'batch']);
    $r->post('/minha-lista/ordem', [MyListController::class, 'reorder']);
    $r->get('/compartilhar', [MyListController::class, 'shareTarget']);
    $r->get('/desejos/{id:\d+}', [WishController::class, 'show']);
    $r->get('/desejos/{id:\d+}/editar', [WishController::class, 'edit']);
    $r->post('/desejos/{id:\d+}', [WishController::class, 'save']);
    $r->post('/desejos/{id:\d+}/rascunho', [WishController::class, 'autosave']);
    $r->post('/desejos/{id:\d+}/favorito', [WishController::class, 'favorite']);
    $r->post('/desejos/{id:\d+}/preco-certo', [WishController::class, 'confirmPrice']);
    $r->post('/desejos/{id:\d+}/receber', [WishController::class, 'receive']);
    $r->post('/desejos/{id:\d+}/arquivar', [WishController::class, 'archive']);
    $r->post('/desejos/{id:\d+}/descartar', [WishController::class, 'discard']);
    $r->post('/desejos/{id:\d+}/copiar', [WishController::class, 'copy']);
    $r->post('/desejos/{id:\d+}/imagens', [WishController::class, 'uploadImage']);
    $r->post('/desejos/{id:\d+}/imagens/{media:\d+}/{acao:principal|remover}', [WishController::class, 'imageAction']);
    $r->post('/desejos/{id:\d+}/ofertas', [WishController::class, 'addOffer']);
    $r->post('/desejos/{id:\d+}/ofertas/{offer:\d+}/remover', [WishController::class, 'removeOffer']);
    $r->post('/importar/{id:\d+}/{acao:processar|tentar}', [ImportController::class, 'process']);
    $r->post('/importar/{id:\d+}/enriquecer', [ImportController::class, 'enrich']);
    $r->post('/importar/{id:\d+}/escolher', [ImportController::class, 'choose']);
    $r->post('/importar/{id:\d+}/cancelar', [ImportController::class, 'cancel']);
    $r->get('/midia/{id:\d+}', [MediaController::class, 'show']);

    // Reservas e "Vou presentear" (E3, PRD 8)
    $r->post('/desejos/{id:\d+}/reservar', [ReservationController::class, 'reserve']);
    $r->post('/reservas/{id:\d+}/{acao:comprei|entreguei|reservado|liberar}', [ReservationController::class, 'transition']);
    $r->get('/vou-presentear', [ReservationController::class, 'index']);
    $r->get('/vou-presentear/{id:\d+}', [ReservationController::class, 'show']);
    $r->get('/vou-presentear/reservas/{id:\d+}', [ReservationController::class, 'show']); // endereço dos lembretes enviados até 25/12/2026

    // Presentes coletivos (E4, PRD 11)
    $r->get('/coletivos/novo', [CollectiveController::class, 'createForm']);
    $r->post('/coletivos', [CollectiveController::class, 'create']);
    $r->get('/vou-presentear/coletivos/{id:\d+}', [CollectiveController::class, 'show']);
    $r->post('/vou-presentear/coletivos/{id:\d+}/{acao:participar|recusar|desistir|contestar|convidar|meta|detalhes|avancar|cancelar}', [CollectiveController::class, 'act']);
    $r->post('/vou-presentear/coletivos/{id:\d+}/membros/{m:\d+}/{acao:confirmar|devolvido|acordo}', [CollectiveController::class, 'memberAct']);

    // Amigo-secreto (E4, PRD 12)
    $r->get('/familia/grupos/{id:\d+}/amigo-secreto/novo', [ExchangeController::class, 'createForm']);
    $r->post('/familia/grupos/{id:\d+}/amigo-secreto', [ExchangeController::class, 'create']);
    $r->get('/amigo-secreto/{id:\d+}', [ExchangeController::class, 'show']);
    $r->post('/amigo-secreto/{id:\d+}/{acao:responder|regras|sortear|cancelar}', [ExchangeController::class, 'act']);

    // Ocasiões, calendário e lembretes (PRD 9)
    $r->get('/ocasioes', [OccasionController::class, 'index']);
    $r->post('/ocasioes/lembretes', [OccasionController::class, 'saveSettings']);
    $r->get('/ocasioes/calendario.ics', [OccasionController::class, 'calendar']);
    $r->get('/familia/grupos/{id:\d+}/ocasioes/nova', [OccasionController::class, 'createForm']);
    $r->post('/familia/grupos/{id:\d+}/ocasioes', [OccasionController::class, 'create']);
    $r->get('/ocasioes/{id:\d+}', [OccasionController::class, 'show']);
    $r->get('/ocasioes/{id:\d+}/editar', [OccasionController::class, 'editForm']);
    $r->post('/ocasioes/{id:\d+}/{acao:editar|cancelar}', [OccasionController::class, 'act']);
    $r->post('/reservas/{id:\d+}/ocasiao', [OccasionController::class, 'tagReservation']);

    // Descoberta e preços (E5, PRD 6.2, 6.3 e 14)
    $r->get('/minha-lista/inspiracao', [DiscoveryController::class, 'inspiration']);
    $r->post('/minha-lista/inspiracao', [DiscoveryController::class, 'suggest']);
    $r->post('/minha-lista/inspiracao/adicionar', [DiscoveryController::class, 'adopt']);
    $r->post('/desejos/{id:\d+}/opcoes', [DiscoveryController::class, 'search']);
    $r->get('/pesquisas/{id:\d+}', [DiscoveryController::class, 'show']);
    $r->post('/pesquisas/{id:\d+}/adicionar', [DiscoveryController::class, 'addOption']);
    $r->get('/precos', [PriceController::class, 'index']);
    $r->get('/precos/novo', [PriceController::class, 'createForm']);
    $r->post('/precos', [PriceController::class, 'create']);
    $r->post('/precos/{id:\d+}/{acao:pausar|retomar|remover}', [PriceController::class, 'act']);

    // Central de avisos, preferências e webhooks (E6, PRD 15)
    $r->get('/avisos', [NoticeController::class, 'index']);
    $r->post('/avisos/lidos', [NoticeController::class, 'readAll']);
    $r->get('/avisos/preferencias', [NoticeController::class, 'prefs']);
    $r->post('/avisos/preferencias', [NoticeController::class, 'savePrefs']);
    $r->post('/avisos/push', [NoticeController::class, 'pushSubscribe']);
    $r->post('/avisos/push/remover', [NoticeController::class, 'pushUnsubscribe']);
    $r->post('/avisos/push/estado', [NoticeController::class, 'pushState']);
    $r->post('/avisos/aparelhos/{id:\d+}/remover', [NoticeController::class, 'removeDevice']);
    $r->get('/avisos/desligar/{token:[A-Za-z0-9_.-]+}', [NoticeController::class, 'unsubscribeForm']);
    $r->post('/avisos/desligar/{token:[A-Za-z0-9_.-]+}', [NoticeController::class, 'unsubscribe']);
    $r->get('/avisos/{id:\d+}', [NoticeController::class, 'open']);
    $r->post('/webhooks/resend', [NoticeController::class, 'resendWebhook']);

    // Perguntas anônimas e ideias privadas (E4, PRD 13)
    $r->get('/perguntas', [QuestionController::class, 'index']);
    $r->post('/perguntas', [QuestionController::class, 'ask']);
    $r->post('/perguntas/desbloquear', [QuestionController::class, 'unblock']);
    $r->post('/perguntas/{id:\d+}/{acao:responder|encerrar|bloquear|denunciar}', [QuestionController::class, 'act']);
    $r->get('/vou-presentear/ideias', [IdeaController::class, 'index']);
    $r->get('/vou-presentear/ideias/nova', [IdeaController::class, 'createForm']);
    $r->post('/vou-presentear/ideias', [IdeaController::class, 'create']);
    $r->get('/vou-presentear/ideias/{id:\d+}', [IdeaController::class, 'show']);
    $r->post('/vou-presentear/ideias/{id:\d+}/{acao:editar|colaborar|remover-colaborador|link|remover-link|imagem|remover-imagem|responsavel|vincular|situacao}', [IdeaController::class, 'act']);

    // Provocações pelo WhatsApp: prévias públicas assinadas (sem reserva, nunca)
    $r->get('/p/{token:[dl]\d+-[A-Za-z0-9_-]+}', [TeaseController::class, 'show']);
    $r->get('/p/{token:d\d+-[A-Za-z0-9_-]+}/imagem', [TeaseController::class, 'image']);
    $r->get('/surpresa', [TeaseController::class, 'surprise']);

    // MCP: assistentes (ChatGPT, Claude) com OAuth 2.1. Sem sessão nem CSRF, exceto /oauth/autorizar (App::SESSIONLESS_PREFIXES).
    $r->post('/mcp', [McpController::class, 'handle']);
    $r->get('/mcp', [McpController::class, 'notAllowed']);
    $r->delete('/mcp', [McpController::class, 'notAllowed']);
    $r->add('OPTIONS', '/mcp', [McpController::class, 'preflight']);
    $r->get('/.well-known/oauth-protected-resource', [McpController::class, 'resourceMetadata']);
    $r->get('/.well-known/oauth-protected-resource/mcp', [McpController::class, 'resourceMetadata']);
    $r->get('/.well-known/oauth-authorization-server', [McpController::class, 'serverMetadata']);
    $r->get('/.well-known/oauth-authorization-server/mcp', [McpController::class, 'serverMetadata']);
    $r->add('OPTIONS', '/.well-known/{doc:oauth-protected-resource|oauth-authorization-server}', [McpController::class, 'preflight']);
    $r->add('OPTIONS', '/oauth/{acao:token|registrar|revogar}', [McpController::class, 'preflight']);
    $r->get('/oauth/autorizar', [OAuthController::class, 'authorize']);
    $r->post('/oauth/autorizar', [OAuthController::class, 'decide']);
    $r->post('/oauth/token', [OAuthController::class, 'token']);
    $r->post('/oauth/registrar', [OAuthController::class, 'register']);
    $r->post('/oauth/revogar', [OAuthController::class, 'revoke']);
    $r->get('/conectar-assistente', [OAuthController::class, 'help']);
    $r->get('/meu-perfil/assistentes', [OAuthController::class, 'connections']);
    $r->post('/meu-perfil/assistentes/{id:\d+}/desconectar', [OAuthController::class, 'disconnect']);

    // Operação (PRD 18.4)
    $r->get('/saude', [HealthController::class, 'health']);
    $r->get('/_diag', [HealthController::class, 'diagnostics']);
    $r->get('/operacao', [OpsController::class, 'index']);
};

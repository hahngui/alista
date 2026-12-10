<?php
declare(strict_types=1);

use App\Controllers\AuthController;
use App\Controllers\FamilyController;
use App\Controllers\HealthController;
use App\Controllers\HomeController;
use App\Controllers\InviteController;
use App\Controllers\ProfileController;
use App\Core\Router;

/** Todas as rotas da aplicação. Agrupe por área do PRD (4.1). */
return static function (Router $r): void {
    $r->get('/', [HomeController::class, 'index']);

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
    $r->post('/meu-perfil/tamanhos/{id:\d+}', [ProfileController::class, 'addSize']);
    $r->post('/meu-perfil/tamanhos/{id:\d+}/{size:\d+}/remover', [ProfileController::class, 'removeSize']);
    $r->get('/meu-perfil/perfis', [ProfileController::class, 'managed']);
    $r->post('/meu-perfil/perfis', [ProfileController::class, 'createManaged']);
    $r->post('/meu-perfil/perfis/atuar', [ProfileController::class, 'act']);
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

    // Operação (PRD 18.4)
    $r->get('/saude', [HealthController::class, 'health']);
    $r->get('/_diag', [HealthController::class, 'diagnostics']);
};

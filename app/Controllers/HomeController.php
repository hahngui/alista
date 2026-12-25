<?php
declare(strict_types=1);

namespace App\Controllers;

use App\Core\Request;
use App\Core\Response;
use App\Core\Session;
use App\Services\GroupService;

final class HomeController extends Controller
{
    /** Página pública; com sessão válida vai direto ao Início. */
    public function index(Request $request): Response
    {
        if ($this->auth()->accountId() !== null) {
            return Response::redirect('/inicio');
        }
        $base = rtrim((string) $this->c->get(\App\Core\Config::class)->get('app.url', ''), '/');
        return $this->view('pages/landing', ['title' => 'A Lista · Seu app de desejos e presentes', 'og' => [
            'title' => 'A Lista · Seu app de desejos e presentes',
            'description' => 'Peça o que você quer. Sua família combina os presentes entre si e guarda a surpresa.',
            'image' => $base . TeaseController::FALLBACK_IMAGE,
            'url' => $base . '/',
        ]], layout: 'public');
    }

    /** U28: ajuda pública, funciona com ou sem login. */
    public function help(Request $request): Response
    {
        return $this->view('pages/ajuda', ['title' => 'Ajuda · A Lista', 'loggedIn' => $this->auth()->accountId() !== null], layout: 'public');
    }

    /**
     * Início (PRD 4.1 e 4.3). Primeiro uso sem grupo: criar grupo ou organizar desejos privados.
     * Pedido pendente: mostra a espera. Após aprovação: "Adicionar meus desejos" e "Ver a família".
     * Próximas datas (PRD 9) nos próximos 60 dias.
     */
    public function inicio(Request $request): Response
    {
        $account = $this->account($request);
        $groups = $this->c->get(GroupService::class)->groupsFor($account);
        $session = $this->c->get(Session::class);
        $welcome = (bool) $session->get('_welcome', false);
        $session->forget('_welcome');
        return $this->page('pages/inicio', 'inicio', [
            'title' => 'Início',
            'approved' => array_values(array_filter($groups, static fn ($g) => $g['status'] === 'approved')),
            'pending' => array_values(array_filter($groups, static fn ($g) => $g['status'] === 'pending')),
            'welcome' => $welcome,
            'people' => $this->c->get(\App\Policies\ProfilePolicy::class)->giftableProfiles($account),
            // U17: retomar o último rascunho do perfil em uso direto do Início.
            'lastDraft' => $this->c->get(\App\Core\Database::class)->one(
                "SELECT id, title FROM wishes WHERE profile_id = ? AND status = 'draft' ORDER BY content_updated_at DESC, id DESC LIMIT 1",
                [$this->auth()->actingProfileId()],
            ),
            'upcoming' => array_slice($this->c->get(\App\Services\OccasionService::class)->upcoming($account, 60), 0, 4),
        ]);
    }
}

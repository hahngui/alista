<?php
declare(strict_types=1);

namespace App\Controllers;

use App\Core\Database;
use App\Core\HttpException;
use App\Core\Request;
use App\Core\Response;
use App\Core\Session;
use App\Services\GroupService;

/**
 * Convite de grupo (PRD 3.3, 4.3, CA-05). Antes de entrar mostra só o nome do grupo.
 * Desde 19/12/2026 quem tem o link entra na hora, sem aprovação: quem toca "Entrar no grupo"
 * sem estar logado confirma o e-mail e volta já participando.
 * Página não indexável; a prévia em mensageiros é genérica (sem og: do grupo).
 */
final class InviteController extends Controller
{
    public function show(Request $request): Response
    {
        $token = (string) $request->param('token');
        $groups = $this->c->get(GroupService::class);
        $inv = $groups->inspectInvitation($token);
        $data = ['title' => 'Convite · A Lista', 'state' => $inv['state'], 'token' => $token, 'noindex' => true];
        if ($inv['state'] !== 'valid') {
            return $this->publicPage('invite/show', $data, $inv['state'] === 'invalid' ? 404 : 410);
        }
        $data['groupName'] = $inv['group_name'];
        $account = $this->auth()->accountId();
        if ($account === null) {
            // Preserva o contexto durante a verificação do e-mail.
            $s = $this->c->get(Session::class);
            $s->set(AuthController::RETURN, '/convite/' . $token);
            $s->set('_invite_name', $inv['group_name']);
            $s->set('_invite_join', $token);
            $data['membership'] = 'anonymous';
            return $this->publicPage('invite/show', $data);
        }
        $s = $this->c->get(Session::class);
        $s->forget('_invite_name');
        $status = $this->c->get(Database::class)->scalar('SELECT status FROM memberships WHERE group_id = ? AND account_id = ?', [$inv['group_id'], $account]);
        if ($s->get('_invite_join') === $token) {
            // Voltou do login depois de tocar "Entrar no grupo": entra sem pedir de novo.
            $s->forget('_invite_join');
            if ($status === 'approved') {
                return $this->back('/familia/grupos/' . $inv['group_id'], 'Você já participa de ' . $inv['group_name'] . '.', 'neutral');
            }
            $groups->requestJoin($account, $token);
            return Response::redirect('/familia/grupos/' . $inv['group_id'] . '?entrou=1');
        }
        $data['membership'] = $status === 'approved' ? 'approved' : 'none';
        $data['groupId'] = $inv['group_id'];
        return $this->publicPage('invite/show', $data);
    }

    public function request(Request $request): Response
    {
        $account = $this->account($request);
        $token = (string) $request->param('token');
        $groups = $this->c->get(GroupService::class);
        try {
            $groups->requestJoin($account, $token);
        } catch (HttpException $e) {
            if ($e->status !== 410) {
                throw $e;
            }
            return Response::redirect('/convite/' . $token);
        }
        $inv = $groups->inspectInvitation($token);
        return Response::redirect('/familia/grupos/' . $inv['group_id'] . '?entrou=1');
    }
}

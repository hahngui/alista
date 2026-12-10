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
 * Convite de grupo (PRD 3.3, 4.3, CA-01, CA-05). Antes da aprovação mostra só o nome do grupo e a
 * instrução de entrada. Página não indexável; a prévia em mensageiros é genérica (sem og: do grupo).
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
            $data['membership'] = 'anonymous';
            return $this->publicPage('invite/show', $data);
        }
        $this->c->get(Session::class)->forget('_invite_name');
        $status = $this->c->get(Database::class)->scalar('SELECT status FROM memberships WHERE group_id = ? AND account_id = ?', [$inv['group_id'], $account]);
        $data['membership'] = $status ?? 'none';
        $data['groupId'] = $inv['group_id'];
        return $this->publicPage('invite/show', $data);
    }

    public function request(Request $request): Response
    {
        $account = $this->account($request);
        $token = (string) $request->param('token');
        try {
            $this->c->get(GroupService::class)->requestJoin($account, $token);
        } catch (HttpException $e) {
            if ($e->status !== 410) {
                throw $e;
            }
            return Response::redirect('/convite/' . $token);
        }
        return Response::redirect('/convite/' . $token);
    }
}

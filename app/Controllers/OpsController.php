<?php
declare(strict_types=1);

namespace App\Controllers;

use App\Core\Config;
use App\Core\HttpException;
use App\Core\Request;
use App\Core\Response;
use App\Services\OpsService;

/** Painel de operação, só para os e-mails em ops.operators (CA-69). Para os demais, a página não existe. */
final class OpsController extends Controller
{
    public function index(Request $request): Response
    {
        $this->account($request);
        $operators = array_map('mb_strtolower', (array) $this->c->get(Config::class)->get('ops.operators', []));
        if (!in_array(mb_strtolower((string) $this->auth()->email()), $operators, true)) {
            throw new HttpException(404, 'Página não encontrada.');
        }
        $resp = $this->page('operacao/index', 'meu-perfil', ['title' => 'Operação', 'report' => $this->c->get(OpsService::class)->report()]);
        $resp->headers['Cache-Control'] = 'no-store';
        return $resp;
    }
}

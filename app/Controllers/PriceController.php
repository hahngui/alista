<?php
declare(strict_types=1);

namespace App\Controllers;

use App\Core\HttpException;
use App\Core\Request;
use App\Core\Response;
use App\Core\Session;
use App\Services\PriceService;

/** Acompanhamento de preços (PRD 14). Privado da conta. */
final class PriceController extends Controller
{
    public function index(Request $request): Response
    {
        $account = $this->account($request);
        return $this->page('precos/index', 'meu-perfil', ['title' => 'Preços acompanhados', 'watches' => $this->c->get(PriceService::class)->mine($account)]);
    }

    public function createForm(Request $request): Response
    {
        $account = $this->account($request);
        $svc = $this->c->get(PriceService::class);
        $offer = $svc->offer($account, (int) ($request->query['oferta'] ?? 0));
        $s = $this->c->get(Session::class);
        $errors = (array) $s->get('_errors', []);
        $old = (array) $s->get('_old', []);
        $s->forget('_errors');
        $s->forget('_old');
        $current = $svc->existing($account, (int) $offer['id']);
        if ($current !== null && $old === []) {
            $old = ['mode' => $current['mode'], 'channel' => $current['channel'], 'percent' => $current['drop_percent'] ?? '10',
                'target' => $current['target_cents'] !== null ? number_format((int) $current['target_cents'] / 100, 2, ',', '.') : ''];
        }
        return $this->page('precos/novo', 'meu-perfil', [
            'title' => 'Acompanhar preço', 'offer' => $offer, 'latest' => $svc->latest($offer), 'errors' => $errors, 'old' => $old, 'watching' => $current !== null,
        ]);
    }

    public function create(Request $request): Response
    {
        $account = $this->account($request);
        $offerId = (int) $request->input('oferta', 0);
        $existed = $this->c->get(PriceService::class)->existing($account, $offerId) !== null;
        $r = $this->c->get(PriceService::class)->watch($account, $offerId, $request->body);
        if (!$r['ok']) {
            $s = $this->c->get(Session::class);
            $s->set('_errors', $r['errors']);
            $s->set('_old', array_diff_key($request->body, ['_csrf' => 1]));
            return Response::redirect('/precos/novo?oferta=' . $offerId);
        }
        return $this->back('/precos#acompanhamento-' . $r['id'], $existed ? 'Aviso atualizado.' : 'Pronto. Vamos consultar a loja uma vez por dia e avisar só você.');
    }

    public function act(Request $request): Response
    {
        $account = $this->account($request);
        $id = (int) $request->param('id');
        $svc = $this->c->get(PriceService::class);
        $msg = match ($request->param('acao')) {
            'pausar' => (function () use ($svc, $account, $id) { $svc->setActive($account, $id, false); return 'Acompanhamento pausado.'; })(),
            'retomar' => (function () use ($svc, $account, $id) { $svc->setActive($account, $id, true); return 'Acompanhamento retomado.'; })(),
            'remover' => (function () use ($svc, $account, $id) { $svc->remove($account, $id); return 'Acompanhamento removido.'; })(),
            default => throw new HttpException(404, 'Ação desconhecida.'),
        };
        return $this->back('/precos', $msg);
    }
}

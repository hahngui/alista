<?php
declare(strict_types=1);

namespace App\Controllers;

use App\Controllers\Concerns\ActsForProfile;
use App\Core\HttpException;
use App\Core\Request;
use App\Core\Response;
use App\Core\Session;
use App\Policies\WishPolicy;
use App\Services\DiscoveryService;
use App\Services\WishInput;
use App\Services\WishService;

/** Inspiração (PRD 6.2) e pesquisa de opções (PRD 6.3). */
final class DiscoveryController extends Controller
{
    use ActsForProfile;

    public function search(Request $request): Response
    {
        $account = $this->account($request);
        $wishId = (int) $request->param('id');
        @set_time_limit(60);
        $r = $this->c->get(DiscoveryService::class)->search($account, $wishId, (string) $request->input('modo', 'buy'));
        return Response::redirect('/pesquisas/' . $r['id']);
    }

    public function show(Request $request): Response
    {
        $account = $this->account($request);
        $svc = $this->c->get(DiscoveryService::class);
        $r = $svc->result($account, (int) $request->param('id'));
        $policy = $this->c->get(WishPolicy::class);
        $owner = $policy->canManageWish($account, $r['wish_id']);
        if (!$owner && !$policy->canViewAsGiver($account, $r['wish_id'])) {
            throw new HttpException(404, 'Pesquisa não encontrada.');
        }
        $wish = $this->c->get(\App\Core\Database::class)->one('SELECT id, title FROM wishes WHERE id = ?', [$r['wish_id']]);
        return $this->page('descobrir/opcoes', $owner ? 'minha-lista' : 'familia', [
            'title' => $r['mode'] === 'similar' ? 'Algo parecido' : 'Opções de compra',
            'search' => $r, 'wish' => $wish, 'owner' => $owner,
        ]);
    }

    /** Titular guarda uma opção como oferta do desejo; sem leitura confirmada, fica "a conferir". */
    public function addOption(Request $request): Response
    {
        $account = $this->account($request);
        $r = $this->c->get(DiscoveryService::class)->result($account, (int) $request->param('id'));
        $o = $r['results'][(int) $request->input('opcao', -1)] ?? null;
        if ($o === null || $r['mode'] !== 'buy') {
            throw new HttpException(404, 'Opção não encontrada.');
        }
        $this->c->get(WishService::class)->addOffer($account, $r['wish_id'], [
            'url' => $o['url'], 'merchant_name' => $o['merchant'], 'price_cents' => $o['price_cents'], 'currency' => $o['currency'],
            'price_kind' => $o['price_cents'] !== null ? 'exact' : 'to_check', 'price_condition' => $o['price_condition'] ?? 'regular',
            'to_confirm' => !$o['verified'], 'observed_at' => $o['checked_at'],
        ], 'search');
        return $this->back('/pesquisas/' . $r['id'], 'Loja adicionada ao desejo. Confira antes de comprar.');
    }

    public function inspiration(Request $request): Response
    {
        $ctx = $this->acting($request);
        $s = $this->c->get(Session::class);
        $result = ($request->query['ver'] ?? '') === 'ideias' ? $s->get('_inspiration') : null;
        $svc = $this->c->get(DiscoveryService::class);
        return $this->page('descobrir/inspiracao', 'minha-lista', [
            'title' => 'Ideias para sua lista',
            'result' => is_array($result) ? $result : null,
            'examples' => $svc->exampleIdeas(''),
            'aiAvailable' => $svc->aiAvailable(),
            'forName' => $ctx['profileRow']['kind'] === 'managed' ? (string) $ctx['profileRow']['display_name'] : null,
        ]);
    }

    public function suggest(Request $request): Response
    {
        $ctx = $this->acting($request);
        $answers = array_intersect_key($request->body, array_flip(['hobbies', 'replace', 'experiences', 'likes', 'budget']));
        $result = $this->c->get(DiscoveryService::class)->ideas($ctx['account'], array_map('strval', $answers));
        $this->c->get(Session::class)->set('_inspiration', $result);
        return Response::redirect('/minha-lista/inspiracao?ver=ideias#ideias');
    }

    /** Ideia vira rascunho editável; não é apresentada como produto real nem com preço. */
    public function adopt(Request $request): Response
    {
        $ctx = $this->acting($request);
        $title = mb_substr(WishInput::text($request->input('title', '')), 0, 120);
        if (mb_strlen($title) < 2) {
            return $this->back('/minha-lista/inspiracao', 'Escolha uma ideia.', 'error');
        }
        $type = in_array($request->input('type'), ['product', 'experience', 'idea'], true) ? (string) $request->input('type') : 'idea';
        // "Exemplo de cozinha." explica a tela, não o desejo: não vira texto que a família lê.
        $why = mb_substr(WishInput::text($request->input('why', '')), 0, 300);
        $why = str_starts_with($why, 'Exemplo de ') ? '' : $why;
        $id = $this->c->get(WishService::class)->createDraft($ctx['account'], $ctx['profile'], ['title' => $title, 'type' => $type, 'description' => $why], ['title']);
        $this->flash('Ideia guardada como rascunho. Ajuste do seu jeito e salve quando quiser.');
        return Response::redirect('/desejos/' . $id . '/editar');
    }
}

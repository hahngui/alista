<?php
declare(strict_types=1);

namespace App\Controllers;

use App\Controllers\Concerns\ActsForProfile;
use App\Core\Database;
use App\Core\HttpException;
use App\Core\Request;
use App\Core\Response;
use App\Policies\WishPolicy;
use App\Projections\WishProjection;
use App\Repositories\WishRepository;
use App\Services\Ai\AiGateway;
use App\Services\Import\ImportService;
use App\Services\MediaRejected;
use App\Services\MediaService;
use App\Services\UnitService;
use App\Services\WishInput;
use App\Services\WishService;

/** Detalhe, revisão/edição, autosave e ações do desejo (PRD 4.2 "Desejo", 5.3). */
final class WishController extends Controller
{
    use ActsForProfile;

    /** Detalhe: o papel vem da autorização no servidor, nunca de um seletor na tela. */
    public function show(Request $request): Response
    {
        $account = $this->account($request);
        $id = (int) $request->param('id');
        $policy = $this->c->get(WishPolicy::class);
        $db = $this->c->get(Database::class);
        $svc = $this->c->get(WishService::class);
        $media = $this->c->get(MediaService::class)->forWish($id);

        if ($policy->canManageWish($account, $id)) {
            $row = $svc->ownedWish($account, $id);
            if ($row['status'] === 'draft') {
                return Response::redirect('/desejos/' . $id . '/editar');
            }
            $ctx = $this->acting($request, (int) $row['profile_id']);
            $isManaged = $ctx['profileRow']['kind'] === 'managed';
            $giverView = null;
            if ($isManaged) {
                // Exceção explícita (PRD 3.1): responsável vê disponibilidade do perfil administrado,
                // sem identidade de quem reservou.
                $rows = $this->c->get(WishRepository::class)->listForGiver((int) $row['profile_id'], $account);
                foreach ($rows as $r) {
                    if ((int) $r['id'] === $id) {
                        $giverView = WishProjection::forGiver($r);
                    }
                }
            }
            return $this->page('desejo/dono', 'minha-lista', [
                'title' => $row['title'], 'isManaged' => $isManaged, 'profileName' => $ctx['profileRow']['display_name'],
                'wish' => WishProjection::forOwner($row) + ['main_media_id' => $row['main_media_id'], 'manual_price_cents' => $row['manual_price_cents'], 'manual_currency' => $row['manual_currency'], 'source_url' => $row['source_url'], 'variant_sku' => $row['variant_sku']],
                'offers' => $svc->offers($id), 'media' => $media, 'groups' => $this->groupNames($svc->sharedGroupIds($id)),
                'priceChecks' => $row['status'] === 'active' && $row['price_check'] && $row['manual_price_cents'] !== null ? [$row] : [], 'priceCheckReturn' => '/desejos/' . $id,
                'giverView' => $giverView, 'idem' => bin2hex(random_bytes(16)),
                'tease' => $row['status'] === 'active' ? [
                    'id' => 'desejo-' . $id, 'title' => 'Provocar pelo WhatsApp',
                    'scope' => 'Quem receber o link poderá ver seu primeiro nome, o nome e a foto só deste desejo, mesmo sem entrar no app. Preço, loja e quem escolheu nunca aparecem.',
                    'text' => 'Escolha uma frase. O WhatsApp abre com a mensagem e o link; a mensagem só vai quando você enviar por lá.',
                    'note' => 'Você continua sem saber se alguém escolheu.',
                    'preview' => '/p/' . $this->c->get(\App\Services\TeaseService::class)->token('d', $id),
                    'options' => $this->c->get(\App\Services\TeaseService::class)->wishOptions($id),
                ] : null,
            ]);
        }

        if (!$policy->canViewAsGiver($account, $id)) {
            throw new HttpException(404, 'Desejo não encontrado.');
        }
        $row = $db->one('SELECT profile_id FROM wishes WHERE id = ?', [$id]);
        $item = null;
        foreach ($this->c->get(WishRepository::class)->listForGiver((int) $row['profile_id'], $account) as $r) {
            if ((int) $r['id'] === $id) {
                $item = $r;
            }
        }
        if ($item === null) {
            throw new HttpException(404, 'Desejo não encontrado.');
        }
        $full = $db->one('SELECT main_media_id, variant_sku, manual_price_cents, manual_currency FROM wishes WHERE id = ?', [$id]);
        $recipient = $db->one('SELECT id, display_name, kind FROM profiles WHERE id = ?', [(int) $row['profile_id']]);
        $mine = $db->all(
            "SELECT r.id, r.status, r.occasion_id FROM reservations r JOIN wish_units u ON u.id = r.wish_unit_id
              WHERE u.wish_id = ? AND r.author_account_id = ? AND r.status IN ('reserved','purchased','delivered') ORDER BY r.id",
            [$id, $account],
        );
        return $this->page('desejo/familiar', 'familia', [
            'title' => $item['title'],
            'wish' => WishProjection::forGiver($item) + ['main_media_id' => $full['main_media_id'], 'variant_sku' => $full['variant_sku'], 'quantity_requested' => (int) $item['quantity_requested'] - (int) $item['quantity_received']],
            'manualPrice' => $full['manual_price_cents'] !== null ? \App\Services\Import\Money::format((int) $full['manual_price_cents'], (string) $full['manual_currency']) : null,
            'offers' => $svc->offers($id), 'media' => $media, 'recipient' => $recipient, 'mine' => \App\Services\ReservationService::grouped($mine),
            'isManager' => $this->c->get(\App\Policies\ProfilePolicy::class)->isManagerOf($account, (int) $row['profile_id']),
            'pools' => $this->c->get(\App\Services\CollectiveService::class)->forWish($account, $id),
            'idem' => bin2hex(random_bytes(16)),
        ]);
    }

    /** Revisão da importação e edição (rascunho ou publicado). */
    public function edit(Request $request): Response
    {
        $account = $this->account($request);
        $id = (int) $request->param('id');
        $svc = $this->c->get(WishService::class);
        $row = $svc->ownedWish($account, $id);
        if (!in_array($row['status'], ['draft', 'active'], true)) {
            return $this->back('/desejos/' . $id, 'Este desejo já saiu da lista. Para pedir outra vez, toque em "Quero de novo".', 'neutral');
        }
        $ctx = $this->acting($request, (int) $row['profile_id']);
        $import = $this->c->get(ImportService::class);
        $job = $import->jobForWish($account, $id);
        $errors = (array) $this->c->get(\App\Core\Session::class)->get('_errors', []);
        $old = (array) $this->c->get(\App\Core\Session::class)->get('_old', []);
        $this->c->get(\App\Core\Session::class)->forget('_errors');
        $this->c->get(\App\Core\Session::class)->forget('_old');
        $oldOffer = (array) $this->c->get(\App\Core\Session::class)->get('_old_offer', []);
        $this->c->get(\App\Core\Session::class)->forget('_old_offer');
        $audience = $row['status'] === 'draft' ? $svc->draftAudience($account, $row) : ['groups' => null, 'removed' => false];
        $repeated = isset($request->query['repetido']) ? $this->c->get(Database::class)->one('SELECT id, title, status FROM wishes WHERE id = ? AND profile_id = ?', [(int) $request->query['repetido'], (int) $row['profile_id']]) : null;
        if ($repeated === null && $row['status'] === 'draft' && $row['source_url']) {
            $d = $svc->findDuplicates((int) $row['profile_id'], $row['source_url'], $id);
            $repeated = $d[0] ?? null;
        }
        return $this->page('desejo/editar', 'minha-lista', [
            'title' => $row['status'] === 'draft' ? 'Revisar desejo' : 'Editar desejo',
            'volta' => preg_match('#^/minha-lista/lote/\d+$#', (string) ($request->query['volta'] ?? '')) ? (string) $request->query['volta'] : null,
            'wish' => $row, 'input' => ($old !== [] ? $old + ['is_favorite' => 0] : []) + WishService::inputFromRow($row), 'errors' => $errors,
            'job' => $job, 'candidates' => $job && $job['status'] === 'multiple' ? $import->candidates((int) $job['id']) : [],
            'evidence' => $import->evidence($id), 'edited' => WishService::editedList($row),
            'offers' => $svc->offers($id), 'media' => $this->c->get(MediaService::class)->forWish($id),
            'groups' => $svc->shareableGroups($account, (int) $row['profile_id']),
            // U02: rascunho lembra a escolha salva (null = ainda não escolheu → padrão de todos os grupos).
            'selectedGroups' => array_key_exists('groups', $old) || $old !== [] ? array_map('intval', (array) ($old['groups'] ?? [])) : ($row['status'] === 'draft' ? $audience['groups'] : $svc->sharedGroupIds($id)),
            'currentShares' => $row['status'] === 'draft' ? [] : $svc->sharedGroupIds($id),
            'audienceRemoved' => $audience['removed'],
            'aiAvailable' => $this->c->get(AiGateway::class)->available(), 'repeated' => $repeated, 'oldOffer' => $oldOffer,
            'isManaged' => $ctx['profileRow']['kind'] === 'managed', 'profileName' => $ctx['profileRow']['display_name'],
        ]);
    }

    /** Autosave do rascunho (JSON). */
    public function autosave(Request $request): Response
    {
        $account = $this->account($request);
        $fields = array_intersect_key($request->body, array_flip(['title', 'type', 'description', 'category', 'quantity', 'variant_size', 'variant_color', 'variant_model', 'variant_sku', 'alternatives', 'manual_price', 'manual_currency', 'source_url', 'is_favorite']));
        $version = isset($request->body['version']) ? (int) $request->body['version'] : null;
        // U02: "groups_sent" diferencia "não mexeu nos grupos" de "desmarcou todos".
        $groups = !empty($request->body['groups_sent']) ? array_map('intval', (array) ($request->body['groups'] ?? [])) : null;
        try {
            $r = $this->c->get(WishService::class)->saveDraft($account, (int) $request->param('id'), $fields, $version, $groups);
        } catch (HttpException $e) {
            return $this->json(['ok' => false, 'saved' => false, 'message' => $e->getMessage()], $e->status);
        }
        // U03: "saved" = tudo aceito. Com erro de campo, o resto foi gravado e o campo recusado manteve o valor anterior.
        return $this->json(['ok' => true, 'saved' => $r['errors'] === [], 'version' => $r['version'], 'errors' => $r['errors']]);
    }

    /** Salvar desejo (publica um rascunho ou grava a edição). */
    public function save(Request $request): Response
    {
        $account = $this->account($request);
        $id = (int) $request->param('id');
        $body = $request->body;
        $body['groups'] = (array) ($body['groups'] ?? []);
        $before = $this->c->get(WishService::class)->ownedWish($account, $id);
        if (!in_array($before['status'], ['draft', 'active'], true)) {
            return $this->back('/desejos/' . $id, 'Este desejo já saiu da lista, então a edição não foi salva.', 'error');
        }
        // Quem veio de "Vários links" volta para lá e segue revisando os outros.
        $batch = preg_match('#^/minha-lista/lote/\d+$#', (string) ($body['volta'] ?? '')) ? (string) $body['volta'] : null;
        $session = $this->c->get(\App\Core\Session::class);
        $backWithErrors = function (array $errors, string $message) use ($session, $body, $id, $batch): Response {
            $session->set('_errors', $errors);
            $session->set('_old', array_diff_key($body, ['_csrf' => 1, 'version' => 1]));
            $this->flash($message, 'error');
            return Response::redirect('/desejos/' . $id . '/editar' . ($batch !== null ? '?volta=' . $batch : '') . '#erros');
        };
        try {
            if (($body['intent'] ?? '') === 'draft') {
                $fields = array_diff_key($body, ['groups' => 1, '_csrf' => 1, 'intent' => 1, '_idem' => 1, 'version' => 1, 'groups_sent' => 1, 'volta' => 1]);
                if (WishInput::text($fields['title'] ?? '') === '') {
                    unset($fields['title']); // sem nome ainda: guarda o resto em vez de prender a pessoa na tela
                }
                $r = $this->c->get(WishService::class)->saveDraft($account, $id, $fields, null, $body['groups']);
                if ($r['errors'] !== []) {
                    // U03: nunca diz "salvo" quando um campo foi recusado; o resto já está gravado.
                    return $backWithErrors($r['errors'], 'Revise o que está marcado. Os outros campos foram salvos.');
                }
                $this->flash('Rascunho salvo. Ele continua só para você.');
                return Response::redirect($batch ?? '/minha-lista?ver=draft');
            }
            $r = $this->c->get(WishService::class)->save($account, $id, $body);
        } catch (HttpException $e) {
            if ($e->status !== 409) {
                throw $e;
            }
            return $backWithErrors(['version' => $e->getMessage()], 'Há outra versão deste rascunho. Confira antes de salvar; o que você escreveu continua na tela.');
        }
        if (!$r['ok']) {
            $this->c->get(\App\Core\Session::class)->set('_errors', $r['errors']);
            $this->c->get(\App\Core\Session::class)->set('_old', array_diff_key($body, ['_csrf' => 1]));
            return Response::redirect('/desejos/' . $id . '/editar' . ($batch !== null ? '?volta=' . $batch : '') . '#erros');
        }
        // Quem salvou viu o preço na tela: não pede para conferir de novo.
        $this->c->get(WishService::class)->confirmPrice($account, $id);
        $after = (string) $this->c->get(Database::class)->scalar('SELECT status FROM wishes WHERE id = ?', [$id]);
        $this->flash(match (true) {
            $after === 'archived' => 'Desejo tirado de todos os grupos. Ele saiu da lista e ficou em Arquivados.',
            $after === 'received' => 'Tudo recebido. O desejo foi para Recebidos.',
            $before['status'] === 'active' => 'Alterações salvas.',
            $body['groups'] !== [] => 'Desejo salvo e compartilhado com os grupos escolhidos.',
            default => 'Desejo salvo só para você. Nenhum grupo vê ainda.',
        });
        return Response::redirect($batch ?? '/desejos/' . $id);
    }

    public function favorite(Request $request): Response
    {
        $account = $this->account($request);
        $on = !empty($request->input('on'));
        $id = (int) $request->param('id');
        $this->c->get(WishService::class)->toggleFavorite($account, $id, $on);
        if ($request->wantsJson()) {
            $saved = (bool) $this->c->get(Database::class)->scalar('SELECT is_favorite FROM wishes WHERE id = ?', [$id]);
            return $this->json(['ok' => true, 'favorite' => $saved]);
        }
        $this->flash($on ? 'Marcado como “quero muito”.' : 'Tirado dos “quero muito”.');
        return Response::redirect(self::safeReturn($request->input('volta'), '/desejos/' . $id));
    }

    /** "Está certo" no pedido "Confira o preço". */
    public function confirmPrice(Request $request): Response
    {
        $id = (int) $request->param('id');
        $this->c->get(WishService::class)->confirmPrice($this->account($request), $id);
        $this->flash('Preço confirmado.');
        return Response::redirect(self::safeReturn($request->input('volta'), '/desejos/' . $id));
    }

    public function receive(Request $request): Response
    {
        $account = $this->account($request);
        $id = (int) $request->param('id');
        $this->c->get(UnitService::class)->receive($account, $id, max(1, (int) $request->input('quantidade', 1)));
        $this->flash('Recebimento registrado. Obrigado por manter a lista em dia.');
        return Response::redirect('/desejos/' . $id);
    }

    public function archive(Request $request): Response
    {
        $account = $this->account($request);
        $this->c->get(UnitService::class)->archive($account, (int) $request->param('id'));
        $this->flash('Desejo tirado da lista. Ele ficou guardado em Arquivados.');
        return Response::redirect('/minha-lista');
    }

    public function discard(Request $request): Response
    {
        $account = $this->account($request);
        $this->c->get(WishService::class)->deleteDraft($account, (int) $request->param('id'));
        $this->flash('Rascunho descartado.');
        return Response::redirect('/minha-lista');
    }

    /** "Quero de novo" e "Copiar para minha lista": cria rascunho novo, sem histórico. */
    public function copy(Request $request): Response
    {
        $ctx = $this->acting($request);
        $new = $this->c->get(WishService::class)->copy($ctx['account'], (int) $request->param('id'), $ctx['profile']);
        $this->flash('Criamos um rascunho com esses dados. Revise e salve.');
        return Response::redirect('/desejos/' . $new . '/editar');
    }

    /** Foto do desejo. Com JS chega por fetch (JSON) e a tela não recarrega, para não perder texto em edição (U04). */
    public function uploadImage(Request $request): Response
    {
        $account = $this->account($request);
        $id = (int) $request->param('id');
        $json = $request->wantsJson();
        $fail = function (string $message, int $status) use ($json, $id): Response {
            if ($json) {
                return $this->json(['ok' => false, 'message' => $message], $status);
            }
            $this->flash($message, 'error');
            return Response::redirect('/desejos/' . $id . '/editar#imagens');
        };
        $wish = $this->c->get(WishService::class)->ownedWish($account, $id);
        $svc = $this->c->get(MediaService::class);
        $file = $_FILES['imagem'] ?? null;
        if (!is_array($file) || ($file['error'] ?? 1) !== UPLOAD_ERR_OK || !is_uploaded_file($file['tmp_name'])) {
            return $fail('Escolha uma foto JPG, PNG ou WebP de até 5 MB.', 422);
        }
        $existing = $svc->forWish($id);
        if (count($existing) >= 1 + MediaService::MAX_GALLERY) {
            return $fail('Cada desejo pode ter uma foto principal e até cinco adicionais.', 422);
        }
        try {
            $m = $svc->store($account, (string) file_get_contents($file['tmp_name']));
        } catch (MediaRejected $e) {
            return $fail($e->getMessage(), 422);
        }
        $isMain = $wish['main_media_id'] === null;
        $svc->attach($m['id'], $id, $account, $isMain ? 'main' : 'gallery', count($existing));
        if ($isMain) {
            $this->c->get(Database::class)->run('UPDATE wishes SET main_media_id = ? WHERE id = ?', [$m['id'], $id]);
        }
        if ($json) {
            return $this->json(['ok' => true, 'media' => ['id' => (int) $m['id'], 'main' => $isMain, 'count' => count($existing) + 1]]);
        }
        $this->flash('Foto adicionada.');
        return Response::redirect('/desejos/' . $id . '/editar#imagens');
    }

    public function imageAction(Request $request): Response
    {
        $account = $this->account($request);
        $id = (int) $request->param('id');
        $mediaId = (int) $request->param('media');
        $this->c->get(WishService::class)->ownedWish($account, $id);
        $db = $this->c->get(Database::class);
        $m = $db->one('SELECT id FROM media WHERE id = ? AND wish_id = ? AND deleted_at IS NULL', [$mediaId, $id]);
        if ($m === null) {
            throw new HttpException(404, 'Imagem não encontrada.');
        }
        if ($request->param('acao') === 'principal') {
            $db->transaction(static function (Database $db) use ($id, $mediaId): void {
                $db->run("UPDATE media SET role = 'gallery' WHERE wish_id = ? AND role = 'main'", [$id]);
                $db->run("UPDATE media SET role = 'main' WHERE id = ?", [$mediaId]);
                $db->run('UPDATE wishes SET main_media_id = ? WHERE id = ?', [$mediaId, $id]);
            });
        } else {
            $this->c->get(MediaService::class)->softDelete($mediaId);
            $next = $db->scalar("SELECT id FROM media WHERE wish_id = ? AND deleted_at IS NULL AND role IN ('main','gallery') ORDER BY position, id LIMIT 1", [$id]);
            $db->run('UPDATE wishes SET main_media_id = ? WHERE id = ? AND (main_media_id = ? OR main_media_id IS NULL)', [$next, $id, $mediaId]);
            if ($next) {
                $db->run("UPDATE media SET role = 'main' WHERE id = ? AND NOT EXISTS (SELECT 1 FROM (SELECT id FROM media WHERE wish_id = ? AND role = 'main' AND deleted_at IS NULL) x)", [$next, $id]);
            }
        }
        $this->flash($request->param('acao') === 'principal' ? 'Foto principal trocada.' : 'Foto tirada.');
        return Response::redirect('/desejos/' . $id . '/editar#imagens');
    }

    public function addOffer(Request $request): Response
    {
        $account = $this->account($request);
        $id = (int) $request->param('id');
        $url = WishInput::completeUrl(trim((string) $request->input('offer_url', '')));
        $price = trim((string) $request->input('offer_price', ''));
        $currency = \App\Services\Import\Money::normalizeCurrency((string) $request->input('offer_currency', 'BRL')) ?? 'BRL';
        $cents = $price === '' ? null : \App\Services\Import\Money::toCents($price, $currency);
        $fail = function (string $message) use ($request, $id): Response {
            $this->c->get(\App\Core\Session::class)->set('_old_offer', array_map('strval', array_filter(array_intersect_key($request->body, ['offer_url' => 1, 'offer_price' => 1, 'offer_store' => 1]), 'is_scalar')));
            return $this->back('/desejos/' . $id . '/editar#onde-comprar', $message, 'error');
        };
        if ($price !== '' && ($cents === null || $cents <= 0)) {
            return $fail('Digite o preço como 149,90 ou deixe em branco.');
        }
        try {
            (new \App\Services\Http\UrlGuard())->parse($url);
        } catch (\App\Services\Http\BlockedUrl) {
            return $fail('Esse link não parece completo. Copie o endereço da página da loja e cole de novo.');
        }
        $this->c->get(WishService::class)->addOffer($account, $id, [
            'url' => $url, 'price_cents' => $cents, 'currency' => $cents !== null ? $currency : null,
            'price_kind' => $cents !== null ? 'exact' : 'unknown', 'merchant_name' => WishInput::text($request->input('offer_store', '')) ?: null,
        ], 'manual', empty($this->c->get(WishService::class)->offers($id)));
        $this->flash('Loja adicionada.');
        return Response::redirect('/desejos/' . $id . '/editar#onde-comprar');
    }

    public function removeOffer(Request $request): Response
    {
        $account = $this->account($request);
        $id = (int) $request->param('id');
        $this->c->get(WishService::class)->removeOffer($account, $id, (int) $request->param('offer'));
        $this->flash('Loja tirada.');
        return Response::redirect('/desejos/' . $id . '/editar#onde-comprar');
    }

    /** @param list<int> $ids @return list<string> */
    private function groupNames(array $ids): array
    {
        if ($ids === []) {
            return [];
        }
        return array_column($this->c->get(Database::class)->all('SELECT name FROM family_groups WHERE id IN (' . implode(',', array_map('intval', $ids)) . ') ORDER BY name'), 'name');
    }
}

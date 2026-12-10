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
                'giverView' => $giverView, 'idem' => bin2hex(random_bytes(16)),
                'tease' => $row['status'] === 'active' ? [
                    'id' => 'desejo-' . $id, 'title' => 'Provocar pelo WhatsApp',
                    'text' => 'Escolha a frase. O WhatsApp abre com a mensagem e o link pronto; é só escolher para quem mandar.',
                    'note' => 'Quem receber vê a foto e o nome deste desejo, mesmo sem conta. Você continua sem saber se alguém escolheu.',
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
            "SELECT r.id, r.status FROM reservations r JOIN wish_units u ON u.id = r.wish_unit_id
              WHERE u.wish_id = ? AND r.author_account_id = ? AND r.status IN ('reserved','purchased','delivered') ORDER BY r.id",
            [$id, $account],
        );
        return $this->page('desejo/familiar', 'familia', [
            'title' => $item['title'],
            'wish' => WishProjection::forGiver($item) + ['main_media_id' => $full['main_media_id'], 'variant_sku' => $full['variant_sku'], 'quantity_requested' => (int) $item['quantity_requested'] - (int) $item['quantity_received']],
            'manualPrice' => $full['manual_price_cents'] !== null ? \App\Services\Import\Money::format((int) $full['manual_price_cents'], (string) $full['manual_currency']) : null,
            'offers' => $svc->offers($id), 'media' => $media, 'recipient' => $recipient, 'mine' => $mine,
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
        $ctx = $this->acting($request, (int) $row['profile_id']);
        $import = $this->c->get(ImportService::class);
        $job = $import->jobForWish($account, $id);
        $errors = (array) $this->c->get(\App\Core\Session::class)->get('_errors', []);
        $old = (array) $this->c->get(\App\Core\Session::class)->get('_old', []);
        $this->c->get(\App\Core\Session::class)->forget('_errors');
        $this->c->get(\App\Core\Session::class)->forget('_old');
        $repeated = isset($request->query['repetido']) ? $this->c->get(Database::class)->one('SELECT id, title FROM wishes WHERE id = ? AND profile_id = ?', [(int) $request->query['repetido'], (int) $row['profile_id']]) : null;
        if ($repeated === null && $row['status'] === 'draft' && $row['source_url']) {
            $d = $svc->findDuplicates((int) $row['profile_id'], $row['source_url'], $id);
            $repeated = $d[0] ?? null;
        }
        return $this->page('desejo/editar', 'minha-lista', [
            'title' => $row['status'] === 'draft' ? 'Revisar desejo' : 'Editar desejo',
            'wish' => $row, 'input' => $old + WishService::inputFromRow($row), 'errors' => $errors,
            'job' => $job, 'candidates' => $job && $job['status'] === 'multiple' ? $import->candidates((int) $job['id']) : [],
            'evidence' => $import->evidence($id), 'edited' => WishService::editedList($row),
            'offers' => $svc->offers($id), 'media' => $this->c->get(MediaService::class)->forWish($id),
            'groups' => $svc->shareableGroups($account, (int) $row['profile_id']),
            'selectedGroups' => $old['groups'] ?? ($row['status'] === 'draft' ? [] : $svc->sharedGroupIds($id)),
            'aiAvailable' => $this->c->get(AiGateway::class)->available(), 'repeated' => $repeated,
            'isManaged' => $ctx['profileRow']['kind'] === 'managed', 'profileName' => $ctx['profileRow']['display_name'],
        ]);
    }

    /** Autosave do rascunho (JSON). */
    public function autosave(Request $request): Response
    {
        $account = $this->account($request);
        $fields = array_intersect_key($request->body, array_flip(['title', 'type', 'description', 'category', 'quantity', 'variant_size', 'variant_color', 'variant_model', 'variant_sku', 'alternatives', 'manual_price', 'manual_currency', 'source_url', 'is_favorite']));
        $version = isset($request->body['version']) ? (int) $request->body['version'] : null;
        try {
            $r = $this->c->get(WishService::class)->saveDraft($account, (int) $request->param('id'), $fields, $version);
        } catch (HttpException $e) {
            return $this->json(['ok' => false, 'message' => $e->getMessage()], $e->status);
        }
        return $this->json(['ok' => true, 'version' => $r['version'], 'errors' => $r['errors']]);
    }

    /** Salvar desejo (publica um rascunho ou grava a edição). */
    public function save(Request $request): Response
    {
        $account = $this->account($request);
        $id = (int) $request->param('id');
        $body = $request->body;
        $body['groups'] = (array) ($body['groups'] ?? []);
        if (($body['intent'] ?? '') === 'draft') {
            $this->c->get(WishService::class)->saveDraft($account, $id, array_diff_key($body, ['groups' => 1, '_csrf' => 1, 'intent' => 1, '_idem' => 1]));
            $this->flash('Rascunho salvo. Ele continua só para você.');
            return Response::redirect('/minha-lista?ver=draft');
        }
        $r = $this->c->get(WishService::class)->save($account, $id, $body);
        if (!$r['ok']) {
            $this->c->get(\App\Core\Session::class)->set('_errors', $r['errors']);
            $this->c->get(\App\Core\Session::class)->set('_old', array_diff_key($body, ['_csrf' => 1]));
            return Response::redirect('/desejos/' . $id . '/editar#erros');
        }
        $this->flash($body['groups'] ? 'Desejo salvo e compartilhado com os grupos escolhidos.' : 'Desejo salvo. Ele ainda não está em nenhum grupo.');
        return Response::redirect('/desejos/' . $id);
    }

    public function favorite(Request $request): Response
    {
        $account = $this->account($request);
        $on = !empty($request->input('on'));
        $this->c->get(WishService::class)->toggleFavorite($account, (int) $request->param('id'), $on);
        return $request->wantsJson() ? $this->json(['ok' => true, 'favorite' => $on]) : Response::redirect('/desejos/' . (int) $request->param('id'));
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
        $this->flash('Desejo arquivado. Ele saiu da lista da família e fica no seu histórico.');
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

    public function uploadImage(Request $request): Response
    {
        $account = $this->account($request);
        $id = (int) $request->param('id');
        $wish = $this->c->get(WishService::class)->ownedWish($account, $id);
        $svc = $this->c->get(MediaService::class);
        $file = $_FILES['imagem'] ?? null;
        if (!is_array($file) || ($file['error'] ?? 1) !== UPLOAD_ERR_OK || !is_uploaded_file($file['tmp_name'])) {
            $this->flash('Escolha uma imagem JPEG, PNG ou WebP de até 5 MB.', 'error');
            return Response::redirect('/desejos/' . $id . '/editar#imagens');
        }
        $existing = $svc->forWish($id);
        if (count($existing) >= 1 + MediaService::MAX_GALLERY) {
            $this->flash('Cada desejo pode ter uma imagem principal e até cinco adicionais.', 'error');
            return Response::redirect('/desejos/' . $id . '/editar#imagens');
        }
        try {
            $m = $svc->store($account, (string) file_get_contents($file['tmp_name']));
        } catch (MediaRejected $e) {
            $this->flash($e->getMessage(), 'error');
            return Response::redirect('/desejos/' . $id . '/editar#imagens');
        }
        $isMain = $wish['main_media_id'] === null;
        $svc->attach($m['id'], $id, $account, $isMain ? 'main' : 'gallery', count($existing));
        if ($isMain) {
            $this->c->get(Database::class)->run('UPDATE wishes SET main_media_id = ? WHERE id = ?', [$m['id'], $id]);
        }
        $this->flash('Imagem adicionada.');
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
        return Response::redirect('/desejos/' . $id . '/editar#imagens');
    }

    public function addOffer(Request $request): Response
    {
        $account = $this->account($request);
        $id = (int) $request->param('id');
        $url = trim((string) $request->input('offer_url', ''));
        try {
            (new \App\Services\Http\UrlGuard())->parse($url);
        } catch (\App\Services\Http\BlockedUrl) {
            $this->flash('Cole um link completo de loja, começando com https://', 'error');
            return Response::redirect('/desejos/' . $id . '/editar#onde-comprar');
        }
        $price = trim((string) $request->input('offer_price', ''));
        $currency = \App\Services\Import\Money::normalizeCurrency((string) $request->input('offer_currency', 'BRL')) ?? 'BRL';
        $cents = $price === '' ? null : (\ALista\Mask::moedaParaFloat($price) !== null ? (int) round(\ALista\Mask::moedaParaFloat($price) * 100) : null);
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

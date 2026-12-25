<?php
declare(strict_types=1);

namespace App\Services;

use App\Core\Database;
use App\Core\HttpException;
use App\Policies\WishPolicy;
use App\Services\Import\Money;

/**
 * Cadastro e organização de desejos (PRD 5.3, 5.5, 7, RF-04, RF-05).
 * - Importar e começar a digitar criam rascunho privado; publicar exige grupos escolhidos.
 * - Rascunhos são salvos no servidor com versão (autosave); nada é publicado em silêncio.
 * - Conteúdo é separado de atividade de reserva: content_updated_at só muda com edição.
 * Quantidade, recebimento e arquivamento de desejos ativos passam pelo UnitService (E3).
 */
final class WishService
{
    public function __construct(
        private Database $db,
        private WishPolicy $policy,
        private ?UnitService $units = null,
        private int $maxQuantity = 99,
        private ?MediaService $media = null,
    ) {
    }

    /** Cria um rascunho privado. Título e tipo bastam (PRD 7). */
    public function createDraft(int $accountId, int $profileId, array $input, array $editedFields = []): int
    {
        $this->assertCanManage($accountId, $profileId);
        [$d] = WishInput::validate($input + ['title' => 'Novo desejo'], $this->maxQuantity);
        if (mb_strlen($d['title']) < 2) {
            $d['title'] = 'Novo desejo';
        }
        return $this->db->transaction(function (Database $db) use ($accountId, $profileId, $d, $editedFields): int {
            $id = $db->insert(
                'INSERT INTO wishes (profile_id, author_account_id, type, status, title, description, category, quantity_requested,
                    variant_size, variant_color, variant_model, variant_sku, alternatives, is_favorite, manual_price_cents, manual_currency,
                    source_url, source_url_hash, user_edited_fields)
                 VALUES (?, ?, ?, \'draft\', ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)',
                [$profileId, $accountId, $d['type'], $d['title'], $d['description'], $d['category'], $d['quantity'],
                    $d['variant_size'], $d['variant_color'], $d['variant_model'], $d['variant_sku'], $d['alternatives'], $d['is_favorite'],
                    $d['manual_price_cents'], $d['manual_currency'], $d['source_url'], WishInput::urlHash($d['source_url']),
                    $editedFields ? implode(',', array_unique($editedFields)) : null],
            );
            for ($i = 1; $i <= $d['quantity']; $i++) {
                $db->run('INSERT INTO wish_units (wish_id, seq) VALUES (?, ?)', [$id, $i]);
            }
            return $id;
        });
    }

    /**
     * Autosave do rascunho. Devolve a nova versão. Versão desatualizada (outra aba) → 409.
     * Campos enviados viram "editados pelo usuário": o enriquecimento não os sobrescreve.
     * U03: campo recusado não apaga o valor válido anterior (o erro volta para a tela, que mantém o que foi digitado);
     * a versão é conferida na própria gravação (UPDATE condicional), não só antes.
     * U02: $groups guarda a intenção de "quem vai ver" (null = não enviado; [] = nenhum grupo), sem dar acesso.
     * @param list<int>|null $groups
     * @return array{version:int, errors:array<string,string>}
     */
    public function saveDraft(int $accountId, int $wishId, array $input, ?int $expectedVersion = null, ?array $groups = null): array
    {
        $wish = $this->ownedWish($accountId, $wishId);
        if ($wish['status'] !== 'draft') {
            throw new HttpException(409, 'Esse desejo já foi publicado. Abra a edição para alterar.');
        }
        if ($expectedVersion !== null && $expectedVersion !== (int) $wish['draft_version']) {
            throw new HttpException(409, 'Há outra versão deste rascunho, salva em outra janela.');
        }
        [$d, $errors] = WishInput::validate($input + self::inputFromRow($wish), $this->maxQuantity);
        unset($errors['groups']);
        // Rascunho aceita valores parciais: campo recusado mantém o valor que já estava salvo.
        $keep = [
            'title' => ['title'], 'description' => ['description'], 'quantity' => ['quantity'], 'source_url' => ['source_url'],
            'manual_price' => ['manual_price_cents', 'manual_currency'], 'variant_size' => ['variant_size'], 'variant_color' => ['variant_color'],
            'variant_model' => ['variant_model'], 'variant_sku' => ['variant_sku'], 'type' => ['type'],
        ];
        foreach ($errors as $field => $_) {
            foreach ($keep[$field] ?? [] as $col) {
                $d[$col] = $col === 'quantity' ? (int) $wish['quantity_requested'] : $wish[$col];
            }
        }
        $sent = array_diff(array_intersect(array_keys($input), ['title', 'description', 'category', 'variant_size', 'variant_color', 'variant_model', 'variant_sku', 'manual_price', 'type', 'alternatives', 'quantity']), array_keys($errors));
        $edited = array_unique(array_merge(self::editedList($wish), array_map(static fn ($f) => $f === 'manual_price' ? 'manual_price_cents' : $f, $sent)));
        $audience = $groups === null ? $wish['draft_groups'] : implode(',', array_values(array_unique(array_map('intval', $groups))));
        $version = (int) $wish['draft_version'];
        $this->db->transaction(function (Database $db) use ($wishId, $d, $edited, $wish, $version, $audience): void {
            $n = $db->run(
                'UPDATE wishes SET type = ?, title = ?, description = ?, category = ?, variant_size = ?, variant_color = ?, variant_model = ?,
                    variant_sku = ?, alternatives = ?, is_favorite = ?, manual_price_cents = ?, manual_currency = ?, source_url = ?, source_url_hash = ?,
                    quantity_requested = ?, user_edited_fields = ?, draft_groups = ?, draft_version = draft_version + 1, content_updated_at = UTC_TIMESTAMP(6)
                 WHERE id = ? AND status = \'draft\' AND draft_version = ?',
                [$d['type'], $d['title'], $d['description'], $d['category'], $d['variant_size'], $d['variant_color'], $d['variant_model'],
                    $d['variant_sku'], $d['alternatives'], $d['is_favorite'], $d['manual_price_cents'], $d['manual_currency'], $d['source_url'],
                    WishInput::urlHash($d['source_url']), $d['quantity'], implode(',', $edited) ?: null, $audience, $wishId, $version],
            )->rowCount();
            if ($n === 0) {
                throw new HttpException(409, 'Há outra versão deste rascunho, salva em outra janela.');
            }
            $this->syncDraftUnits($db, $wishId, $d['quantity']);
            if ($d['source_url'] !== $wish['source_url']) {
                // A loja lida era do link antigo: não pode ir para a família junto do novo.
                $db->run("DELETE FROM offers WHERE wish_id = ? AND source = 'import'", [$wishId]);
                // Trocar o link invalida resultados de importação anteriores (PRD 5.3).
                $db->run("UPDATE import_jobs SET version = version + 1, status = IF(status IN ('done','failed','blocked','cancelled'), status, 'cancelled') WHERE wish_id = ?", [$wishId]);
            }
        });
        return ['version' => $version + 1, 'errors' => $errors];
    }

    /**
     * Grupos escolhidos no rascunho (U02), já conferidos contra os grupos permitidos agora.
     * null = a pessoa ainda não escolheu. 'removed' indica grupos que deixaram de ser permitidos.
     * @return array{groups:?list<int>, removed:bool}
     */
    public function draftAudience(int $accountId, array $wish): array
    {
        if ($wish['draft_groups'] === null) {
            return ['groups' => null, 'removed' => false];
        }
        $chosen = array_values(array_filter(array_map('intval', explode(',', (string) $wish['draft_groups']))));
        $allowed = array_map('intval', array_column($this->shareableGroups($accountId, (int) $wish['profile_id']), 'id'));
        $ok = array_values(array_intersect($chosen, $allowed));
        return ['groups' => $ok, 'removed' => count($ok) !== count($chosen)];
    }

    /**
     * Publica (ou salva a edição de) um desejo com os grupos escolhidos explicitamente.
     * @return array{ok:bool, errors:array<string,string>}
     */
    public function save(int $accountId, int $wishId, array $input): array
    {
        $wish = $this->ownedWish($accountId, $wishId);
        [$d, $errors] = WishInput::validate($input, $this->maxQuantity);
        $allowed = array_column($this->shareableGroups($accountId, (int) $wish['profile_id']), 'id');
        foreach ($d['groups'] as $g) {
            if (!in_array($g, array_map('intval', $allowed), true)) {
                $errors['groups'] = 'Escolha só grupos em que você e esse perfil participam.';
            }
        }
        // Antes de gravar: diminuir abaixo do que já chegou falhava no meio, com metade da edição salva.
        if (!isset($errors['quantity']) && $d['quantity'] < (int) $wish['quantity_received']) {
            $errors['quantity'] = 'Você já registrou ' . (int) $wish['quantity_received'] . ' de recebimento. A quantidade não pode ser menor.';
        }
        if ($errors) {
            return ['ok' => false, 'errors' => $errors];
        }
        $wasDraft = $wish['status'] === 'draft';
        $expected = isset($input['version']) && $input['version'] !== '' ? (int) $input['version'] : null;
        $hadShares = !$wasDraft && $this->sharedGroupIds($wishId) !== [];
        $this->db->transaction(function (Database $db) use ($accountId, $wishId, $d, $wish, $wasDraft, $expected): void {
            $locked = $db->one('SELECT status, draft_version FROM wishes WHERE id = ? FOR UPDATE', [$wishId]);
            if ($wasDraft && ($locked['status'] !== 'draft' || ($expected !== null && $expected !== (int) $locked['draft_version']))) {
                // U03: publicar uma versão antiga do rascunho apagaria o que foi salvo em outra janela.
                throw new HttpException(409, 'Há outra versão deste rascunho, salva em outra janela.');
            }
            $contentChanged = $wasDraft || self::contentDiffers($wish, $d);
            $db->run(
                'UPDATE wishes SET type = ?, title = ?, description = ?, category = ?, variant_size = ?, variant_color = ?, variant_model = ?,
                    variant_sku = ?, alternatives = ?, is_favorite = ?, manual_price_cents = ?, manual_currency = ?, source_url = ?, source_url_hash = ?,
                    draft_groups = NULL, status = IF(status = \'draft\', \'active\', status)' . ($contentChanged ? ', content_updated_at = UTC_TIMESTAMP(6)' : '') . '
                 WHERE id = ?',
                [$d['type'], $d['title'], $d['description'], $d['category'], $d['variant_size'], $d['variant_color'], $d['variant_model'],
                    $d['variant_sku'], $d['alternatives'], $d['is_favorite'], $d['manual_price_cents'], $d['manual_currency'], $d['source_url'],
                    WishInput::urlHash($d['source_url']), $wishId],
            );
            if ($wasDraft) {
                $db->run('UPDATE wishes SET quantity_requested = ? WHERE id = ?', [$d['quantity'], $wishId]);
                $this->syncDraftUnits($db, $wishId, $d['quantity']);
            }
            $this->replaceShares($db, $accountId, $wishId, $d['groups']);
            $this->syncSourceOffer($db, $wishId, $wish, $d['source_url'], $wasDraft);
            if (!$wasDraft && $contentChanged && $this->units !== null) {
                $this->units->notifyContentChanged($db, $wishId, self::changedFields($wish, $d));
            }
        });
        if (!$wasDraft && (int) $wish['quantity_requested'] !== $d['quantity'] && $this->units !== null) {
            $this->units->setQuantity($accountId, $wishId, $d['quantity']);
        }
        if ($hadShares && $d['groups'] === [] && $wish['status'] === 'active' && $this->units !== null) {
            // Remover o último compartilhamento tira de circulação, como arquivar (PRD 7).
            // Só vale para a remoção feita pelo titular; sair ou encerrar grupo não arquiva (PRD 20.3).
            $this->units->archive($accountId, $wishId);
        }
        return ['ok' => true, 'errors' => []];
    }

    /**
     * O link do desejo também é uma loja em "Onde comprar". Sem isso, quando a loja não deixava ler a página
     * (ou o link era digitado à mão), a família nunca via o endereço que a pessoa colou.
     */
    private function syncSourceOffer(Database $db, int $wishId, array $old, ?string $url, bool $wasDraft): void
    {
        $changed = WishInput::urlHash($url) !== WishInput::urlHash($old['source_url']);
        if (!$wasDraft && !$changed) {
            return;
        }
        if (!$wasDraft && $old['source_url'] !== null) {
            // Link trocado: a loja do link antigo sai, a não ser que alguém acompanhe o preço dela.
            $db->run("DELETE FROM offers WHERE wish_id = ? AND (url_hash = ? OR source = 'import') AND NOT EXISTS (SELECT 1 FROM price_watches pw WHERE pw.offer_id = offers.id)",
                [$wishId, WishInput::urlHash($old['source_url'])]);
        }
        if ($url === null) {
            self::ensurePrimaryOffer($db, $wishId);
            return;
        }
        $known = $db->scalar("SELECT id FROM offers WHERE wish_id = ? AND (url_hash = ? OR (? = 1 AND source = 'import')) ORDER BY is_primary DESC, id LIMIT 1", [$wishId, WishInput::urlHash($url), $wasDraft ? 1 : 0]);
        if ($known === null || $known === false) {
            $known = $db->insert(
                "INSERT INTO offers (wish_id, merchant_id, url, url_hash, price_kind, source, is_primary) VALUES (?, ?, ?, ?, 'unknown', 'manual', 0)",
                [$wishId, $this->merchantId((string) parse_url($url, PHP_URL_HOST), null), $url, WishInput::urlHash($url)],
            );
        }
        if ($changed && !$wasDraft) {
            $db->run('UPDATE offers SET is_primary = (id = ?) WHERE wish_id = ?', [(int) $known, $wishId]);
        }
        self::ensurePrimaryOffer($db, $wishId);
    }

    /** Sempre uma (e só uma) loja principal, quando há lojas: é dela que saem o preço e o filtro da lista. */
    private static function ensurePrimaryOffer(Database $db, int $wishId): void
    {
        $id = $db->scalar('SELECT id FROM offers WHERE wish_id = ? ORDER BY is_primary DESC, id LIMIT 1', [$wishId]);
        if ($id) {
            $db->run('UPDATE offers SET is_primary = (id = ?) WHERE wish_id = ?', [(int) $id, $wishId]);
        }
    }

    /** Grupos onde o desejo do perfil pode ser compartilhado por esta conta. */
    public function shareableGroups(int $accountId, int $profileId): array
    {
        return $this->db->all(
            "SELECT g.id, g.name FROM family_groups g
               JOIN memberships m ON m.group_id = g.id AND m.account_id = :a AND m.status = 'approved'
              WHERE g.status = 'active'
                AND (EXISTS (SELECT 1 FROM group_profiles gp WHERE gp.group_id = g.id AND gp.profile_id = :p)
                     OR EXISTS (SELECT 1 FROM profiles pp WHERE pp.id = :p2 AND pp.kind = 'personal' AND pp.account_id = :a2))
              ORDER BY g.name",
            ['a' => $accountId, 'p' => $profileId, 'p2' => $profileId, 'a2' => $accountId],
        );
    }

    /** @return list<int> */
    public function sharedGroupIds(int $wishId): array
    {
        return array_map('intval', array_column($this->db->all('SELECT group_id FROM wish_shares WHERE wish_id = ?', [$wishId]), 'group_id'));
    }

    private function replaceShares(Database $db, int $accountId, int $wishId, array $groups): void
    {
        $current = array_map('intval', array_column($db->all('SELECT group_id FROM wish_shares WHERE wish_id = ?', [$wishId]), 'group_id'));
        foreach (array_diff($current, $groups) as $g) {
            $db->run('DELETE FROM wish_shares WHERE wish_id = ? AND group_id = ?', [$wishId, $g]);
        }
        foreach (array_diff($groups, $current) as $g) {
            $db->run('INSERT INTO wish_shares (wish_id, group_id, shared_by) VALUES (?, ?, ?)', [$wishId, $g, $accountId]);
        }
    }

    public function toggleFavorite(int $accountId, int $wishId, bool $on): void
    {
        $this->ownedWish($accountId, $wishId);
        // Favorito é preferência de quem pede; não é atividade de reserva.
        $this->db->run('UPDATE wishes SET is_favorite = ? WHERE id = ?', [$on ? 1 : 0, $wishId]);
    }

    /** Organização manual: recebe ids na ordem desejada. */
    public function reorder(int $accountId, int $profileId, array $wishIds): void
    {
        $this->assertCanManage($accountId, $profileId);
        $pos = 1;
        foreach ($wishIds as $id) {
            $this->db->run('UPDATE wishes SET sort_position = ? WHERE id = ? AND profile_id = ?', [$pos++, (int) $id, $profileId]);
        }
    }

    public function deleteDraft(int $accountId, int $wishId): void
    {
        $wish = $this->ownedWish($accountId, $wishId);
        if ($wish['status'] !== 'draft') {
            throw new HttpException(409, 'Só rascunhos podem ser descartados. Para tirar da lista, arquive.');
        }
        $this->db->transaction(function (Database $db) use ($wishId): void {
            $db->run("UPDATE import_jobs SET wish_id = NULL, status = IF(status IN ('done','failed','blocked'), status, 'cancelled') WHERE wish_id = ?", [$wishId]);
            $db->run('UPDATE field_evidence SET wish_id = NULL WHERE wish_id = ?', [$wishId]);
            $db->run('UPDATE media SET wish_id = NULL, deleted_at = UTC_TIMESTAMP(6) WHERE wish_id = ?', [$wishId]);
            $db->run('DELETE FROM offers WHERE wish_id = ?', [$wishId]);
            $db->run('DELETE FROM wish_shares WHERE wish_id = ?', [$wishId]);
            $db->run('DELETE FROM wish_units WHERE wish_id = ?', [$wishId]);
            $db->run('DELETE FROM wishes WHERE id = ?', [$wishId]);
        });
    }

    /**
     * Possíveis repetições na própria lista pelo link (PRD 5.5, CA-25). Nunca consulta reservas.
     * @return list<array{id:int,title:string,variant:string,status:string}>
     */
    public function findDuplicates(int $profileId, ?string $url, ?int $exceptWishId = null): array
    {
        $hash = WishInput::urlHash($url);
        if ($hash === null) {
            return [];
        }
        $rows = $this->db->all(
            "SELECT DISTINCT w.id, w.title, w.status, w.variant_color, w.variant_size, w.variant_model, w.variant_sku FROM wishes w
              LEFT JOIN offers o ON o.wish_id = w.id
              WHERE w.profile_id = :p AND w.status IN ('draft','active','received') AND w.id <> :ex
                AND (w.source_url_hash = :h OR o.url_hash = :h2)
              ORDER BY w.id DESC LIMIT 5",
            ['p' => $profileId, 'ex' => $exceptWishId ?? 0, 'h' => $hash, 'h2' => $hash],
        );
        return array_map(static fn ($r) => [
            'id' => (int) $r['id'], 'title' => (string) $r['title'], 'status' => (string) $r['status'],
            'variant' => implode(' · ', array_filter([$r['variant_model'], $r['variant_color'], $r['variant_size'], $r['variant_sku']])),
        ], $rows);
    }

    /**
     * "Quero de novo" e copiar desejo visível para a própria lista (PRD 5.5):
     * copia só conteúdo e oferta pública; nunca reservas, grupos, participantes ou notas.
     */
    public function copy(int $accountId, int $sourceWishId, int $targetProfileId): int
    {
        $this->assertCanManage($accountId, $targetProfileId);
        $src = $this->db->one('SELECT * FROM wishes WHERE id = ?', [$sourceWishId]);
        if ($src === null || !($this->policy->canManageWish($accountId, $sourceWishId) || $this->policy->canViewAsGiver($accountId, $sourceWishId))) {
            throw new HttpException(404, 'Desejo não encontrado.');
        }
        $own = $this->policy->canManageWish($accountId, $sourceWishId);
        $id = $this->createDraft($accountId, $targetProfileId, [
            'title' => $src['title'], 'type' => $src['type'], 'description' => $src['description'], 'category' => $src['category'],
            'variant_size' => $src['variant_size'], 'variant_color' => $src['variant_color'], 'variant_model' => $src['variant_model'],
            'variant_sku' => $src['variant_sku'], 'alternatives' => $src['alternatives'], 'source_url' => $src['source_url'],
            'quantity' => 1,
        ]);
        $this->db->run('UPDATE wishes SET copied_from_wish_id = ? WHERE id = ?', [$own ? $sourceWishId : null, $id]);
        $offer = $this->db->one('SELECT * FROM offers WHERE wish_id = ? AND is_primary = 1 LIMIT 1', [$sourceWishId]);
        if ($offer) {
            $this->db->run(
                'INSERT INTO offers (wish_id, merchant_id, seller_name, url, url_hash, variant_label, variant_sku, price_cents, currency, price_kind, price_condition,
                    list_price_cents, price_max_cents, installments, availability, source, is_primary, observed_at)
                 SELECT ?, merchant_id, seller_name, url, url_hash, variant_label, variant_sku, price_cents, currency, price_kind, price_condition,
                    list_price_cents, price_max_cents, installments, availability, source, 1, observed_at FROM offers WHERE id = ?',
                [$id, (int) $offer['id']],
            );
        }
        // Fotos: cópia de verdade, só do próprio titular. Apontar para a foto do desejo antigo deixava a família
        // sem ver a imagem (ela seguia presa ao desejo arquivado).
        if ($own && $this->media !== null) {
            foreach ($this->media->forWish($sourceWishId) as $i => $m) {
                $copy = $this->media->duplicate((int) $m['id'], $accountId);
                if ($copy === null) {
                    continue;
                }
                $isMain = (int) $m['id'] === (int) $src['main_media_id'];
                $this->media->attach($copy, $id, $accountId, $isMain ? 'main' : 'gallery', $i);
                if ($isMain) {
                    $this->db->run('UPDATE wishes SET main_media_id = ? WHERE id = ?', [$copy, $id]);
                }
            }
        }
        return $id;
    }

    /* ------------------------------------------------------------ ofertas */

    public function addOffer(int $accountId, int $wishId, array $o, string $source = 'manual', bool $primary = false): int
    {
        $this->ownedWish($accountId, $wishId);
        $url = (string) $o['url'];
        $merchantId = $this->merchantId((string) ($o['merchant_domain'] ?? parse_url($url, PHP_URL_HOST) ?? ''), $o['merchant_name'] ?? null, (bool) ($o['is_marketplace'] ?? false));
        if ($primary) {
            $this->db->run('UPDATE offers SET is_primary = 0 WHERE wish_id = ?', [$wishId]);
        }
        return $this->db->insert(
            'INSERT INTO offers (wish_id, merchant_id, seller_name, url, url_hash, variant_label, variant_sku, price_cents, currency, price_kind, price_condition,
                list_price_cents, price_max_cents, installments, availability, source, is_primary, to_confirm, observed_at)
             VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)',
            [$wishId, $merchantId, $o['seller'] ?? null, $url, WishInput::urlHash($url), $o['variant_label'] ?? null, $o['variant_sku'] ?? null,
                $o['price_cents'] ?? null, $o['currency'] ?? null, $o['price_kind'] ?? 'unknown', $o['price_condition'] ?? 'regular',
                $o['list_price_cents'] ?? null, $o['price_max_cents'] ?? null, $o['installments'] ?? null, $o['availability'] ?? 'unknown',
                $source, $primary ? 1 : 0, !empty($o['to_confirm']) ? 1 : 0, $o['observed_at'] ?? null],
        );
    }

    public function removeOffer(int $accountId, int $wishId, int $offerId): void
    {
        $wish = $this->ownedWish($accountId, $wishId);
        $this->db->transaction(function (Database $db) use ($wish, $wishId, $offerId): void {
            $o = $db->one('SELECT id, url_hash, source FROM offers WHERE id = ? AND wish_id = ? FOR UPDATE', [$offerId, $wishId]);
            if ($o === null) {
                return;
            }
            // Quem acompanhava o preço desta loja perde o acompanhamento (sem isso a chave estrangeira impedia tirar).
            $db->run('DELETE FROM price_watches WHERE offer_id = ?', [$offerId]);
            $db->run('DELETE FROM offers WHERE id = ?', [$offerId]);
            if ($wish['source_url'] !== null && ($o['url_hash'] === WishInput::urlHash($wish['source_url']) || ($wish['status'] === 'draft' && $o['source'] === 'import'))) {
                // Era a loja do link do desejo: o link sai junto, senão ela voltaria ao salvar.
                $db->run('UPDATE wishes SET source_url = NULL, source_url_hash = NULL WHERE id = ?', [$wishId]);
            }
            self::ensurePrimaryOffer($db, $wishId);
        });
    }

    public function merchantId(string $domain, ?string $name, bool $marketplace = false): ?int
    {
        $domain = strtolower(preg_replace('/^www\./', '', trim($domain)) ?? '');
        if ($domain === '') {
            return null;
        }
        $this->db->run('INSERT INTO merchants (domain, name, is_marketplace) VALUES (?, ?, ?) ON DUPLICATE KEY UPDATE name = COALESCE(name, VALUES(name))', [$domain, $name, $marketplace ? 1 : 0]);
        return (int) $this->db->scalar('SELECT id FROM merchants WHERE domain = ?', [$domain]);
    }

    /* ------------------------------------------------------------ leitura */

    /** Desejo para o dono ou responsável (sem nenhum dado de reserva). */
    public function ownedWish(int $accountId, int $wishId): array
    {
        $w = $this->db->one('SELECT * FROM wishes WHERE id = ?', [$wishId]);
        if ($w === null || !$this->policy->canManageWish($accountId, $wishId)) {
            throw new HttpException(404, 'Desejo não encontrado.');
        }
        return $w;
    }

    /** Preços antigos a conferir na lista em uso (migração 0034). Quem chama já conferiu que a conta cuida do perfil. */
    public function pricesToCheck(int $profileId): array
    {
        return $this->db->all(
            "SELECT id, title, manual_price_cents, manual_currency FROM wishes
              WHERE profile_id = ? AND status = 'active' AND price_check = 1 AND manual_price_cents IS NOT NULL ORDER BY id",
            [$profileId],
        );
    }

    /** O preço foi confirmado ou editado por quem cuida da lista: o pedido "Confira o preço" não volta. */
    public function confirmPrice(int $accountId, int $wishId): void
    {
        $this->ownedWish($accountId, $wishId);
        $this->db->run('UPDATE wishes SET price_check = 0 WHERE id = ? AND price_check = 1', [$wishId]);
    }

    /** @return list<array> ofertas visíveis a quem pode ver o desejo; dados públicos de loja. */
    public function offers(int $wishId): array
    {
        return $this->db->all(
            'SELECT o.id, o.url, o.seller_name, o.variant_label, o.variant_sku, o.price_cents, o.currency, o.price_kind, o.price_condition,
                    o.list_price_cents, o.price_max_cents, o.installments, o.availability, o.source, o.is_primary, o.to_confirm, o.observed_at, o.stale_since,
                    m.name AS merchant_name, m.domain AS merchant_domain, m.is_marketplace
               FROM offers o LEFT JOIN merchants m ON m.id = o.merchant_id
              WHERE o.wish_id = ? ORDER BY o.is_primary DESC, o.id',
            [$wishId],
        );
    }

    public function assertCanManage(int $accountId, int $profileId): void
    {
        if (!$this->policy->canManageProfile($accountId, $profileId)) {
            throw new HttpException(403, 'Você não pode alterar a lista desse perfil.');
        }
    }

    /* ------------------------------------------------------------ utilidades */

    private function syncDraftUnits(Database $db, int $wishId, int $qty): void
    {
        $count = (int) $db->scalar('SELECT COUNT(*) FROM wish_units WHERE wish_id = ?', [$wishId]);
        for ($i = $count + 1; $i <= $qty; $i++) {
            $db->run('INSERT INTO wish_units (wish_id, seq) VALUES (?, ?)', [$wishId, $i]);
        }
        if ($count > $qty) {
            // Rascunho não é visível para ninguém, então não há compromissos nas unidades.
            $db->run('DELETE FROM wish_units WHERE wish_id = ? AND seq > ? AND NOT EXISTS (SELECT 1 FROM reservations r WHERE r.wish_unit_id = wish_units.id)', [$wishId, $qty]);
        }
    }

    public static function inputFromRow(array $w): array
    {
        return [
            'title' => $w['title'], 'type' => $w['type'], 'description' => $w['description'], 'category' => $w['category'],
            'quantity' => (int) $w['quantity_requested'], 'variant_size' => $w['variant_size'], 'variant_color' => $w['variant_color'],
            'variant_model' => $w['variant_model'], 'variant_sku' => $w['variant_sku'] ?? null, 'alternatives' => $w['alternatives'],
            'is_favorite' => (int) $w['is_favorite'], 'source_url' => $w['source_url'] ?? null,
            'manual_price' => $w['manual_price_cents'] !== null ? number_format(((int) $w['manual_price_cents']) / 100, 2, ',', '.') : '',
            'manual_currency' => $w['manual_currency'] ?? 'BRL',
        ];
    }

    /** @return list<string> */
    public static function editedList(array $w): array
    {
        return array_values(array_filter(explode(',', (string) ($w['user_edited_fields'] ?? ''))));
    }

    private static function contentDiffers(array $w, array $d): bool
    {
        return self::changedFields($w, $d) !== [];
    }

    /** @return list<string> campos relevantes para quem mantém compromisso (PRD 8.4) */
    public static function changedFields(array $w, array $d): array
    {
        $out = [];
        foreach (['title', 'description', 'variant_size', 'variant_color', 'variant_model', 'variant_sku', 'source_url', 'type', 'alternatives', 'category'] as $f) {
            if ((string) ($w[$f] ?? '') !== (string) ($d[$f] ?? '')) {
                $out[] = $f;
            }
        }
        return $out;
    }

    public static function priceLabel(?int $cents, ?string $currency): string
    {
        return Money::format($cents, $currency);
    }
}

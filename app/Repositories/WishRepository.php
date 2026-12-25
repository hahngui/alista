<?php
declare(strict_types=1);

namespace App\Repositories;

use App\Core\Database;

/**
 * SQL de desejos. As consultas de dono e de familiar são separadas de propósito:
 * a do dono nunca toca reservations (PRD 3.2), então não há como vazar por engano.
 */
final class WishRepository
{
    private const string CONTENT_COLS = 'w.id, w.profile_id, w.type, w.status, w.title, w.description, w.category,
        w.quantity_requested, w.quantity_received, w.variant_size, w.variant_color, w.variant_model,
        w.alternatives, w.is_favorite, w.sort_position, w.created_at, w.content_updated_at';

    public function __construct(private Database $db)
    {
    }

    /** Lista do próprio perfil. Ordem pessoal: favoritos, posição manual, recentes. */
    public function listForOwner(int $profileId): array
    {
        return $this->db->all(
            'SELECT ' . self::CONTENT_COLS . ' FROM wishes w
              WHERE w.profile_id = :p AND w.status IN (\'draft\', \'active\')
              ORDER BY w.is_favorite DESC, w.sort_position IS NULL, w.sort_position, w.created_at DESC, w.id DESC',
            ['p' => $profileId],
        );
    }

    /**
     * Desejos ativos de um perfil visíveis para quem presenteia: compartilhados com um grupo
     * ativo em que o leitor está aprovado, ou perfil administrado pelo leitor.
     * Mesma ordem da visão do dono: reserva nunca muda a ordem.
     */
    public function listForGiver(int $profileId, int $viewerAccountId): array
    {
        return $this->db->all(
            'SELECT ' . self::CONTENT_COLS . ',
                    (SELECT COUNT(*) FROM wish_units u
                       LEFT JOIN reservations r ON r.active_unit_id = u.id
                      WHERE u.wish_id = w.id AND u.status = \'active\' AND r.id IS NULL) AS units_open,
                    (SELECT COUNT(*) FROM wish_units u
                       JOIN reservations r ON r.active_unit_id = u.id
                      WHERE u.wish_id = w.id AND r.author_account_id = :v1) AS units_mine,
                    (SELECT MIN(FIELD(r.status, \'reserved\', \'purchased\', \'delivered\')) FROM wish_units u
                       JOIN reservations r ON r.active_unit_id = u.id
                      WHERE u.wish_id = w.id AND r.author_account_id = :v4) AS stage_mine_min,
                    (SELECT MAX(FIELD(r.status, \'reserved\', \'purchased\', \'delivered\')) FROM wish_units u
                       JOIN reservations r ON r.active_unit_id = u.id
                      WHERE u.wish_id = w.id AND r.author_account_id = :v5) AS stage_mine_max
               FROM wishes w
              WHERE w.profile_id = :p AND w.status = \'active\'
                AND (
                    EXISTS (SELECT 1 FROM wish_shares s
                              JOIN family_groups g ON g.id = s.group_id AND g.status = \'active\'
                              JOIN memberships m ON m.group_id = s.group_id AND m.account_id = :v2 AND m.status = \'approved\'
                             WHERE s.wish_id = w.id)
                    OR EXISTS (SELECT 1 FROM profile_managers pm WHERE pm.profile_id = w.profile_id AND pm.account_id = :v3)
                )
              ORDER BY w.is_favorite DESC, w.sort_position IS NULL, w.sort_position, w.created_at DESC, w.id DESC',
            ['p' => $profileId, 'v1' => $viewerAccountId, 'v2' => $viewerAccountId, 'v3' => $viewerAccountId, 'v4' => $viewerAccountId, 'v5' => $viewerAccountId],
        );
    }

    /** Cria o desejo e uma linha em wish_units por unidade (PRD 8.1), na mesma transação. */
    public function create(array $data): int
    {
        return $this->db->transaction(function (Database $db) use ($data): int {
            $id = $db->insert(
                'INSERT INTO wishes (profile_id, author_account_id, type, status, title, description, quantity_requested)
                 VALUES (:profile, :author, :type, :status, :title, :description, :qty)',
                [
                    'profile' => (int) $data['profile_id'], 'author' => (int) $data['author_account_id'],
                    'type' => $data['type'] ?? 'product', 'status' => $data['status'] ?? 'draft',
                    'title' => (string) $data['title'], 'description' => $data['description'] ?? null,
                    'qty' => (int) ($data['quantity_requested'] ?? 1),
                ],
            );
            for ($i = 1; $i <= (int) ($data['quantity_requested'] ?? 1); $i++) {
                $db->run('INSERT INTO wish_units (wish_id, seq) VALUES (?, ?)', [$id, $i]);
            }
            return $id;
        });
    }

    /**
     * Minha lista com busca e filtros (PRD 7, RF-07). Nunca toca reservations: nenhum filtro
     * ou ordenação pode revelar disponibilidade ao titular.
     * @param array{q?:string,category?:string,type?:string,favorites?:bool,status?:string,min?:?int,max?:?int,unknown_price?:bool} $f
     * @return array{items:list<array>,total:int}
     */
    public function searchForOwner(int $profileId, array $f, int $limit, int $offset = 0): array
    {
        $statuses = match ($f['status'] ?? 'active') {
            'draft' => ["'draft'"],
            'received' => ["'received'"],
            'archived' => ["'archived'"],
            default => ["'active'"],
        };
        [$where, $params] = self::filters($f, ['p' => $profileId]);
        $base = 'FROM wishes w
              LEFT JOIN offers o ON o.wish_id = w.id AND o.is_primary = 1
             WHERE w.profile_id = :p AND w.status IN (' . implode(',', $statuses) . ')' . $where;
        $total = (int) $this->db->scalar('SELECT COUNT(*) ' . $base, $params);
        $items = $this->db->all(
            'SELECT ' . self::CONTENT_COLS . ', w.main_media_id, w.manual_price_cents, w.manual_currency,
                    (SELECT COUNT(*) FROM wish_shares s JOIN family_groups g ON g.id = s.group_id AND g.status = \'active\' WHERE s.wish_id = w.id) AS share_count,
                    o.price_cents AS offer_price_cents, o.currency AS offer_currency, o.price_kind AS offer_price_kind ' . $base . '
              ORDER BY w.is_favorite DESC, w.sort_position IS NULL, w.sort_position, w.created_at DESC, w.id DESC
              LIMIT ' . max(1, $limit) . ' OFFSET ' . max(0, $offset),
            $params,
        );
        return ['items' => $items, 'total' => $total];
    }

    /**
     * Lista de outra pessoa para quem presenteia, com filtros (inclui disponibilidade).
     * @return list<array>
     */
    public function searchForGiver(int $profileId, int $viewerAccountId, array $f): array
    {
        $rows = $this->listForGiver($profileId, $viewerAccountId);
        $ids = array_map(static fn ($r) => (int) $r['id'], $rows);
        if ($ids === []) {
            return [];
        }
        [$where, $params] = self::filters($f, []);
        $in = implode(',', $ids);
        $extra = $this->db->all(
            'SELECT w.id, w.main_media_id, w.manual_price_cents, w.manual_currency, o.price_cents AS offer_price_cents, o.currency AS offer_currency, o.price_kind AS offer_price_kind
               FROM wishes w LEFT JOIN offers o ON o.wish_id = w.id AND o.is_primary = 1
              WHERE w.id IN (' . $in . ')' . $where,
            $params,
        );
        $byId = array_column($extra, null, 'id');
        $out = [];
        foreach ($rows as $r) {
            if (!isset($byId[$r['id']])) {
                continue;
            }
            $r += $byId[$r['id']];
            $avail = $f['availability'] ?? '';
            if ($avail === 'available' && (int) $r['units_open'] === 0) {
                continue;
            }
            if ($avail === 'chosen' && (int) $r['units_open'] > 0) {
                continue;
            }
            $out[] = $r;
        }
        return $out;
    }

    /** @return array{0:string,1:array} */
    private static function filters(array $f, array $params): array
    {
        $where = '';
        if (($q = trim((string) ($f['q'] ?? ''))) !== '') {
            $where .= ' AND (w.title LIKE :q OR w.description LIKE :q2 OR CONCAT_WS(\' \', w.category, w.variant_model, w.variant_color, w.variant_size) LIKE :q3
                OR EXISTS (SELECT 1 FROM offers oq LEFT JOIN merchants mq ON mq.id = oq.merchant_id
                            WHERE oq.wish_id = w.id AND CONCAT_WS(\' \', mq.name, mq.domain) LIKE :q4))';
            $like = '%' . addcslashes($q, '%_\\') . '%';
            $params['q'] = $like;
            $params['q2'] = $params['q3'] = $params['q4'] = $like;
        }
        if (!empty($f['category'])) {
            $where .= ' AND w.category = :cat';
            $params['cat'] = (string) $f['category'];
        }
        if (!empty($f['type'])) {
            $where .= ' AND w.type = :type';
            $params['type'] = (string) $f['type'];
        }
        if (!empty($f['favorites'])) {
            $where .= ' AND w.is_favorite = 1';
        }
        $min = $f['min'] ?? null;
        $max = $f['max'] ?? null;
        if ($min !== null || $max !== null) {
            // Só valores comparáveis em BRL e exatos; sem conversão de moeda (PRD 5.4, CA-26).
            $price = "COALESCE(IF(w.manual_currency = 'BRL', w.manual_price_cents, NULL), IF(o.currency = 'BRL' AND o.price_kind = 'exact', o.price_cents, NULL))";
            $cond = [];
            if ($min !== null) { $cond[] = "$price >= :pmin"; $params['pmin'] = (int) $min; }
            if ($max !== null) { $cond[] = "$price <= :pmax"; $params['pmax'] = (int) $max; }
            $c = '(' . implode(' AND ', $cond) . ')';
            $where .= !empty($f['unknown_price']) ? " AND ($c OR $price IS NULL)" : " AND $c";
        }
        return [$where, $params];
    }
}

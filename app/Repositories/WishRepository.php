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
                      WHERE u.wish_id = w.id AND r.author_account_id = :v1) AS units_mine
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
            ['p' => $profileId, 'v1' => $viewerAccountId, 'v2' => $viewerAccountId, 'v3' => $viewerAccountId],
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
}

<?php
declare(strict_types=1);

namespace App\Policies;

use App\Core\Database;

/**
 * Autorização de desejos. Toda decisão de acesso fica aqui, nunca só no frontend.
 */
final class WishPolicy
{
    public function __construct(private Database $db)
    {
    }

    /** Titular do perfil pessoal dono do desejo. */
    public function isRecipient(int $accountId, int $wishId): bool
    {
        return (bool) $this->db->scalar(
            'SELECT 1 FROM wishes w JOIN profiles p ON p.id = w.profile_id
              WHERE w.id = ? AND p.kind = \'personal\' AND p.account_id = ?',
            [$wishId, $accountId],
        );
    }

    /** Titular do perfil pessoal ou responsável pelo perfil administrado (PRD 3, 10). */
    public function canManageProfile(int $accountId, int $profileId): bool
    {
        return (bool) $this->db->scalar(
            "SELECT 1 FROM profiles p
              WHERE p.id = :p AND p.status = 'active' AND (
                    (p.kind = 'personal' AND p.account_id = :a1)
                 OR (p.kind = 'managed' AND EXISTS (SELECT 1 FROM profile_managers pm WHERE pm.profile_id = p.id AND pm.account_id = :a2)))",
            ['p' => $profileId, 'a1' => $accountId, 'a2' => $accountId],
        );
    }

    /** Pode editar o desejo (titular ou responsável pelo perfil destinatário). */
    public function canManageWish(int $accountId, int $wishId): bool
    {
        $profileId = $this->db->scalar('SELECT profile_id FROM wishes WHERE id = ?', [$wishId]);
        return $profileId !== null && $this->canManageProfile($accountId, (int) $profileId);
    }

    /** Pode ver como quem presenteia (familiar autorizado ou responsável por perfil administrado). */
    public function canViewAsGiver(int $accountId, int $wishId): bool
    {
        if ($this->isRecipient($accountId, $wishId)) {
            return false;
        }
        return (bool) $this->db->scalar(
            'SELECT 1 FROM wishes w
              WHERE w.id = :w AND w.status = \'active\' AND (
                    EXISTS (SELECT 1 FROM wish_shares s
                              JOIN family_groups g ON g.id = s.group_id AND g.status = \'active\'
                              JOIN memberships m ON m.group_id = s.group_id AND m.account_id = :a1 AND m.status = \'approved\'
                             WHERE s.wish_id = w.id)
                 OR EXISTS (SELECT 1 FROM profile_managers pm WHERE pm.profile_id = w.profile_id AND pm.account_id = :a2))',
            ['w' => $wishId, 'a1' => $accountId, 'a2' => $accountId],
        );
    }

    /**
     * Pode reservar. Autorreserva de perfil pessoal é rejeitada antes de qualquer consulta
     * de disponibilidade (PRD 3.2); ser administrador não muda isso.
     */
    public function canReserve(int $accountId, int $wishId): bool
    {
        return $this->canViewAsGiver($accountId, $wishId);
    }
}

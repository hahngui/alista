<?php
declare(strict_types=1);

namespace App\Policies;

use App\Core\Database;

/**
 * Autorização sobre perfis destinatários (PRD 3, 3.1, 7 e 10). Sempre no servidor.
 * - canManage: titular do perfil pessoal ou responsável pelo administrado.
 * - canViewAsGiver: quem pode presentear o perfil: membro aprovado de um grupo ativo em comum
 *   (o perfil participa do grupo) ou responsável pelo perfil administrado. Nunca o próprio titular.
 */
final class ProfilePolicy
{
    public function __construct(private Database $db)
    {
    }

    public function canManage(int $accountId, int $profileId): bool
    {
        return (bool) $this->db->scalar(
            "SELECT 1 FROM profiles p
              WHERE p.id = :p AND p.status = 'active'
                AND ((p.kind = 'personal' AND p.account_id = :a1)
                  OR (p.kind = 'managed' AND EXISTS (SELECT 1 FROM profile_managers pm WHERE pm.profile_id = p.id AND pm.account_id = :a2)))",
            ['p' => $profileId, 'a1' => $accountId, 'a2' => $accountId],
        );
    }

    public function isOwnPersonal(int $accountId, int $profileId): bool
    {
        return (bool) $this->db->scalar("SELECT 1 FROM profiles WHERE id = ? AND kind = 'personal' AND account_id = ?", [$profileId, $accountId]);
    }

    public function isManagerOf(int $accountId, int $profileId): bool
    {
        return (bool) $this->db->scalar(
            "SELECT 1 FROM profile_managers pm JOIN profiles p ON p.id = pm.profile_id AND p.kind = 'managed' AND p.status = 'active'
              WHERE pm.profile_id = ? AND pm.account_id = ?",
            [$profileId, $accountId],
        );
    }

    public function canViewAsGiver(int $accountId, int $profileId): bool
    {
        if ($this->isOwnPersonal($accountId, $profileId)) {
            return false;
        }
        return $this->isManagerOf($accountId, $profileId) || $this->sharesGroup($accountId, $profileId);
    }

    /** Preferências: quem organiza o perfil ou membros aprovados de grupos em comum (PRD 7.1). */
    public function canViewPreferences(int $accountId, int $profileId): bool
    {
        return $this->canManage($accountId, $profileId) || $this->sharesGroup($accountId, $profileId);
    }

    /** O perfil participa de um grupo ativo em que a conta é membro aprovado. */
    public function sharesGroup(int $accountId, int $profileId): bool
    {
        return (bool) $this->db->scalar(
            "SELECT 1 FROM group_profiles gp
               JOIN family_groups g ON g.id = gp.group_id AND g.status = 'active'
               JOIN memberships m ON m.group_id = gp.group_id AND m.account_id = ? AND m.status = 'approved'
               JOIN profiles p ON p.id = gp.profile_id AND p.status = 'active'
              WHERE gp.profile_id = ? LIMIT 1",
            [$accountId, $profileId],
        );
    }

    /**
     * Perfis que a conta pode presentear (para Vou presentear, busca por pessoa etc.).
     * @return list<array{id:int,display_name:string,kind:string}>
     */
    public function giftableProfiles(int $accountId): array
    {
        $rows = $this->db->all(
            "SELECT DISTINCT p.id, p.display_name, p.kind FROM profiles p
              WHERE p.status = 'active' AND NOT (p.kind = 'personal' AND p.account_id = :a0) AND (
                    EXISTS (SELECT 1 FROM profile_managers pm WHERE pm.profile_id = p.id AND pm.account_id = :a1)
                 OR EXISTS (SELECT 1 FROM group_profiles gp
                              JOIN family_groups g ON g.id = gp.group_id AND g.status = 'active'
                              JOIN memberships m ON m.group_id = gp.group_id AND m.account_id = :a2 AND m.status = 'approved'
                             WHERE gp.profile_id = p.id))
              ORDER BY p.display_name",
            ['a0' => $accountId, 'a1' => $accountId, 'a2' => $accountId],
        );
        return array_map(static fn ($r) => ['id' => (int) $r['id'], 'display_name' => (string) $r['display_name'], 'kind' => (string) $r['kind']], $rows);
    }
}

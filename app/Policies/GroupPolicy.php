<?php
declare(strict_types=1);

namespace App\Policies;

use App\Core\Database;

/**
 * Papéis no grupo (PRD 3.3): owner = responsável, admin = administrador, member.
 * Só participação aprovada em grupo ativo conta. Administrar não dá acesso a segredos.
 */
final class GroupPolicy
{
    public function __construct(private Database $db)
    {
    }

    public function role(int $accountId, int $groupId): ?string
    {
        $r = $this->db->scalar(
            "SELECT m.role FROM memberships m JOIN family_groups g ON g.id = m.group_id AND g.status = 'active'
              WHERE m.group_id = ? AND m.account_id = ? AND m.status = 'approved'",
            [$groupId, $accountId],
        );
        return $r === null ? null : (string) $r;
    }

    public function isMember(int $accountId, int $groupId): bool
    {
        return $this->role($accountId, $groupId) !== null;
    }

    public function isAdmin(int $accountId, int $groupId): bool
    {
        return in_array($this->role($accountId, $groupId), ['owner', 'admin'], true);
    }

    public function isOwner(int $accountId, int $groupId): bool
    {
        return $this->role($accountId, $groupId) === 'owner';
    }
}

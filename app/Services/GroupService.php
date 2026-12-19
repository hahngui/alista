<?php
declare(strict_types=1);

namespace App\Services;

use App\Core\Database;
use App\Core\HttpException;
use App\Core\Secrets;
use App\Policies\GroupPolicy;
use App\Policies\ProfilePolicy;
use App\Services\Mail\EmailContent;
use App\Services\Mail\EmailService;

/**
 * Grupos, convites e participação (PRD 3.3, 20.3). Toda mudança confere o papel no servidor.
 * Situações de participação: pending, approved, declined, removed, left; uma por conta e grupo.
 */
final class GroupService
{
    public const int INVITE_DAYS = 30;

    public function __construct(
        private Database $db,
        private GroupPolicy $groups,
        private ProfilePolicy $profiles,
        private EmailService $email,
        private Audit $audit,
        private NotificationService $notifications,
    ) {
    }

    public static function validName(?string $name): string
    {
        $name = trim(preg_replace('/\s+/u', ' ', (string) $name) ?? '');
        $len = mb_strlen($name);
        if ($len < 2 || $len > 80) {
            throw new HttpException(422, 'Use um nome de grupo entre 2 e 80 caracteres.');
        }
        return $name;
    }

    /* ------------------------------------------------------------ consultas */

    /** @return list<array<string,mixed>> grupos ativos da conta (aprovados) e pedidos pendentes */
    public function groupsFor(int $accountId): array
    {
        return $this->db->all(
            "SELECT g.id, g.name, m.role, m.status,
                    (SELECT COUNT(*) FROM memberships x WHERE x.group_id = g.id AND x.status = 'approved') AS members,
                    CASE WHEN m.status = 'approved' AND m.role IN ('owner','admin')
                         THEN (SELECT COUNT(*) FROM memberships x WHERE x.group_id = g.id AND x.status = 'pending') ELSE 0 END AS pending
               FROM memberships m JOIN family_groups g ON g.id = m.group_id AND g.status = 'active'
              WHERE m.account_id = ? AND m.status IN ('approved','pending')
              ORDER BY m.status = 'pending', g.name",
            [$accountId],
        );
    }

    /** @return array<string,mixed> */
    public function group(int $groupId): array
    {
        return $this->db->one("SELECT id, name, status, created_at FROM family_groups WHERE id = ? AND status = 'active'", [$groupId])
            ?? throw new HttpException(404, 'Grupo não encontrado.');
    }

    /** Membros aprovados. Nunca inclui e-mail (o e-mail completo não aparece para familiares). */
    public function members(int $groupId): array
    {
        return $this->db->all(
            "SELECT m.id AS membership_id, m.account_id, m.role, a.display_name,
                    (SELECT p.id FROM profiles p WHERE p.kind = 'personal' AND p.account_id = m.account_id) AS profile_id
               FROM memberships m JOIN accounts a ON a.id = m.account_id
              WHERE m.group_id = ? AND m.status = 'approved'
              ORDER BY FIELD(m.role, 'owner', 'admin', 'member'), a.display_name",
            [$groupId],
        );
    }

    /** Pedidos pendentes para administradores: nome e e-mail mascarado. */
    public function pendingRequests(int $adminId, int $groupId): array
    {
        $this->requireAdmin($adminId, $groupId);
        $rows = $this->db->all(
            "SELECT m.id AS membership_id, a.display_name, a.email, m.requested_at
               FROM memberships m JOIN accounts a ON a.id = m.account_id
              WHERE m.group_id = ? AND m.status = 'pending' ORDER BY m.requested_at",
            [$groupId],
        );
        foreach ($rows as &$r) {
            $r['email_masked'] = Email::mask((string) $r['email']);
            unset($r['email']);
        }
        return $rows;
    }

    /** Perfis administrados que participam do grupo, com seus responsáveis. */
    public function managedProfiles(int $groupId): array
    {
        return $this->db->all(
            "SELECT p.id, p.display_name,
                    (SELECT GROUP_CONCAT(a.display_name ORDER BY a.display_name SEPARATOR ', ')
                       FROM profile_managers pm JOIN accounts a ON a.id = pm.account_id WHERE pm.profile_id = p.id) AS managers
               FROM group_profiles gp JOIN profiles p ON p.id = gp.profile_id AND p.kind = 'managed' AND p.status = 'active'
              WHERE gp.group_id = ? ORDER BY p.display_name",
            [$groupId],
        );
    }

    public function activeInvitations(int $adminId, int $groupId): array
    {
        $this->requireAdmin($adminId, $groupId);
        $rows = $this->db->all(
            'SELECT i.id, i.email, i.email_status, i.expires_at, i.created_at, a.display_name AS created_by_name,
                    (SELECT COUNT(*) FROM memberships m WHERE m.invitation_id = i.id) AS requests
               FROM invitations i JOIN accounts a ON a.id = i.created_by
              WHERE i.group_id = ? AND i.revoked_at IS NULL AND i.expires_at > UTC_TIMESTAMP(6)
              ORDER BY i.created_at DESC',
            [$groupId],
        );
        foreach ($rows as &$r) {
            $r['email'] = $r['email'] === null ? null : Email::mask((string) $r['email']);
        }
        return $rows;
    }

    /* ------------------------------------------------------------ criar e administrar */

    public function create(int $accountId, string $name): int
    {
        $name = self::validName($name);
        return $this->db->transaction(function (Database $db) use ($accountId, $name): int {
            $g = $db->insert('INSERT INTO family_groups (name, created_by) VALUES (?, ?)', [$name, $accountId]);
            $db->run("INSERT INTO memberships (group_id, account_id, role, status, decided_at, decided_by) VALUES (?, ?, 'owner', 'approved', UTC_TIMESTAMP(6), ?)", [$g, $accountId, $accountId]);
            $this->addProfileRow($g, $this->personalProfile($accountId), $accountId);
            $this->audit->log($accountId, 'group.created', 'group', $g);
            return $g;
        });
    }

    public function rename(int $adminId, int $groupId, string $name): void
    {
        $this->requireAdmin($adminId, $groupId);
        $this->db->run('UPDATE family_groups SET name = ? WHERE id = ?', [self::validName($name), $groupId]);
    }

    /**
     * Cria um convite (token imprevisível, só o hash fica no banco, validade de 30 dias).
     * Com e-mail, envia o link em ação explícita de convidar (PRD 15): nome do grupo e link, sem desejos.
     * @return array{token:string,id:int,emailed:?bool}
     */
    public function createInvitation(int $adminId, int $groupId, ?string $rawEmail = null): array
    {
        $this->requireAdmin($adminId, $groupId);
        $email = null;
        if ($rawEmail !== null && trim($rawEmail) !== '') {
            $email = Email::normalize($rawEmail) ?? throw new HttpException(422, 'Confira o e-mail do convite.');
            $sentToday = (int) $this->db->scalar("SELECT COUNT(*) FROM invitations WHERE created_by = ? AND email IS NOT NULL AND created_at > UTC_TIMESTAMP(6) - INTERVAL 1 DAY", [$adminId]);
            if ($sentToday >= 30) {
                throw new HttpException(429, 'Você já enviou muitos convites por e-mail hoje. Use o link para compartilhar.');
            }
        }
        $token = Secrets::token();
        $id = $this->db->insert(
            'INSERT INTO invitations (group_id, token_hash, created_by, email, expires_at) VALUES (?, ?, ?, ?, UTC_TIMESTAMP(6) + INTERVAL ' . self::INVITE_DAYS . ' DAY)',
            [$groupId, Secrets::tokenHash($token), $adminId, $email],
        );
        $emailed = null;
        if ($email !== null) {
            $group = $this->group($groupId);
            $inviter = (string) $this->db->scalar('SELECT display_name FROM accounts WHERE id = ?', [$adminId]);
            $link = $this->email->appUrl('/convite/' . $token);
            $emailed = $this->email->send('invitation', "invite:$id", $this->email->compose(
                $email,
                "Convite para o grupo {$group['name']} em A Lista",
                (new EmailContent('Você foi convidado para um grupo', "$inviter convidou você para o grupo \"{$group['name']}\"."))
                    ->paragraph("$inviter convidou você para o grupo \"{$group['name']}\" em A Lista.")
                    ->paragraph('Para entrar, abra o convite e confirme seu e-mail com o código que chega na hora.')
                    ->button('Abrir o convite', $link)
                    ->note('O convite vale por ' . self::INVITE_DAYS . ' dias.'),
            ));
            $this->db->run('UPDATE invitations SET email_status = ? WHERE id = ?', [$emailed ? 'sent' : 'failed', $id]);
        }
        return ['token' => $token, 'id' => $id, 'emailed' => $emailed];
    }

    public function revokeInvitation(int $adminId, int $groupId, int $invitationId): void
    {
        $this->requireAdmin($adminId, $groupId);
        $this->db->run('UPDATE invitations SET revoked_at = UTC_TIMESTAMP(6) WHERE id = ? AND group_id = ? AND revoked_at IS NULL', [$invitationId, $groupId]);
    }

    /**
     * Situação de um token de convite, sem revelar nada além do nome do grupo (PRD 3.3).
     * @return array{state:'valid'|'expired'|'revoked'|'invalid', invitation_id?:int, group_id?:int, group_name?:string}
     */
    public function inspectInvitation(string $token): array
    {
        if (!preg_match('/^[A-Za-z0-9_-]{20,100}$/', $token)) {
            return ['state' => 'invalid'];
        }
        $i = $this->db->one(
            'SELECT i.id, i.group_id, g.name, g.status, i.revoked_at, i.expires_at > UTC_TIMESTAMP(6) AS alive
               FROM invitations i JOIN family_groups g ON g.id = i.group_id WHERE i.token_hash = ?',
            [Secrets::tokenHash($token)],
        );
        if ($i === null) {
            return ['state' => 'invalid'];
        }
        $state = match (true) {
            $i['revoked_at'] !== null || $i['status'] !== 'active' => 'revoked',
            !(int) $i['alive'] => 'expired',
            default => 'valid',
        };
        return ['state' => $state, 'invitation_id' => (int) $i['id'], 'group_id' => (int) $i['group_id'], 'group_name' => (string) $i['name']];
    }

    /**
     * Entra no grupo pelo convite, na hora (19/12/2026: Gui pediu acesso simples; antes era pedido
     * pendente com aprovação do administrador). Quem tem o link entra; o administrador pode remover
     * depois e cancelar o link. Os desejos ativos da pessoa passam a ser vistos pelo grupo.
     * Pedidos antigos ainda pendentes são aprovados pelo mesmo caminho.
     * @return 'joined'|'already_member'
     */
    public function requestJoin(int $accountId, string $token): string
    {
        $inv = $this->inspectInvitation($token);
        if ($inv['state'] !== 'valid') {
            throw new HttpException(410, 'Este convite não está mais válido. Peça um novo link a quem convidou você.');
        }
        return $this->db->transaction(function (Database $db) use ($accountId, $inv): string {
            $m = $db->one('SELECT id, status FROM memberships WHERE group_id = ? AND account_id = ? FOR UPDATE', [$inv['group_id'], $accountId]);
            if ($m !== null && $m['status'] === 'approved') {
                return 'already_member';
            }
            if ($m === null) {
                $db->run("INSERT INTO memberships (group_id, account_id, role, status, invitation_id, decided_at) VALUES (?, ?, 'member', 'approved', ?, UTC_TIMESTAMP(6))", [$inv['group_id'], $accountId, $inv['invitation_id']]);
            } else {
                $db->run("UPDATE memberships SET status = 'approved', role = 'member', invitation_id = ?, requested_at = UTC_TIMESTAMP(6), decided_at = UTC_TIMESTAMP(6), decided_by = NULL WHERE id = ?", [$inv['invitation_id'], $m['id']]);
            }
            $this->addProfileRow((int) $inv['group_id'], $this->personalProfile($accountId), $accountId);
            $this->audit->log($accountId, 'group.joined', 'group', (int) $inv['group_id']);
            $this->notifyAdminsJoined((int) $inv['group_id'], (string) $inv['group_name'], $accountId);
            return 'joined';
        });
    }

    public function approve(int $adminId, int $membershipId): void
    {
        $m = $this->decide($adminId, $membershipId, 'approved');
        $this->addProfileRow((int) $m['group_id'], $this->personalProfile((int) $m['account_id']), $adminId);
        $this->notifyDecision((int) $m['account_id'], (int) $m['group_id'], true);
    }

    public function decline(int $adminId, int $membershipId): void
    {
        $m = $this->decide($adminId, $membershipId, 'declined');
        $this->notifyDecision((int) $m['account_id'], (int) $m['group_id'], false);
    }

    /** Remoção por administrador. O responsável (owner) só sai pelo próprio fluxo. */
    public function remove(int $adminId, int $membershipId): void
    {
        $m = $this->membership($membershipId);
        $this->requireAdmin($adminId, (int) $m['group_id']);
        if ($m['status'] !== 'approved') {
            throw new HttpException(409, 'Essa pessoa não participa do grupo.');
        }
        if ($m['role'] === 'owner') {
            throw new HttpException(403, 'O responsável pelo grupo não pode ser removido.');
        }
        if ($m['role'] === 'admin' && !$this->groups->isOwner($adminId, (int) $m['group_id'])) {
            throw new HttpException(403, 'Só o responsável pelo grupo remove administradores.');
        }
        if ((int) $m['account_id'] === $adminId) {
            throw new HttpException(409, 'Para sair do grupo, use "Sair do grupo".');
        }
        $this->db->transaction(function (Database $db) use ($m, $adminId): void {
            $db->run("UPDATE memberships SET status = 'removed', role = 'member', decided_at = UTC_TIMESTAMP(6), decided_by = ? WHERE id = ?", [$adminId, $m['id']]);
            $this->detachAccount((int) $m['group_id'], (int) $m['account_id']);
            $this->audit->log($adminId, 'group.member_removed', 'group', (int) $m['group_id'], ['account' => (int) $m['account_id']]);
        });
    }

    /** Saída voluntária. O último responsável precisa transferir ou encerrar antes (PRD 3.3). */
    public function leave(int $accountId, int $groupId): void
    {
        $role = $this->groups->role($accountId, $groupId) ?? throw new HttpException(404, 'Você não participa deste grupo.');
        if ($role === 'owner') {
            $owners = (int) $this->db->scalar("SELECT COUNT(*) FROM memberships WHERE group_id = ? AND role = 'owner' AND status = 'approved'", [$groupId]);
            if ($owners <= 1) {
                throw new HttpException(409, 'Você é o responsável pelo grupo. Transfira a função para outra pessoa ou encerre o grupo.');
            }
        }
        $this->db->transaction(function (Database $db) use ($accountId, $groupId): void {
            $db->run("UPDATE memberships SET status = 'left', role = 'member', decided_at = UTC_TIMESTAMP(6), decided_by = ? WHERE group_id = ? AND account_id = ?", [$accountId, $groupId, $accountId]);
            $this->detachAccount($groupId, $accountId);
            $this->audit->log($accountId, 'group.left', 'group', $groupId);
        });
    }

    /** Responsável nomeia ou retira administradores. */
    public function setRole(int $ownerId, int $membershipId, string $role): void
    {
        if (!in_array($role, ['admin', 'member'], true)) {
            throw new HttpException(422, 'Papel inválido.');
        }
        $m = $this->membership($membershipId);
        if (!$this->groups->isOwner($ownerId, (int) $m['group_id'])) {
            throw new HttpException(403, 'Só o responsável pelo grupo muda papéis.');
        }
        if ($m['status'] !== 'approved' || $m['role'] === 'owner') {
            throw new HttpException(409, 'Não é possível mudar o papel dessa pessoa.');
        }
        $this->db->run('UPDATE memberships SET role = ? WHERE id = ?', [$role, $membershipId]);
        $this->audit->log($ownerId, 'group.role_' . $role, 'group', (int) $m['group_id'], ['account' => (int) $m['account_id']]);
    }

    /** Transfere a responsabilidade; quem transfere vira administrador. */
    public function transferOwnership(int $ownerId, int $membershipId): void
    {
        $m = $this->membership($membershipId);
        $groupId = (int) $m['group_id'];
        if (!$this->groups->isOwner($ownerId, $groupId)) {
            throw new HttpException(403, 'Só o responsável pelo grupo transfere a função.');
        }
        if ($m['status'] !== 'approved' || (int) $m['account_id'] === $ownerId) {
            throw new HttpException(409, 'Escolha outra pessoa que participa do grupo.');
        }
        $this->db->transaction(function (Database $db) use ($ownerId, $membershipId, $groupId, $m): void {
            $db->run("UPDATE memberships SET role = 'owner' WHERE id = ?", [$membershipId]);
            $db->run("UPDATE memberships SET role = 'admin' WHERE group_id = ? AND account_id = ?", [$groupId, $ownerId]);
            $this->audit->log($ownerId, 'group.ownership_transferred', 'group', $groupId, ['to' => (int) $m['account_id']]);
        });
    }

    /**
     * Encerra o grupo: revoga convites, acessos e compartilhamentos daquele grupo (PRD 3.3).
     * Desejos compartilhados em outros grupos continuam acessíveis por lá.
     */
    public function close(int $ownerId, int $groupId): void
    {
        if (!$this->groups->isOwner($ownerId, $groupId)) {
            throw new HttpException(403, 'Só o responsável encerra o grupo.');
        }
        $this->db->transaction(function (Database $db) use ($ownerId, $groupId): void {
            $db->run("UPDATE family_groups SET status = 'closed', closed_at = UTC_TIMESTAMP(6) WHERE id = ?", [$groupId]);
            $db->run('UPDATE invitations SET revoked_at = UTC_TIMESTAMP(6) WHERE group_id = ? AND revoked_at IS NULL', [$groupId]);
            $db->run("UPDATE memberships SET status = 'removed', decided_at = UTC_TIMESTAMP(6), decided_by = ? WHERE group_id = ? AND status = 'pending'", [$ownerId, $groupId]);
            $db->run('DELETE FROM wish_shares WHERE group_id = ?', [$groupId]);
            $db->run('DELETE FROM group_profiles WHERE group_id = ?', [$groupId]);
            $this->audit->log($ownerId, 'group.closed', 'group', $groupId);
        });
    }

    /* ------------------------------------------------------------ perfis administrados no grupo */

    public function addManagedProfile(int $accountId, int $groupId, int $profileId): void
    {
        if (!$this->groups->isMember($accountId, $groupId)) {
            throw new HttpException(403, 'Você não participa deste grupo.');
        }
        if (!$this->profiles->isManagerOf($accountId, $profileId)) {
            throw new HttpException(403, 'Você não é responsável por esse perfil.');
        }
        $this->addProfileRow($groupId, $profileId, $accountId);
    }

    public function removeManagedProfile(int $accountId, int $groupId, int $profileId): void
    {
        if (!$this->profiles->isManagerOf($accountId, $profileId)) {
            throw new HttpException(403, 'Você não é responsável por esse perfil.');
        }
        $this->detachProfile($groupId, $profileId);
    }

    /* ------------------------------------------------------------ internos */

    private function decide(int $adminId, int $membershipId, string $status): array
    {
        $m = $this->membership($membershipId);
        $this->requireAdmin($adminId, (int) $m['group_id']);
        $n = $this->db->run(
            "UPDATE memberships SET status = ?, decided_at = UTC_TIMESTAMP(6), decided_by = ? WHERE id = ? AND status = 'pending'",
            [$status, $adminId, $membershipId],
        )->rowCount();
        if ($n !== 1) {
            throw new HttpException(409, 'Esse pedido já foi respondido.');
        }
        return $m;
    }

    private function notifyDecision(int $accountId, int $groupId, bool $approved): void
    {
        $a = $this->db->one('SELECT email, display_name FROM accounts WHERE id = ?', [$accountId]);
        $g = $this->db->one('SELECT name FROM family_groups WHERE id = ?', [$groupId]);
        if ($a === null || $g === null) {
            return;
        }
        $content = $approved
            ? (new EmailContent('Sua entrada foi aprovada', "Você entrou no grupo \"{$g['name']}\"."))
                ->paragraph("Seu pedido para entrar no grupo \"{$g['name']}\" foi aprovado.")
                ->paragraph('Entre em A Lista para ver a família e adicionar seus desejos.')
                ->button('Ver a família', $this->email->appUrl('/familia'))
            : (new EmailContent('Sobre seu pedido de entrada'))
                ->paragraph("Seu pedido para entrar no grupo \"{$g['name']}\" não foi aprovado.")
                ->paragraph('Se achar que foi engano, fale com quem convidou você.');
        $this->notifications->notify($accountId, 'group', $approved ? "Você entrou em {$g['name']}" : "Pedido de entrada em {$g['name']} não aprovado", null, $approved ? '/familia/grupos/' . $groupId : null, null, 'group', $groupId);
        $this->email->send('membership', 'membership:' . $groupId . ':' . $accountId . ':' . bin2hex(random_bytes(6)), $this->email->compose(
            (string) $a['email'],
            $approved ? 'Sua entrada no grupo foi aprovada' : 'Sobre seu pedido de entrada',
            $content,
        ), $accountId);
    }

    /** Aviso na central para quem administra: alguém entrou pelo convite (pode remover se não reconhecer). */
    private function notifyAdminsJoined(int $groupId, string $groupName, int $accountId): void
    {
        $name = (string) $this->db->scalar('SELECT display_name FROM accounts WHERE id = ?', [$accountId]);
        $admins = $this->db->all("SELECT account_id FROM memberships WHERE group_id = ? AND status = 'approved' AND role IN ('owner','admin') AND account_id <> ?", [$groupId, $accountId]);
        foreach ($admins as $a) {
            $this->notifications->notify((int) $a['account_id'], 'group', ($name !== '' ? $name : 'Alguém') . ' entrou em ' . $groupName, 'Entrou pelo link de convite. Se não reconhecer, remova na página do grupo.', '/familia/grupos/' . $groupId, 'joined:' . $groupId . ':' . $accountId . ':' . $a['account_id'], 'group', $groupId);
        }
    }

    /** @return array<string,mixed> */
    private function membership(int $membershipId): array
    {
        return $this->db->one('SELECT id, group_id, account_id, role, status FROM memberships WHERE id = ?', [$membershipId])
            ?? throw new HttpException(404, 'Participação não encontrada.');
    }

    private function requireAdmin(int $accountId, int $groupId): void
    {
        if (!$this->groups->isAdmin($accountId, $groupId)) {
            throw new HttpException(403, 'Só administradores do grupo podem fazer isso.');
        }
    }

    private function personalProfile(int $accountId): int
    {
        return (int) $this->db->scalar("SELECT id FROM profiles WHERE kind = 'personal' AND account_id = ?", [$accountId]);
    }

    /**
     * Põe o perfil no grupo e compartilha com o grupo todos os desejos ativos dele (19/12/2026:
     * por padrão tudo é visto por todos os grupos; quem quiser tira depois na edição do desejo).
     */
    private function addProfileRow(int $groupId, int $profileId, int $by): void
    {
        $this->db->run('INSERT IGNORE INTO group_profiles (group_id, profile_id, added_by) VALUES (?, ?, ?)', [$groupId, $profileId, $by]);
        $this->db->run(
            "INSERT IGNORE INTO wish_shares (wish_id, group_id, shared_by) SELECT w.id, ?, ? FROM wishes w WHERE w.profile_id = ? AND w.status = 'active'",
            [$groupId, $by, $profileId],
        );
    }

    /**
     * Ao sair ou ser removido: retira o perfil pessoal da conta e os administrados que nenhum outro
     * membro aprovado administra, com os compartilhamentos deles naquele grupo (PRD 20.3).
     * Acessos por outros grupos continuam valendo.
     */
    private function detachAccount(int $groupId, int $accountId): void
    {
        $this->detachProfile($groupId, $this->personalProfile($accountId));
        $managed = $this->db->all(
            "SELECT pm.profile_id FROM profile_managers pm JOIN group_profiles gp ON gp.profile_id = pm.profile_id AND gp.group_id = ?
              WHERE pm.account_id = ? AND NOT EXISTS (
                    SELECT 1 FROM profile_managers o JOIN memberships m ON m.account_id = o.account_id AND m.group_id = ? AND m.status = 'approved'
                     WHERE o.profile_id = pm.profile_id AND o.account_id <> pm.account_id)",
            [$groupId, $accountId, $groupId],
        );
        foreach ($managed as $r) {
            $this->detachProfile($groupId, (int) $r['profile_id']);
        }
    }

    private function detachProfile(int $groupId, int $profileId): void
    {
        $this->db->run('DELETE s FROM wish_shares s JOIN wishes w ON w.id = s.wish_id WHERE s.group_id = ? AND w.profile_id = ?', [$groupId, $profileId]);
        $this->db->run('DELETE FROM group_profiles WHERE group_id = ? AND profile_id = ?', [$groupId, $profileId]);
    }
}

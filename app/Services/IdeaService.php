<?php
declare(strict_types=1);

namespace App\Services;

use App\Core\Database;
use App\Core\HttpException;
use App\Policies\ProfilePolicy;
use App\Policies\WishPolicy;
use App\Services\Http\BlockedUrl;
use App\Services\Http\UrlGuard;

/**
 * Ideias privadas para surpreender (PRD 13.2). Ficam fora da lista do destinatário e não mudam nada nela.
 * O destinatário é excluído sempre, inclusive como colaborador. Sem vínculo com um desejo,
 * a ideia não impede compra duplicada, e a tela avisa isso.
 */
final class IdeaService
{
    public function __construct(
        private Database $db,
        private ProfilePolicy $profiles,
        private WishPolicy $wishes,
        private NotificationService $notifications,
    ) {
    }

    /** @return array{ok:bool,id?:int,errors?:array<string,string>} */
    public function create(int $ownerId, int $recipientId, array $in): array
    {
        $this->assertGiver($ownerId, $recipientId);
        [$data, $errors] = $this->validate($in);
        if ($errors) {
            return ['ok' => false, 'errors' => $errors];
        }
        $id = $this->db->insert(
            'INSERT INTO ideas (recipient_profile_id, owner_account_id, title, notes, budget_cents, currency) VALUES (?, ?, ?, ?, ?, ?)',
            [$recipientId, $ownerId, $data['title'], $data['notes'], $data['budget_cents'], $data['currency']],
        );
        return ['ok' => true, 'id' => $id];
    }

    /** @return array{ok:bool,errors?:array<string,string>} */
    public function update(int $accountId, int $ideaId, array $in): array
    {
        $this->access($accountId, $ideaId);
        [$data, $errors] = $this->validate($in);
        if ($errors) {
            return ['ok' => false, 'errors' => $errors];
        }
        $this->db->run('UPDATE ideas SET title = ?, notes = ?, budget_cents = ?, currency = ? WHERE id = ?', [$data['title'], $data['notes'], $data['budget_cents'], $data['currency'], $ideaId]);
        return ['ok' => true];
    }

    /**
     * @return array{idea:array, owner:bool, collaborators:list<array>, links:list<array>, media:list<array>, eligible:list<array>, wishes:list<array>}
     */
    public function view(int $accountId, int $ideaId): array
    {
        $idea = $this->access($accountId, $ideaId);
        $owner = (int) $idea['owner_account_id'] === $accountId;
        $idea['recipient_name'] = (string) $this->db->scalar('SELECT display_name FROM profiles WHERE id = ?', [(int) $idea['recipient_profile_id']]);
        $idea['owner_name'] = (string) $this->db->scalar('SELECT display_name FROM accounts WHERE id = ?', [(int) $idea['owner_account_id']]);
        $idea['buyer_name'] = $idea['buyer_account_id'] ? (string) $this->db->scalar('SELECT display_name FROM accounts WHERE id = ?', [(int) $idea['buyer_account_id']]) : null;
        // Desejo que saiu da lista ou deixou de ser compartilhado: sem título nem link quebrado.
        $idea['linked_available'] = $idea['linked_wish_id'] !== null && $this->wishes->canViewAsGiver($accountId, (int) $idea['linked_wish_id']);
        $idea['linked_title'] = $idea['linked_available'] ? (string) $this->db->scalar('SELECT title FROM wishes WHERE id = ?', [(int) $idea['linked_wish_id']]) : null;
        return [
            'idea' => $idea,
            'owner' => $owner,
            'collaborators' => $this->db->all('SELECT a.id, a.display_name FROM idea_collaborators c JOIN accounts a ON a.id = c.account_id WHERE c.idea_id = ? ORDER BY a.display_name', [$ideaId]),
            'links' => $this->db->all('SELECT id, url, label FROM idea_links WHERE idea_id = ? ORDER BY id', [$ideaId]),
            'media' => $this->db->all('SELECT id, width, height FROM media WHERE idea_id = ? AND deleted_at IS NULL ORDER BY id', [$ideaId]),
            'eligible' => $owner ? $this->eligible($ideaId, (int) $idea['recipient_profile_id'], (int) $idea['owner_account_id']) : [],
            // Desejos do destinatário que esta conta pode ver, para vincular e reservar.
            'wishes' => array_values(array_filter(
                $this->db->all("SELECT w.id, w.title FROM wishes w WHERE w.profile_id = ? AND w.status = 'active' ORDER BY w.title LIMIT 200", [(int) $idea['recipient_profile_id']]),
                fn (array $w): bool => $this->wishes->canViewAsGiver($accountId, (int) $w['id']),
            )),
        ];
    }

    /** @return list<array> */
    public function mine(int $accountId, bool $archived = false): array
    {
        return $this->db->all(
            "SELECT i.*, p.display_name AS recipient_name FROM ideas i JOIN profiles p ON p.id = i.recipient_profile_id
              WHERE (i.status = 'archived') = " . ($archived ? 1 : 0) . " AND (i.owner_account_id = ? OR EXISTS (SELECT 1 FROM idea_collaborators c WHERE c.idea_id = i.id AND c.account_id = ?))
                AND NOT (p.kind = 'personal' AND p.account_id = ?)
              ORDER BY i.status = 'done', i.updated_at DESC",
            [$accountId, $accountId, $accountId],
        );
    }

    public function addCollaborator(int $ownerId, int $ideaId, int $accountId): void
    {
        $idea = $this->owned($ownerId, $ideaId);
        if (!in_array($accountId, array_column($this->eligible($ideaId, (int) $idea['recipient_profile_id'], $ownerId), 'id'), true)) {
            throw new HttpException(422, 'Essa pessoa não pode colaborar nesta ideia.');
        }
        $this->db->run('INSERT IGNORE INTO idea_collaborators (idea_id, account_id, added_by) VALUES (?, ?, ?)', [$ideaId, $accountId, $ownerId]);
        $this->notifications->notify($accountId, 'collective', 'Você foi chamado para uma ideia de presente', 'Abra para ver e combinar.', '/vou-presentear/ideias/' . $ideaId, 'idea-collab:' . $ideaId, 'idea', $ideaId);
    }

    public function removeCollaborator(int $ownerId, int $ideaId, int $accountId): void
    {
        // Quem foi chamado pode sair sozinho; tirar outra pessoa é só de quem criou.
        $ownerId === $accountId ? $this->access($ownerId, $ideaId) : $this->owned($ownerId, $ideaId);
        $this->db->run('DELETE FROM idea_collaborators WHERE idea_id = ? AND account_id = ?', [$ideaId, $accountId]);
        $this->db->run('UPDATE ideas SET buyer_account_id = NULL WHERE id = ? AND buyer_account_id = ?', [$ideaId, $accountId]);
    }

    public function addLink(int $accountId, int $ideaId, string $url, string $label): void
    {
        $this->access($accountId, $ideaId);
        $url = WishInput::completeUrl(trim($url));
        try {
            (new UrlGuard())->parse($url);
        } catch (BlockedUrl) {
            throw new HttpException(422, 'Esse link não parece completo. Copie o endereço da página da loja e cole aqui.');
        }
        $this->db->run('INSERT INTO idea_links (idea_id, url, label, added_by) VALUES (?, ?, ?, ?)', [$ideaId, mb_substr($url, 0, 2048), mb_substr(WishInput::text($label), 0, 120) ?: null, $accountId]);
    }

    public function removeLink(int $accountId, int $ideaId, int $linkId): void
    {
        $this->access($accountId, $ideaId);
        $this->db->run('DELETE FROM idea_links WHERE id = ? AND idea_id = ?', [$linkId, $ideaId]);
    }

    public function attachMedia(int $accountId, int $ideaId, int $mediaId): void
    {
        $this->access($accountId, $ideaId);
        $this->db->run('UPDATE media SET idea_id = ? WHERE id = ? AND owner_account_id = ?', [$ideaId, $mediaId, $accountId]);
    }

    public function setBuyer(int $accountId, int $ideaId, ?int $buyerId): void
    {
        $idea = $this->access($accountId, $ideaId);
        if ($buyerId !== null && $buyerId !== (int) $idea['owner_account_id']
            && !$this->db->scalar('SELECT 1 FROM idea_collaborators WHERE idea_id = ? AND account_id = ?', [$ideaId, $buyerId])) {
            throw new HttpException(422, 'Escolha alguém que participa da ideia.');
        }
        $this->db->run('UPDATE ideas SET buyer_account_id = ? WHERE id = ?', [$buyerId, $ideaId]);
        if ($buyerId !== null && $buyerId !== $accountId && $buyerId !== (int) $idea['buyer_account_id']) {
            $this->notifications->notify($buyerId, 'collective', 'Você ficou de comprar um presente', 'Abra a ideia para ver o que combinaram.', '/vou-presentear/ideias/' . $ideaId, null, 'idea', $ideaId);
        }
    }

    /** Vincula a um desejo da lista (para depois reservar as unidades pelo fluxo normal). */
    public function linkWish(int $accountId, int $ideaId, ?int $wishId): void
    {
        $idea = $this->access($accountId, $ideaId);
        if ($wishId !== null) {
            $profile = $this->db->scalar('SELECT profile_id FROM wishes WHERE id = ?', [$wishId]);
            if ((int) $profile !== (int) $idea['recipient_profile_id'] || !$this->wishes->canViewAsGiver($accountId, $wishId)) {
                throw new HttpException(404, 'Desejo não encontrado.');
            }
        }
        $this->db->run('UPDATE ideas SET linked_wish_id = ? WHERE id = ?', [$wishId, $ideaId]);
    }

    public function setStatus(int $accountId, int $ideaId, string $status): void
    {
        $this->owned($accountId, $ideaId);
        if (!in_array($status, ['active', 'done', 'archived'], true)) {
            throw new HttpException(422, 'Situação inválida.');
        }
        $this->db->run('UPDATE ideas SET status = ? WHERE id = ?', [$status, $ideaId]);
    }

    /** Acesso de dono ou colaborador, e nunca do destinatário (mesmo que tenha sido adicionado por engano). */
    public function access(int $accountId, int $ideaId): array
    {
        $idea = $this->db->one('SELECT * FROM ideas WHERE id = ?', [$ideaId]);
        if ($idea === null || $this->profiles->isOwnPersonal($accountId, (int) $idea['recipient_profile_id'])) {
            throw new HttpException(404, 'Ideia não encontrada.');
        }
        if ((int) $idea['owner_account_id'] !== $accountId && !$this->db->scalar('SELECT 1 FROM idea_collaborators WHERE idea_id = ? AND account_id = ?', [$ideaId, $accountId])) {
            throw new HttpException(404, 'Ideia não encontrada.');
        }
        return $idea;
    }

    private function owned(int $accountId, int $ideaId): array
    {
        $idea = $this->access($accountId, $ideaId);
        if ((int) $idea['owner_account_id'] !== $accountId) {
            throw new HttpException(404, 'Ideia não encontrada.');
        }
        return $idea;
    }

    private function assertGiver(int $accountId, int $profileId): void
    {
        if ($this->profiles->isOwnPersonal($accountId, $profileId) || !$this->profiles->canViewAsGiver($accountId, $profileId)) {
            throw new HttpException(404, 'Perfil não encontrado.');
        }
    }

    /** @return list<array{id:int,display_name:string}> */
    private function eligible(int $ideaId, int $recipientId, int $ownerId): array
    {
        $rows = $this->db->all(
            "SELECT DISTINCT a.id, a.display_name FROM accounts a
               JOIN memberships m ON m.account_id = a.id AND m.status = 'approved'
               JOIN family_groups g ON g.id = m.group_id AND g.status = 'active'
               JOIN group_profiles gp ON gp.group_id = g.id AND gp.profile_id = ?
              WHERE a.id <> ? AND NOT EXISTS (SELECT 1 FROM profiles p WHERE p.id = ? AND p.kind = 'personal' AND p.account_id = a.id)
                AND NOT EXISTS (SELECT 1 FROM idea_collaborators c WHERE c.idea_id = ? AND c.account_id = a.id)
              ORDER BY a.display_name",
            [$recipientId, $ownerId, $recipientId, $ideaId],
        );
        return array_map(static fn ($r) => ['id' => (int) $r['id'], 'display_name' => (string) $r['display_name']], $rows);
    }

    /** @return array{0:array,1:array<string,string>} */
    private function validate(array $in): array
    {
        $errors = [];
        $title = mb_substr(WishInput::text($in['title'] ?? ''), 0, 160);
        if ($title === '') {
            $errors['title'] = 'Dê um nome para a ideia.';
        }
        $currency = \App\Services\Import\Money::normalizeCurrency((string) ($in['currency'] ?? 'BRL')) ?? 'BRL';
        $budget = null;
        if (trim((string) ($in['budget'] ?? '')) !== '') {
            $budget = $currency === 'BRL' ? CollectiveService::cents($in['budget']) : \App\Services\Import\Money::toCents((string) $in['budget'], $currency);
            if ($budget === null) {
                $errors['budget'] = 'Digite um valor como 150,00.';
            }
        }
        return [[
            'title' => $title, 'notes' => mb_substr(WishInput::multiline($in['notes'] ?? ''), 0, 2000) ?: null,
            'budget_cents' => $budget, 'currency' => $budget !== null ? $currency : null,
        ], $errors];
    }
}

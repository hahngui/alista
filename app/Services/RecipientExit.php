<?php
declare(strict_types=1);

namespace App\Services;

use App\Core\Database;

/**
 * Um perfil que recebia presentes deixou A Lista (conta excluída ou perfil administrado excluído):
 * tira os desejos de circulação, encerra os compromissos ligados a ele e apaga gostos e tamanhos.
 * Quem já tinha escolhido um presente fica sabendo por um aviso sem detalhes.
 */
final class RecipientExit
{
    public function __construct(private NotificationService $notifications)
    {
    }

    /** Roda dentro da transação de quem chama. @return list<int> contas que tinham presente reservado, comprado ou em coletivo */
    public function retire(Database $db, int $profileId): array
    {
        $affected = array_map('intval', array_column($db->all(
            "SELECT DISTINCT r.author_account_id AS a FROM reservations r JOIN wish_units u ON u.id = r.wish_unit_id JOIN wishes w ON w.id = u.wish_id
              WHERE w.profile_id = ? AND r.status IN ('reserved','purchased') AND r.author_account_id IS NOT NULL",
            [$profileId],
        ), 'a'));
        $db->run("UPDATE reservations r JOIN wish_units u ON u.id = r.wish_unit_id JOIN wishes w ON w.id = u.wish_id SET r.status = 'closed' WHERE w.profile_id = ? AND r.status IN ('reserved','purchased')", [$profileId]);
        // Coletivo: quem já pagou precisa receber de volta, e todos os que participam ficam sabendo.
        foreach ($db->all("SELECT id, status FROM gift_pools WHERE recipient_profile_id = ? AND status IN ('open','committed','purchasing','purchased') FOR UPDATE", [$profileId]) as $g) {
            if ($g['status'] !== 'purchased') { // já comprado: o presente existe, quem organiza decide com o grupo
                CollectiveService::closeByWishChange($db, (int) $g['id']);
            }
            array_push($affected, ...array_map('intval', array_column($db->all("SELECT account_id FROM pool_members WHERE pool_id = ? AND status IN ('coordinator','joined')", [(int) $g['id']]), 'account_id')));
        }
        $db->run('DELETE s FROM wish_shares s JOIN wishes w ON w.id = s.wish_id WHERE w.profile_id = ?', [$profileId]);
        $db->run("UPDATE wishes SET status = 'archived', archived_at = COALESCE(archived_at, UTC_TIMESTAMP(6)) WHERE profile_id = ? AND status IN ('draft','active')", [$profileId]);
        // Cópias pessoais: some o conteúdo livre; quem já comprou mantém só o próprio registro mínimo.
        $db->run('UPDATE wishes SET description = NULL, source_url = NULL, variant_sku = NULL WHERE profile_id = ?', [$profileId]);
        $db->run('DELETE FROM group_profiles WHERE profile_id = ?', [$profileId]);
        $db->run('DELETE FROM profile_preferences WHERE profile_id = ?', [$profileId]);
        $db->run('DELETE FROM profile_sizes WHERE profile_id = ?', [$profileId]);
        $db->run('DELETE c FROM idea_collaborators c JOIN ideas i ON i.id = c.idea_id WHERE i.recipient_profile_id = ?', [$profileId]);
        $db->run("UPDATE ideas SET status = 'archived' WHERE recipient_profile_id = ?", [$profileId]);
        $db->run("UPDATE questions SET status = 'closed' WHERE profile_id = ? AND status = 'open'", [$profileId]);
        return array_values(array_unique($affected));
    }

    /**
     * Amigo-secreto: suspende o que depende do perfil e avisa quem organiza; nada é redistribuído.
     * @param string $key torna o aviso único por saída
     */
    public function leaveExchanges(Database $db, int $profileId, int $exceptAccountId, string $key): void
    {
        foreach ($db->all(
            "SELECT DISTINCT x.id, x.organizer_account_id FROM exchanges x JOIN exchange_participants p ON p.exchange_id = x.id
              WHERE p.profile_id = ? AND x.status IN ('inviting','drawn') AND x.organizer_account_id <> ?",
            [$profileId, $exceptAccountId],
        ) as $x) {
            $this->notifications->notify((int) $x['organizer_account_id'], 'exchange', 'Um participante saiu do amigo-secreto', 'Revise os participantes. Se o sorteio já foi feito, será preciso sortear de novo.', '/amigo-secreto/' . (int) $x['id'], 'exchange-left:' . $x['id'] . ':' . $key, 'exchange', (int) $x['id']);
        }
        $db->run("UPDATE exchange_participants SET status = 'declined' WHERE profile_id = ?", [$profileId]);
    }

    /** @param list<int> $accounts */
    public function tellGivers(array $accounts, int $exceptAccountId, string $key): void
    {
        foreach (array_unique($accounts) as $a) {
            if ($a !== $exceptAccountId) {
                $this->notifications->notify($a, 'reservation', 'Um presente que você escolheu saiu da lista', 'A pessoa não está mais em A Lista. Se você já comprou, o presente continua sendo seu.', '/vou-presentear', 'recipient-gone:' . $key . ':' . $a, null, null);
            }
        }
    }
}

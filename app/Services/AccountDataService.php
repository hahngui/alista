<?php
declare(strict_types=1);

namespace App\Services;

use App\Core\Database;
use App\Core\HttpException;

/**
 * Exportação e exclusão de conta (PRD 20.3, CA-60).
 * A exportação traz só o que é da pessoa, sem segredos sobre ela: nada de reservas na própria lista,
 * autores de perguntas, sorteados alheios, coletivos ou ideias para ela.
 */
final class AccountDataService
{
    public function __construct(private Database $db, private NotificationService $notifications, private Audit $audit)
    {
    }

    /** @return array<string,mixed> */
    public function export(int $accountId): array
    {
        $acc = $this->db->one('SELECT id, email, display_name, timezone, created_at FROM accounts WHERE id = ?', [$accountId]) ?? throw new HttpException(404, 'Conta não encontrada.');
        $profiles = $this->db->all(
            "SELECT p.id, p.kind, p.display_name, p.birth_day, p.birth_month FROM profiles p
              WHERE p.status = 'active' AND ((p.kind = 'personal' AND p.account_id = ?) OR EXISTS (SELECT 1 FROM profile_managers pm WHERE pm.profile_id = p.id AND pm.account_id = ?))",
            [$accountId, $accountId],
        );
        $ids = array_map('intval', array_column($profiles, 'id'));
        $in = $ids ? implode(',', $ids) : '0';
        // Desejos sem nenhum dado de reserva (projeção do titular).
        $wishes = $this->db->all(
            "SELECT w.id, w.profile_id, w.type, w.status, w.title, w.description, w.category, w.quantity_requested, w.variant_size, w.variant_color,
                    w.variant_model, w.variant_sku, w.alternatives, w.is_favorite, w.manual_price_cents, w.manual_currency, w.source_url, w.created_at
               FROM wishes w WHERE w.profile_id IN ($in) ORDER BY w.profile_id, w.id",
        );
        $offers = $this->db->all("SELECT o.wish_id, o.url, o.price_cents, o.currency, o.price_kind, o.observed_at FROM offers o JOIN wishes w ON w.id = o.wish_id WHERE w.profile_id IN ($in)");
        return [
            'exported_at' => gmdate('c'),
            'account' => $acc,
            'profiles' => $profiles,
            'preferences' => $this->db->all("SELECT * FROM profile_preferences WHERE profile_id IN ($in)"),
            'sizes' => $this->db->all("SELECT profile_id, item, size, brand, note FROM profile_sizes WHERE profile_id IN ($in)"),
            'wishes' => $wishes,
            'offers' => $offers,
            'groups' => $this->db->all("SELECT g.name, m.role, m.status, m.requested_at FROM memberships m JOIN family_groups g ON g.id = m.group_id WHERE m.account_id = ?", [$accountId]),
            // Compromissos que a própria pessoa assumiu como quem presenteia.
            'my_gifts' => $this->db->all(
                "SELECT s.title, s.recipient_name, r.status, r.created_at FROM reservations r JOIN reservation_snapshots s ON s.reservation_id = r.id WHERE r.author_account_id = ? AND r.gift_pool_id IS NULL",
                [$accountId],
            ),
            'my_collectives' => $this->db->all("SELECT gp.title, pm.status, pm.pledged_cents, pm.confirmed_cents FROM pool_members pm JOIN gift_pools gp ON gp.id = pm.pool_id WHERE pm.account_id = ?", [$accountId]),
            'questions_sent' => $this->db->all('SELECT body, answer, status, created_at FROM questions WHERE author_account_id = ?', [$accountId]),
            'questions_received' => $this->db->all("SELECT body, answer, status, created_at FROM questions WHERE profile_id IN ($in) AND author_account_id <> ?", [$accountId]),
            'my_ideas' => $this->db->all('SELECT title, notes, budget_cents, currency, status, created_at FROM ideas WHERE owner_account_id = ?', [$accountId]),
            'price_watches' => $this->db->all('SELECT pw.mode, pw.target_cents, pw.drop_percent, pw.currency, pw.active, o.url FROM price_watches pw JOIN offers o ON o.id = pw.offer_id WHERE pw.account_id = ?', [$accountId]),
            'notifications' => $this->db->all('SELECT category, title, body, created_at, read_at FROM notifications WHERE account_id = ? ORDER BY id DESC LIMIT 500', [$accountId]),
        ];
    }

    /** O que impede excluir agora, com o caminho para resolver (PRD 20.3). @return list<string> */
    public function blockers(int $accountId): array
    {
        $out = [];
        foreach ($this->db->all("SELECT id, title FROM gift_pools WHERE coordinator_account_id = ? AND status IN ('open','committed','purchasing','purchased')", [$accountId]) as $p) {
            $out[] = 'Você organiza o presente coletivo "' . $p['title'] . '". Conclua ou cancele antes de excluir a conta.';
        }
        foreach ($this->db->all(
            "SELECT g.id, g.name FROM memberships m JOIN family_groups g ON g.id = m.group_id AND g.status = 'active'
              WHERE m.account_id = ? AND m.role = 'owner' AND m.status = 'approved'
                AND EXISTS (SELECT 1 FROM memberships o WHERE o.group_id = g.id AND o.account_id <> m.account_id AND o.status = 'approved')
                AND NOT EXISTS (SELECT 1 FROM memberships o WHERE o.group_id = g.id AND o.account_id <> m.account_id AND o.status = 'approved' AND o.role IN ('owner','admin'))",
            [$accountId],
        ) as $g) {
            $out[] = 'Você é a única pessoa que administra "' . $g['name'] . '". Passe a administração para alguém antes de sair.';
        }
        foreach ($this->db->all(
            "SELECT p.display_name FROM profile_managers pm JOIN profiles p ON p.id = pm.profile_id AND p.status = 'active'
              WHERE pm.account_id = ? AND NOT EXISTS (SELECT 1 FROM profile_managers o WHERE o.profile_id = pm.profile_id AND o.account_id <> pm.account_id)",
            [$accountId],
        ) as $p) {
            $out[] = 'Você é a única pessoa responsável pelo perfil de ' . $p['display_name'] . '. Convide outro responsável, transfira ou exclua o perfil.';
        }
        foreach ($this->db->all("SELECT name FROM exchanges WHERE organizer_account_id = ? AND status = 'inviting'", [$accountId]) as $x) {
            $out[] = 'Você organiza o amigo-secreto "' . $x['name'] . '". Cancele ou conclua antes de excluir a conta.';
        }
        return $out;
    }

    /** Exclui a conta aplicando as consequências do PRD 20.3. Idempotente (reaplicável após restauração). */
    public function delete(int $accountId, bool $force = false): void
    {
        if (!$force && ($b = $this->blockers($accountId)) !== []) {
            throw new HttpException(409, $b[0]);
        }
        $this->db->run('INSERT IGNORE INTO account_deletions (account_id) VALUES (?)', [$accountId]);
        $affected = [];
        $this->db->transaction(function (Database $db) use ($accountId, &$affected): void {
            $db->run("UPDATE accounts SET status = 'deleting' WHERE id = ?", [$accountId]);
            $personal = (int) $db->scalar("SELECT id FROM profiles WHERE kind = 'personal' AND account_id = ?", [$accountId]);

            // Destinatário: retira os desejos e encerra os compromissos; avisa os autores genericamente.
            if ($personal > 0) {
                foreach ($db->all(
                    "SELECT DISTINCT r.author_account_id AS a FROM reservations r JOIN wish_units u ON u.id = r.wish_unit_id JOIN wishes w ON w.id = u.wish_id
                      WHERE w.profile_id = ? AND r.status IN ('reserved','purchased') AND r.author_account_id IS NOT NULL",
                    [$personal],
                ) as $r) {
                    $affected[] = (int) $r['a'];
                }
                $db->run("UPDATE reservations r JOIN wish_units u ON u.id = r.wish_unit_id JOIN wishes w ON w.id = u.wish_id SET r.status = 'closed' WHERE w.profile_id = ? AND r.status IN ('reserved','purchased')", [$personal]);
                $db->run("UPDATE gift_pools SET status = 'closed_changed' WHERE recipient_profile_id = ? AND status IN ('open','committed','purchasing')", [$personal]);
                $db->run('DELETE s FROM wish_shares s JOIN wishes w ON w.id = s.wish_id WHERE w.profile_id = ?', [$personal]);
                $db->run("UPDATE wishes SET status = 'archived', archived_at = COALESCE(archived_at, UTC_TIMESTAMP(6)) WHERE profile_id = ? AND status IN ('draft','active')", [$personal]);
                // Cópias pessoais: some o conteúdo livre; quem já comprou mantém só o próprio registro mínimo.
                $db->run('UPDATE wishes SET description = NULL, source_url = NULL, variant_sku = NULL WHERE profile_id = ?', [$personal]);
                $db->run('DELETE FROM group_profiles WHERE profile_id = ?', [$personal]);
                $db->run('DELETE FROM profile_preferences WHERE profile_id = ?', [$personal]);
                $db->run('DELETE FROM profile_sizes WHERE profile_id = ?', [$personal]);
                $db->run('DELETE c FROM idea_collaborators c JOIN ideas i ON i.id = c.idea_id WHERE i.recipient_profile_id = ?', [$personal]);
                $db->run("UPDATE ideas SET status = 'archived' WHERE recipient_profile_id = ?", [$personal]);
                $db->run("UPDATE questions SET status = 'closed' WHERE profile_id = ? AND status = 'open'", [$personal]);
                $db->run("UPDATE profiles SET status = 'deleted', display_name = 'Pessoa removida', birth_day = NULL, birth_month = NULL WHERE id = ?", [$personal]);
            }

            // Autor: libera reservas simples não compradas; compras e entregas seguem bloqueando, sem vínculo.
            $db->run("UPDATE reservations SET status = 'released' WHERE author_account_id = ? AND status = 'reserved' AND gift_pool_id IS NULL", [$accountId]);
            $db->run('UPDATE reservations SET author_account_id = NULL WHERE author_account_id = ?', [$accountId]);
            $db->run('UPDATE reservation_batches SET author_account_id = NULL WHERE author_account_id = ?', [$accountId]);

            // Amigo-secreto: suspende o que depende da pessoa e avisa quem organiza; nada é redistribuído.
            foreach ($db->all(
                "SELECT DISTINCT x.id, x.organizer_account_id FROM exchanges x JOIN exchange_participants p ON p.exchange_id = x.id
                  WHERE p.profile_id = ? AND x.status IN ('inviting','drawn') AND x.organizer_account_id <> ?",
                [$personal, $accountId],
            ) as $x) {
                $this->notifications->notify((int) $x['organizer_account_id'], 'exchange', 'Um participante saiu do amigo-secreto', 'Revise os participantes. Se o sorteio já foi feito, será preciso sortear de novo.', '/amigo-secreto/' . (int) $x['id'], 'exchange-left:' . $x['id'] . ':' . $accountId, 'exchange', (int) $x['id']);
            }
            $db->run("UPDATE exchange_participants SET status = 'declined' WHERE profile_id = ?", [$personal]);

            // Coletivos em que participa: sai, preservando valores confirmados.
            $db->run("UPDATE pool_members SET status = 'withdrawn', refund_status = IF(confirmed_cents > 0 AND refund_status = 'none', 'pending', refund_status) WHERE account_id = ? AND status IN ('invited','joined')", [$accountId]);
            $db->run("UPDATE gift_pools p SET needs_resolution = 1 WHERE EXISTS (SELECT 1 FROM pool_members m WHERE m.pool_id = p.id AND m.account_id = ? AND m.refund_status = 'pending')", [$accountId]);

            // Grupos: sai; grupo sem mais ninguém é encerrado.
            $groups = array_map('intval', array_column($db->all("SELECT group_id FROM memberships WHERE account_id = ? AND status = 'approved'", [$accountId]), 'group_id'));
            $db->run("UPDATE memberships SET status = 'left' WHERE account_id = ? AND status IN ('approved','pending')", [$accountId]);
            foreach ($groups as $g) {
                if (!$db->scalar("SELECT 1 FROM memberships WHERE group_id = ? AND status = 'approved'", [$g])) {
                    $db->run("UPDATE family_groups SET status = 'closed' WHERE id = ?", [$g]);
                }
            }
            $db->run('DELETE FROM profile_managers WHERE account_id = ?', [$accountId]);

            // Dados privados da conta.
            $db->run('DELETE FROM idea_collaborators WHERE account_id = ?', [$accountId]);
            $db->run('DELETE il FROM idea_links il JOIN ideas i ON i.id = il.idea_id WHERE i.owner_account_id = ?', [$accountId]);
            $db->run('DELETE c FROM idea_collaborators c JOIN ideas i ON i.id = c.idea_id WHERE i.owner_account_id = ?', [$accountId]);
            $db->run("UPDATE ideas SET status = 'archived', notes = NULL WHERE owner_account_id = ?", [$accountId]);
            $db->run('DELETE FROM price_watches WHERE account_id = ?', [$accountId]);
            $db->run('DELETE FROM offer_searches WHERE account_id = ?', [$accountId]);
            $db->run('DELETE FROM push_subscriptions WHERE account_id = ?', [$accountId]);
            $db->run('DELETE FROM notification_prefs WHERE account_id = ?', [$accountId]);
            $db->run('DELETE FROM comm_settings WHERE account_id = ?', [$accountId]);
            $db->run('DELETE FROM reminder_settings WHERE account_id = ?', [$accountId]);
            $db->run('DELETE FROM notifications WHERE account_id = ?', [$accountId]);
            $db->run('DELETE FROM reminder_log WHERE account_id = ?', [$accountId]);
            $db->run('DELETE FROM idempotency_keys WHERE account_id = ?', [$accountId]);
            $db->run('DELETE FROM question_blocks WHERE author_account_id = ?', [$accountId]);
            $db->run('DELETE FROM auth_challenges WHERE account_id = ?', [$accountId]);
            $db->run("DELETE FROM email_messages WHERE account_id = ? AND status IN ('pending','failed')", [$accountId]);
            $db->run("UPDATE email_messages SET to_email = 'excluida@invalid.alista' WHERE account_id = ?", [$accountId]);
            $db->run('DELETE FROM sessions WHERE account_id = ?', [$accountId]);
            $db->run("UPDATE accounts SET status = 'deleted', email = CONCAT('excluida+', id, '@invalid.alista'), display_name = 'Conta excluída', email_verified_at = NULL WHERE id = ?", [$accountId]);
        });
        foreach (array_unique($affected) as $a) {
            if ($a !== $accountId) {
                $this->notifications->notify($a, 'reservation', 'Um presente que você escolheu saiu da lista', 'A pessoa não está mais em A Lista. Se você já comprou, o presente continua sendo seu.', '/vou-presentear', 'recipient-gone:' . $accountId . ':' . $a, null, null);
            }
        }
        $this->db->run('UPDATE account_deletions SET completed_at = UTC_TIMESTAMP(6) WHERE account_id = ?', [$accountId]);
        $this->audit->log(null, 'account.deleted', 'account', $accountId);
    }

    /** Reaplica as exclusões registradas (rodar antes de reabrir um ambiente restaurado). */
    public function reapplyDeletions(): int
    {
        $n = 0;
        foreach ($this->db->all('SELECT account_id FROM account_deletions') as $r) {
            if ($this->db->scalar('SELECT status FROM accounts WHERE id = ?', [(int) $r['account_id']]) !== 'deleted') {
                $this->delete((int) $r['account_id'], true);
                $n++;
            }
        }
        return $n;
    }
}

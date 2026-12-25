<?php
declare(strict_types=1);

namespace App\Services;

use App\Core\Database;
use App\Core\HttpException;
use App\Policies\WishPolicy;

/**
 * Unidades desejadas (PRD 8.1, 8.2, 8.4): quantidade, recebimento e arquivamento.
 * Ordem de bloqueio única em todo o sistema: wishes (FOR UPDATE) → wish_units → reservations.
 * A experiência do titular é idêntica com ou sem reservas: as respostas destes métodos
 * nunca dizem quantos compromissos foram afetados; avisos vão em particular aos autores.
 */
final class UnitService
{
    private const array BLOCKING = ['reserved', 'purchased', 'delivered'];

    public function __construct(private Database $db, private WishPolicy $policy, private NotificationService $notes, private int $maxQuantity = 99)
    {
    }

    /** Ajusta a quantidade pedida (inclui as já recebidas). */
    public function setQuantity(int $accountId, int $wishId, int $quantity): void
    {
        $this->assertManage($accountId, $wishId);
        if ($quantity < 1 || $quantity > $this->maxQuantity) {
            throw new HttpException(422, "Escolha de 1 a {$this->maxQuantity} unidades.");
        }
        $this->db->transaction(function (Database $db) use ($wishId, $quantity): void {
            $w = $this->lockWish($db, $wishId);
            $received = (int) $w['quantity_received'];
            if ($quantity < $received) {
                throw new HttpException(422, "Você já registrou $received recebida(s). A quantidade não pode ser menor.");
            }
            $units = $this->lockActiveUnits($db, $wishId);
            $targetActive = $quantity - $received;
            $diff = $targetActive - count($units);
            if ($diff > 0) {
                $seq = (int) $db->scalar('SELECT COALESCE(MAX(seq), 0) FROM wish_units WHERE wish_id = ?', [$wishId]);
                for ($i = 1; $i <= $diff; $i++) {
                    $db->run('INSERT INTO wish_units (wish_id, seq) VALUES (?, ?)', [$wishId, $seq + $i]);
                }
            } elseif ($diff < 0) {
                // Livres primeiro, depois compromissos não comprados; comprados por último (PRD 8.4).
                $order = ['free' => 0, 'reserved' => 1, 'delivered' => 2, 'purchased' => 3];
                usort($units, static fn ($a, $b) => [$order[$a['rstatus'] ?? 'free'], -$a['seq']] <=> [$order[$b['rstatus'] ?? 'free'], -$b['seq']]);
                foreach (array_slice($units, 0, -$diff) as $u) {
                    $this->closeUnit($db, $u, 'withdrawn', 'quantity');
                }
            }
            $db->run('UPDATE wishes SET quantity_requested = ? WHERE id = ?', [$quantity, $wishId]);
            if ($received > 0 && $targetActive === 0 && $w['status'] === 'active') {
                // Não falta mais nada: vai para Recebidos, em vez de ficar na lista da família sem unidade para dar.
                $db->run("UPDATE wishes SET status = 'received', received_at = UTC_TIMESTAMP(6) WHERE id = ?", [$wishId]);
            }
        });
    }

    /** "Recebi algumas unidades" (PRD 8.4): reduz o saldo; não prova quem deu. */
    public function receive(int $accountId, int $wishId, int $count): void
    {
        $this->assertManage($accountId, $wishId);
        if ($count < 1) {
            throw new HttpException(422, 'Informe quantas unidades você recebeu.');
        }
        $this->db->transaction(function (Database $db) use ($wishId, $count): void {
            $w = $this->lockWish($db, $wishId);
            if (!in_array($w['status'], ['active', 'received'], true)) {
                throw new HttpException(409, 'Esse desejo não está na lista.');
            }
            $units = $this->lockActiveUnits($db, $wishId);
            $count = min($count, count($units));
            if ($count === 0) {
                return;
            }
            $order = ['delivered' => 0, 'free' => 1, 'reserved' => 2, 'purchased' => 3];
            usort($units, static fn ($a, $b) => [$order[$a['rstatus'] ?? 'free'], $a['seq']] <=> [$order[$b['rstatus'] ?? 'free'], $b['seq']]);
            foreach (array_slice($units, 0, $count) as $u) {
                $this->closeUnit($db, $u, 'received', 'received');
            }
            $received = (int) $w['quantity_received'] + $count;
            $allDone = $received >= (int) $w['quantity_requested'];
            $db->run(
                'UPDATE wishes SET quantity_received = ?, status = ?, received_at = IF(?, UTC_TIMESTAMP(6), received_at) WHERE id = ?',
                [$received, $allDone ? 'received' : 'active', $allDone ? 1 : 0, $wishId],
            );
        });
    }

    /** Arquivar retira todas as unidades ativas e encerra os compromissos afetados. */
    public function archive(int $accountId, int $wishId): void
    {
        $this->assertManage($accountId, $wishId);
        $this->db->transaction(function (Database $db) use ($wishId): void {
            $w = $this->lockWish($db, $wishId);
            if ($w['status'] === 'archived') {
                return;
            }
            foreach ($this->lockActiveUnits($db, $wishId) as $u) {
                $this->closeUnit($db, $u, 'withdrawn', 'archived');
            }
            $db->run("UPDATE wishes SET status = 'archived', archived_at = UTC_TIMESTAMP(6) WHERE id = ?", [$wishId]);
            $db->run('DELETE FROM wish_shares WHERE wish_id = ?', [$wishId]);
        });
    }

    /** Aviso privado a quem mantém compromisso quando o conteúdo muda (PRD 8.4). */
    public function notifyContentChanged(Database $db, int $wishId, array $fields): void
    {
        if ($fields === []) {
            return;
        }
        foreach ($db->all(
            "SELECT DISTINCT r.id, r.author_account_id, r.gift_pool_id FROM reservations r JOIN wish_units u ON u.id = r.wish_unit_id
              WHERE u.wish_id = ? AND r.status IN ('reserved','purchased','delivered')",
            [$wishId],
        ) as $r) {
            $this->notifyAffected($db, $r, 'changed', $wishId);
        }
    }

    /* ------------------------------------------------------------ internos */

    public function lockWish(Database $db, int $wishId): array
    {
        $w = $db->one('SELECT id, profile_id, status, quantity_requested, quantity_received, title FROM wishes WHERE id = ? FOR UPDATE', [$wishId]);
        if ($w === null) {
            throw new HttpException(404, 'Desejo não encontrado.');
        }
        return $w;
    }

    /** @return list<array{id:int,seq:int,rid:?int,rstatus:?string,author:?int,pool:?int}> */
    public function lockActiveUnits(Database $db, int $wishId): array
    {
        $rows = $db->all(
            "SELECT u.id, u.seq, r.id AS rid, r.status AS rstatus, r.author_account_id AS author, r.gift_pool_id AS pool
               FROM wish_units u
               LEFT JOIN reservations r ON r.active_unit_id = u.id
              WHERE u.wish_id = ? AND u.status = 'active'
              ORDER BY u.seq
              FOR UPDATE",
            [$wishId],
        );
        return array_map(static fn ($r) => [
            'id' => (int) $r['id'], 'seq' => (int) $r['seq'], 'rid' => $r['rid'] !== null ? (int) $r['rid'] : null,
            'rstatus' => $r['rstatus'], 'author' => $r['author'] !== null ? (int) $r['author'] : null, 'pool' => $r['pool'] !== null ? (int) $r['pool'] : null,
        ], $rows);
    }

    private function closeUnit(Database $db, array $u, string $unitStatus, string $reason): void
    {
        $db->run('UPDATE wish_units SET status = ?, status_changed_at = UTC_TIMESTAMP(6) WHERE id = ?', [$unitStatus, $u['id']]);
        if ($u['rid'] !== null) {
            $db->run("UPDATE reservations SET status = 'closed', status_changed_at = UTC_TIMESTAMP(6) WHERE id = ?", [$u['rid']]);
            $this->notifyAffected($db, ['id' => $u['rid'], 'author_account_id' => $u['author'], 'gift_pool_id' => $u['pool']], $reason, null);
            if ($u['pool'] !== null) {
                CollectiveService::closeByWishChange($db, $u['pool']);
            }
        }
    }

    /** Avisos genéricos: nunca dizem quem deu nem revelam ao titular (PRD 8.4, 15). */
    private function notifyAffected(Database $db, array $r, string $reason, ?int $wishId): void
    {
        [$title, $body] = match ($reason) {
            'changed' => ['Um presente que você escolheu foi alterado', 'Confira os detalhes atualizados antes de comprar.'],
            'quantity' => ['Uma escolha sua foi encerrada', 'A quantidade pedida mudou e uma unidade que você tinha escolhido saiu da lista.'],
            'received' => ['Houve registro de recebimento', 'Um presente que você escolheu teve unidades registradas como recebidas.'],
            'archived' => ['Um presente que você escolheu saiu da lista', 'Se você já comprou, guarde a nota; nada foi cancelado na loja.'],
            default => ['Você tem uma atualização em A Lista', null],
        };
        if ($r['gift_pool_id'] !== null) {
            foreach ($db->all("SELECT account_id FROM pool_members WHERE pool_id = ? AND status IN ('coordinator','joined')", [(int) $r['gift_pool_id']]) as $m) {
                $this->notes->notify((int) $m['account_id'], 'collective', 'Um presente coletivo teve uma alteração', 'Abra o coletivo para ver o que mudou.', '/vou-presentear/coletivos/' . (int) $r['gift_pool_id'], 'pool:' . $r['gift_pool_id'] . ':' . $reason . ':' . date('YmdH'), 'gift_pool', (int) $r['gift_pool_id']);
            }
            return;
        }
        if ($r['author_account_id'] === null) {
            return;
        }
        $this->notes->notify((int) $r['author_account_id'], 'reservation', $title, $body, '/vou-presentear/' . (int) $r['id'], 'res:' . $r['id'] . ':' . $reason . ':' . date('YmdH'), 'reservation', (int) $r['id']);
    }

    private function assertManage(int $accountId, int $wishId): void
    {
        if (!$this->policy->canManageWish($accountId, $wishId)) {
            throw new HttpException(404, 'Desejo não encontrado.');
        }
    }
}

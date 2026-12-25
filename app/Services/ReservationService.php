<?php
declare(strict_types=1);

namespace App\Services;

use App\Core\Database;
use App\Core\HttpException;
use App\Policies\WishPolicy;

/**
 * Reservas individuais (PRD 8, 18.3).
 *
 * Ordem de bloqueio, igual em recebimento, redução, arquivamento, coletivo e revogação:
 *   wishes (FOR UPDATE) → wish_units (FOR UPDATE) → reservations.
 * O índice único em reservations.active_unit_id é a última barreira contra duas reservas da mesma unidade.
 * Mensagens de conflito são genéricas: nunca dizem quem reservou.
 */
final class ReservationService
{
    public const string CONFLICT = 'Alguém acabou de escolher esse presente. Veja se ainda há outras unidades ou outros desejos.';

    public function __construct(
        private Database $db,
        private WishPolicy $policy,
        private NotificationService $notifications,
    ) {
    }

    /**
     * Reserva $qty unidades livres. Idempotente pela chave do autor: repetir a mesma chave devolve o resultado já registrado.
     * @return array{batch:int, reservations:list<int>, replayed:bool}
     */
    public function reserve(int $accountId, int $wishId, int $qty, string $idemKey): array
    {
        // Autorreserva é rejeitada antes de consultar disponibilidade (PRD 3.2).
        if ($this->policy->isRecipient($accountId, $wishId)) {
            throw new HttpException(403, 'Esse desejo é da sua própria lista.');
        }
        $keyHash = hash('sha256', $idemKey);
        if (($done = $this->replay($accountId, $keyHash)) !== null) {
            return $done;
        }
        if (!$this->policy->canReserve($accountId, $wishId)) {
            throw new HttpException(404, 'Desejo não encontrado.');
        }
        if ($qty < 1 || $qty > 99) {
            throw new HttpException(422, 'Escolha de 1 a 99 unidades.');
        }

        try {
            return $this->db->transaction(function (Database $db) use ($accountId, $wishId, $qty, $keyHash): array {
                $wish = $db->one(
                    "SELECT w.id, w.title, w.variant_model, w.variant_color, w.variant_size, w.variant_sku, w.status, p.display_name
                       FROM wishes w JOIN profiles p ON p.id = w.profile_id WHERE w.id = ? FOR UPDATE",
                    [$wishId],
                );
                // Revalida dentro da transação: arquivamento ou revogação podem ter vencido a corrida.
                if ($wish === null || $wish['status'] !== 'active' || !$this->policy->canReserve($accountId, $wishId)) {
                    throw new HttpException(409, self::CONFLICT);
                }
                $units = $db->all(
                    "SELECT u.id FROM wish_units u
                      WHERE u.wish_id = ? AND u.status = 'active'
                        AND NOT EXISTS (SELECT 1 FROM reservations r WHERE r.active_unit_id = u.id)
                      ORDER BY u.seq LIMIT " . $qty . ' FOR UPDATE',
                    [$wishId],
                );
                if (count($units) < $qty) {
                    throw new HttpException(409, $units === [] ? self::CONFLICT : 'Só ' . (count($units) === 1 ? 'resta 1 unidade' : 'restam ' . count($units) . ' unidades') . ' agora. Ajuste a quantidade.');
                }
                $batch = $db->insert(
                    'INSERT INTO reservation_batches (wish_id, author_account_id, idempotency_key) VALUES (?, ?, ?)',
                    [$wishId, $accountId, $keyHash],
                );
                $variant = implode(' · ', array_filter([$wish['variant_model'], $wish['variant_color'], $wish['variant_size'], $wish['variant_sku']]));
                $ids = [];
                foreach ($units as $u) {
                    $rid = $db->insert(
                        "INSERT INTO reservations (wish_unit_id, batch_id, author_account_id, status) VALUES (?, ?, ?, 'reserved')",
                        [(int) $u['id'], $batch, $accountId],
                    );
                    $db->run(
                        'INSERT INTO reservation_snapshots (reservation_id, title, variant, recipient_name) VALUES (?, ?, ?, ?)',
                        [$rid, mb_substr((string) $wish['title'], 0, 120), $variant !== '' ? mb_substr($variant, 0, 400) : null, mb_substr((string) $wish['display_name'], 0, 80)],
                    );
                    $ids[] = $rid;
                }
                return ['batch' => $batch, 'reservations' => $ids, 'replayed' => false];
            });
        } catch (\PDOException $e) {
            if (($e->errorInfo[1] ?? 0) !== 1062) {
                throw $e;
            }
            // Mesma chave enviada em paralelo: devolve o que a outra requisição registrou.
            if (($done = $this->replay($accountId, $keyHash)) !== null) {
                return $done;
            }
            // Índice único da unidade: outra pessoa venceu a corrida.
            throw new HttpException(409, self::CONFLICT);
        }
    }

    /** @return array{batch:int, reservations:list<int>, replayed:bool}|null */
    private function replay(int $accountId, string $keyHash): ?array
    {
        $batch = $this->db->scalar('SELECT id FROM reservation_batches WHERE author_account_id = ? AND idempotency_key = ?', [$accountId, $keyHash]);
        if ($batch === null) {
            return null;
        }
        $ids = array_map('intval', array_column($this->db->all('SELECT id FROM reservations WHERE batch_id = ? ORDER BY id', [(int) $batch]), 'id'));
        return ['batch' => (int) $batch, 'reservations' => $ids, 'replayed' => true];
    }

    /**
     * Compra e entrega são autodeclaradas e privadas do autor (PRD 8.2). Liberar depois de comprar exige confirmação.
     * O autor mantém o controle mesmo depois de perder acesso ao grupo (PRD 8.5).
     * @param 'purchased'|'delivered'|'released' $to
     */
    public function transition(int $accountId, int $reservationId, string $to, bool $confirmedPurchased = false): array
    {
        $wishId = $this->db->scalar(
            'SELECT u.wish_id FROM reservations r JOIN wish_units u ON u.id = r.wish_unit_id WHERE r.id = ? AND r.author_account_id = ?',
            [$reservationId, $accountId],
        );
        if ($wishId === null) {
            throw new HttpException(404, 'Reserva não encontrada.');
        }
        return $this->db->transaction(function (Database $db) use ($accountId, $reservationId, $to, $confirmedPurchased, $wishId): array {
            $db->one('SELECT id FROM wishes WHERE id = ? FOR UPDATE', [(int) $wishId]);
            $r = $db->one('SELECT r.id, r.status, r.wish_unit_id FROM reservations r WHERE r.id = ? AND r.author_account_id = ? FOR UPDATE', [$reservationId, $accountId]);
            if ($r === null || !in_array($r['status'], ['reserved', 'purchased', 'delivered'], true)) {
                throw new HttpException(409, 'Essa reserva não está mais ativa.');
            }
            if ($r['status'] === $to) {
                return ['status' => $to, 'wish_id' => (int) $wishId];
            }
            $allowed = match ($to) {
                'purchased' => in_array($r['status'], ['reserved', 'delivered'], true),
                'delivered' => in_array($r['status'], ['reserved', 'purchased'], true),
                'reserved' => in_array($r['status'], ['purchased', 'delivered'], true),
                'released' => true,
                default => false,
            };
            if (!$allowed) {
                throw new HttpException(422, 'Essa mudança não é possível.');
            }
            if ($to === 'released' && $r['status'] !== 'reserved' && !$confirmedPurchased) {
                throw new HttpException(422, 'Confirme que quer liberar um presente que você já marcou como comprado.');
            }
            $db->run('UPDATE reservations SET status = ?, status_changed_at = UTC_TIMESTAMP(6) WHERE id = ?', [$to, $reservationId]);
            return ['status' => $to, 'wish_id' => (int) $wishId];
        });
    }

    /**
     * Várias unidades iguais de uma vez: muda até $count compromissos do mesmo desejo, na mesma situação e data
     * do indicado (que vai primeiro). As telas mostram essas unidades como um presente só.
     * @return array{status:string, wish_id:int, count:int}
     */
    public function transitionGroup(int $accountId, int $reservationId, string $to, int $count, bool $confirmedPurchased = false): array
    {
        $ids = $count > 1 ? $this->sameGroup($accountId, $reservationId, $count) : [$reservationId];
        $r = ['status' => $to, 'wish_id' => 0];
        $n = 0;
        foreach ($ids ?: [$reservationId] as $id) {
            $r = $this->transition($accountId, $id, $to, $confirmedPurchased);
            $n++;
        }
        return $r + ['count' => $n];
    }

    /** @return list<int> */
    public function sameGroup(int $accountId, int $reservationId, int $limit): array
    {
        return array_map('intval', array_column($this->db->all(
            "SELECT r.id FROM reservations r JOIN wish_units u ON u.id = r.wish_unit_id
               JOIN reservations r0 ON r0.id = ? AND r0.author_account_id = r.author_account_id
               JOIN wish_units u0 ON u0.id = r0.wish_unit_id AND u0.wish_id = u.wish_id
               LEFT JOIN reservation_snapshots s ON s.reservation_id = r.id
               LEFT JOIN reservation_snapshots s0 ON s0.reservation_id = r0.id
              WHERE r.author_account_id = ? AND r.gift_pool_id IS NULL AND r.status = r0.status AND r.occasion_id <=> r0.occasion_id
                AND s.title <=> s0.title AND s.variant <=> s0.variant
                AND r.status IN ('reserved','purchased','delivered')
              ORDER BY r.id = r0.id DESC, r.id LIMIT " . max(1, min(99, $limit)),
            [$reservationId, $accountId],
        ), 'id'));
    }

    /** Junta unidades iguais (mesmo desejo, situação e data) para a tela. @param list<array> $rows @return list<array> com `units` */
    public static function grouped(array $rows): array
    {
        $out = [];
        foreach ($rows as $r) {
            $k = ($r['wish_id'] ?? 0) . '|' . $r['status'] . '|' . ($r['occasion_id'] ?? '') . '|' . ($r['variant'] ?? '') . '|' . ($r['title'] ?? '');
            $out[$k] ??= $r + ['units' => 0];
            $out[$k]['units']++;
        }
        return array_values($out);
    }

    /**
     * Compromissos do autor (área "Vou presentear"). Quem perdeu acesso vê só o registro mínimo (snapshot).
     * @return list<array<string,mixed>>
     */
    public function mine(int $accountId, bool $finished = false): array
    {
        $statuses = $finished ? "('delivered')" : "('reserved','purchased')";
        $rows = $this->db->all(
            "SELECT r.id, r.status, r.created_at, r.status_changed_at, r.gift_pool_id, r.occasion_id, u.wish_id, w.profile_id, w.status AS wish_status,
                    s.title, s.variant, s.recipient_name, w.main_media_id, w.category
               FROM reservations r
               JOIN wish_units u ON u.id = r.wish_unit_id
               JOIN wishes w ON w.id = u.wish_id
               JOIN reservation_snapshots s ON s.reservation_id = r.id
              WHERE r.author_account_id = ? AND r.gift_pool_id IS NULL AND r.status IN $statuses
              ORDER BY s.recipient_name, r.created_at, r.id",
            [$accountId],
        );
        $access = [];
        foreach ($rows as &$row) {
            $wid = (int) $row['wish_id'];
            $access[$wid] ??= $this->policy->canViewAsGiver($accountId, $wid);
            $row['has_access'] = $access[$wid];
            if (!$row['has_access']) {
                $row['main_media_id'] = null; // sem acesso: não consulta novas versões nem imagens (PRD 8.5)
            }
        }
        return $rows;
    }

    /**
     * Lembretes privados aos 7 e 14 dias de reserva sem compra (PRD 8.5). Não expira nada.
     * Deduplicado por reserva e marco; seguro para rodar várias vezes.
     */
    public function sendReminders(): int
    {
        $sent = 0;
        foreach ([7, 14] as $days) {
            $rows = $this->db->all(
                "SELECT r.id, r.author_account_id, s.title, s.recipient_name, u.wish_id
                   FROM reservations r JOIN wish_units u ON u.id = r.wish_unit_id JOIN reservation_snapshots s ON s.reservation_id = r.id
                  WHERE r.status = 'reserved' AND r.gift_pool_id IS NULL AND r.author_account_id IS NOT NULL
                    AND r.created_at <= UTC_TIMESTAMP(6) - INTERVAL $days DAY
                    AND r.created_at > UTC_TIMESTAMP(6) - INTERVAL " . ($days + 7) . ' DAY',
            );
            foreach ($rows as $r) {
                $id = $this->notifications->notify(
                    (int) $r['author_account_id'], 'reservation',
                    'Lembrete do presente que você escolheu',
                    'Você reservou "' . $r['title'] . '" para ' . $r['recipient_name'] . ' há mais de ' . ($days === 7 ? 'uma semana' : 'duas semanas') . '. Já comprou? Marque lá. Se mudou de ideia, desista para outra pessoa poder escolher.',
                    '/vou-presentear/reservas/' . $r['id'], 'reservation-reminder-' . $days . '-' . $r['id'], 'reservation', (int) $r['id'],
                );
                $sent += $id !== null ? 1 : 0;
            }
        }
        return $sent;
    }
}

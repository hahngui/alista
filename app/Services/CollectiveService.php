<?php
declare(strict_types=1);

namespace App\Services;

use App\Core\Database;
use App\Core\HttpException;
use App\Policies\ProfilePolicy;
use App\Policies\WishPolicy;

/**
 * Presentes coletivos (PRD 11, 11.1).
 * - O destinatário é excluído de tudo: nenhuma consulta daqui devolve dados para a conta dele.
 * - Coletivo ligado a desejo ocupa unidades com reservas sem autor (author_account_id NULL, gift_pool_id preenchido),
 *   na mesma ordem de bloqueio das reservas individuais: wishes → wish_units → reservations.
 * - Dinheiro é registro manual: só o coordenador confirma recebimento; nada é devolvido automaticamente.
 */
final class CollectiveService
{
    public const array STATUS_LABEL = [
        'open' => 'Aberto', 'committed' => 'Meta alcançada', 'purchasing' => 'Em compra', 'purchased' => 'Comprado',
        'delivered' => 'Entregue', 'cancelled' => 'Cancelado', 'closed_changed' => 'Encerrado por mudança no desejo',
    ];
    /** Histórico em português (a tabela guarda a chave). */
    public const array EVENT_LABEL = [
        'created' => 'criou o coletivo, com meta de', 'invited' => 'convidou', 'joined' => 'entrou com', 'pledge_changed' => 'mudou a contribuição para',
        'withdrawn' => 'saiu; tinha combinado', 'confirmed' => 'registrou recebimento de', 'unconfirmed' => 'desfez um registro de recebimento',
        'disputed' => 'avisou que o valor recebido está errado', 'refund_refunded' => 'registrou uma devolução', 'refund_agreed' => 'registrou um acordo',
        'goal_changed' => 'mudou a meta para', 'details_changed' => 'mudou os detalhes', 'cancelled' => 'cancelou o coletivo',
        'status_open' => 'voltou para "ainda juntando"', 'status_committed' => 'marcou a meta como alcançada', 'status_purchasing' => 'começou a compra',
        'status_purchased' => 'marcou como comprado', 'status_delivered' => 'marcou como entregue',
    ];
    /** Maior valor aceito: R$ 10 milhões (cabe com folga nas colunas INT). */
    private const int MAX_CENTS = 1_000_000_000;
    private const array ACTIVE = ['open', 'committed', 'purchasing', 'purchased'];

    public function __construct(
        private Database $db,
        private ProfilePolicy $profiles,
        private WishPolicy $wishes,
        private NotificationService $notifications,
    ) {
    }

    /**
     * @param array{title?:string,description?:string,goal?:string,deadline?:string,mode?:string,share?:string,instructions?:string,open_join?:mixed,units?:mixed} $in
     * @return array{ok:bool, id?:int, errors?:array<string,string>}
     */
    public function create(int $accountId, int $recipientProfileId, ?int $wishId, array $in): array
    {
        $this->assertCanGift($accountId, $recipientProfileId);
        $errors = [];
        $title = mb_substr(WishInput::text($in['title'] ?? ''), 0, 160);
        $goal = self::cents($in['goal'] ?? null);
        $mode = ($in['mode'] ?? 'free') === 'shares' ? 'shares' : 'free';
        $share = $mode === 'shares' ? self::cents($in['share'] ?? null) : null;
        $deadline = self::date($in['deadline'] ?? null);
        $units = max(0, (int) ($in['units'] ?? ($wishId ? 1 : 0)));
        if ($title === '' && $wishId === null) {
            $errors['title'] = 'Descreva o presente coletivo.';
        }
        if ($goal === null || $goal < 100) {
            $errors['goal'] = 'Informe a meta em reais, como R$ 300,00.';
        }
        if ($mode === 'shares' && ($share === null || $share < 100)) {
            $errors['share'] = 'Informe o valor de cada cota.';
        }
        if (($in['deadline'] ?? '') !== '' && $deadline === null) {
            $errors['deadline'] = 'Use uma data como 20/12/2026.';
        }
        if ($deadline !== null && $deadline < OccasionService::localToday('America/Sao_Paulo')->format('Y-m-d')) {
            $errors['deadline'] = 'Essa data já passou.';
        }
        if ($share !== null && $goal !== null && $share > $goal) {
            $errors['share'] = 'A cota precisa ser menor que a meta.';
        }
        if ($wishId !== null && ($units < 1 || $units > 99)) {
            $errors['units'] = 'Escolha quantas unidades o coletivo vai dar.';
        }
        if ($errors) {
            return ['ok' => false, 'errors' => $errors];
        }

        try {
            $id = $this->db->transaction(function (Database $db) use ($accountId, $recipientProfileId, $wishId, $in, $title, $goal, $mode, $share, $deadline, $units): int {
                $wishTitle = null;
                $free = [];
                if ($wishId !== null) {
                    $w = $db->one("SELECT id, profile_id, status, title FROM wishes WHERE id = ? FOR UPDATE", [$wishId]);
                    if ($w === null || (int) $w['profile_id'] !== $recipientProfileId || $w['status'] !== 'active' || !$this->wishes->canReserve($accountId, $wishId)) {
                        throw new HttpException(409, ReservationService::CONFLICT);
                    }
                    $wishTitle = (string) $w['title'];
                    $free = $db->all(
                        "SELECT u.id FROM wish_units u WHERE u.wish_id = ? AND u.status = 'active'
                            AND NOT EXISTS (SELECT 1 FROM reservations r WHERE r.active_unit_id = u.id)
                          ORDER BY u.seq LIMIT " . $units . ' FOR UPDATE',
                        [$wishId],
                    );
                    if (count($free) < $units) {
                        throw new HttpException(409, ReservationService::CONFLICT);
                    }
                }
                $poolId = $db->insert(
                    'INSERT INTO gift_pools (recipient_profile_id, wish_id, units, title, description, goal_cents, deadline, mode, share_cents, instructions, open_join, coordinator_account_id)
                     VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)',
                    [$recipientProfileId, $wishId, $wishId ? $units : 0, $title !== '' ? $title : mb_substr((string) $wishTitle, 0, 160),
                        mb_substr(WishInput::multiline($in['description'] ?? ''), 0, 1500) ?: null, $goal, $deadline, $mode, $share,
                        mb_substr(WishInput::multiline($in['instructions'] ?? ''), 0, 1000) ?: null, !empty($in['open_join']) ? 1 : 0, $accountId],
                );
                $name = (string) $db->scalar('SELECT display_name FROM profiles WHERE id = ?', [$recipientProfileId]);
                foreach ($free as $u) {
                    $rid = $db->insert("INSERT INTO reservations (wish_unit_id, author_account_id, gift_pool_id, status) VALUES (?, NULL, ?, 'reserved')", [(int) $u['id'], $poolId]);
                    $db->run('INSERT INTO reservation_snapshots (reservation_id, title, recipient_name) VALUES (?, ?, ?)', [$rid, mb_substr((string) $wishTitle, 0, 120), mb_substr($name, 0, 80)]);
                }
                $db->run("INSERT INTO pool_members (pool_id, account_id, status) VALUES (?, ?, 'coordinator')", [$poolId, $accountId]);
                $this->event($db, $poolId, null, $accountId, 'created', $goal);
                return $poolId;
            });
        } catch (\PDOException $e) {
            if (($e->errorInfo[1] ?? 0) === 1062) {
                throw new HttpException(409, ReservationService::CONFLICT); // corrida com reserva individual (CA-38)
            }
            throw $e;
        }
        return ['ok' => true, 'id' => $id];
    }

    /**
     * Visão do coletivo conforme o papel. Destinatário e quem não pode presentear recebem 404.
     * @return array{pool:array, role:string, me:?array, members:list<array>, totals:array}
     */
    public function view(int $accountId, int $poolId): array
    {
        $pool = $this->pool($poolId);
        $me = $this->db->one('SELECT * FROM pool_members WHERE pool_id = ? AND account_id = ?', [$poolId, $accountId]);
        $isRecipient = $this->profiles->isOwnPersonal($accountId, (int) $pool['recipient_profile_id']);
        if ($isRecipient || ($me === null && !$this->profiles->canViewAsGiver($accountId, (int) $pool['recipient_profile_id']))) {
            throw new HttpException(404, 'Coletivo não encontrado.');
        }
        $role = match (true) {
            (int) $pool['coordinator_account_id'] === $accountId => 'coordinator',
            $me !== null && in_array($me['status'], ['joined', 'withdrawn'], true) => 'member',
            $me !== null && $me['status'] === 'invited' => 'invited',
            default => 'viewer',
        };
        if ($role === 'viewer' && !$pool['open_join']) {
            throw new HttpException(404, 'Coletivo não encontrado.');
        }
        $totals = $this->totals($poolId);
        $members = $role === 'coordinator'
            ? $this->db->all(
                "SELECT m.*, a.display_name FROM pool_members m JOIN accounts a ON a.id = m.account_id
                  WHERE m.pool_id = ? ORDER BY m.status = 'coordinator' DESC, a.display_name", [$poolId])
            : [];
        $pool['coordinator_name'] = (string) $this->db->scalar('SELECT display_name FROM accounts WHERE id = ?', [(int) $pool['coordinator_account_id']]);
        $pool['recipient_name'] = (string) $this->db->scalar('SELECT display_name FROM profiles WHERE id = ?', [(int) $pool['recipient_profile_id']]);
        if (!in_array($role, ['coordinator', 'member'], true)) {
            $pool['instructions'] = null; // instruções de pagamento só para quem participa
        }
        return ['pool' => $pool, 'role' => $role, 'me' => $me, 'members' => $members, 'totals' => $totals];
    }

    /** @return array{pledged:int, confirmed:int, participants:int, remaining:int} */
    public function totals(int $poolId): array
    {
        $r = $this->db->one(
            "SELECT COALESCE(SUM(pledged_cents),0) AS pledged, COALESCE(SUM(confirmed_cents),0) AS confirmed,
                    SUM(status IN ('coordinator','joined') AND (pledged_cents > 0 OR status = 'joined')) AS participants
               FROM pool_members WHERE pool_id = ? AND status IN ('coordinator','joined')",
            [$poolId],
        );
        $goal = (int) $this->db->scalar('SELECT goal_cents FROM gift_pools WHERE id = ?', [$poolId]);
        return ['pledged' => (int) $r['pledged'], 'confirmed' => (int) $r['confirmed'], 'participants' => (int) $r['participants'], 'remaining' => max(0, $goal - (int) $r['pledged'])];
    }

    /** Contas que podem ser convidadas: familiares que podem presentear o destinatário, nunca ele próprio. @return list<array{id:int,display_name:string}> */
    public function eligible(int $coordinatorId, int $poolId): array
    {
        $pool = $this->coordinated($coordinatorId, $poolId);
        $rows = $this->db->all(
            "SELECT DISTINCT a.id, a.display_name FROM accounts a
               JOIN memberships m ON m.account_id = a.id AND m.status = 'approved'
               JOIN family_groups g ON g.id = m.group_id AND g.status = 'active'
               JOIN group_profiles gp ON gp.group_id = g.id AND gp.profile_id = :p
              WHERE NOT EXISTS (SELECT 1 FROM profiles pp WHERE pp.id = :p2 AND pp.kind = 'personal' AND pp.account_id = a.id)
                AND NOT EXISTS (SELECT 1 FROM pool_members pm WHERE pm.pool_id = :pool AND pm.account_id = a.id AND pm.status <> 'declined')
              ORDER BY a.display_name",
            ['p' => (int) $pool['recipient_profile_id'], 'p2' => (int) $pool['recipient_profile_id'], 'pool' => $poolId],
        );
        return array_map(static fn ($r) => ['id' => (int) $r['id'], 'display_name' => (string) $r['display_name']], $rows);
    }

    /** @param list<int> $accountIds */
    public function invite(int $coordinatorId, int $poolId, array $accountIds): int
    {
        $pool = $this->coordinated($coordinatorId, $poolId);
        $this->assertActive($pool);
        if ($accountIds === []) {
            throw new HttpException(422, 'Marque quem você quer convidar.');
        }
        $allowed = array_column($this->eligible($coordinatorId, $poolId), 'id');
        $n = 0;
        foreach (array_unique(array_map('intval', $accountIds)) as $acc) {
            if (!in_array($acc, $allowed, true)) {
                continue;
            }
            $this->db->run("INSERT INTO pool_members (pool_id, account_id, status) VALUES (?, ?, 'invited') ON DUPLICATE KEY UPDATE status = 'invited'", [$poolId, $acc]);
            $this->event($this->db, $poolId, null, $coordinatorId, 'invited', null, (string) $acc);
            $times = (int) $this->db->scalar("SELECT COUNT(*) FROM pool_events WHERE pool_id = ? AND kind = 'invited' AND note = ?", [$poolId, (string) $acc]);
            // Aviso sem nome do destinatário no título (pode aparecer em prévia de notificação).
            $this->notifications->notify($acc, 'collective', 'Convite para um presente coletivo', 'Abra para ver os detalhes e decidir se quer participar.', '/vou-presentear/coletivos/' . $poolId, 'pool-invite:' . $poolId . ($times > 1 ? ':' . $times : ''), 'gift_pool', $poolId);
            $n++;
        }
        return $n;
    }

    /** Entrar ou ajustar a contribuição. Não ultrapassa o que falta sem o coordenador mudar a meta. */
    public function pledge(int $accountId, int $poolId, ?int $cents, ?int $shares): void
    {
        $this->db->transaction(function (Database $db) use ($accountId, $poolId, $cents, $shares): void {
            $pool = $db->one('SELECT * FROM gift_pools WHERE id = ? FOR UPDATE', [$poolId]) ?? throw new HttpException(404, 'Coletivo não encontrado.');
            $this->assertActive($pool);
            if ($this->profiles->isOwnPersonal($accountId, (int) $pool['recipient_profile_id'])) {
                throw new HttpException(404, 'Coletivo não encontrado.');
            }
            $me = $db->one('SELECT * FROM pool_members WHERE pool_id = ? AND account_id = ? FOR UPDATE', [$poolId, $accountId]);
            $canJoin = $me !== null && in_array($me['status'], ['coordinator', 'invited', 'joined', 'withdrawn'], true)
                || (($me === null || $me['status'] === 'declined') && $pool['open_join'] && $this->profiles->canViewAsGiver($accountId, (int) $pool['recipient_profile_id']));
            if (!$canJoin) {
                throw new HttpException(404, 'Coletivo não encontrado.');
            }
            if ($pool['mode'] === 'shares') {
                $shares = max(0, (int) $shares);
                $cents = $shares * (int) $pool['share_cents'];
            } else {
                $shares = 0;
                $cents = max(0, (int) $cents);
            }
            if ($cents <= 0 && ($me === null || $me['status'] !== 'coordinator')) {
                throw new HttpException(422, 'Informe quanto você quer colocar.');
            }
            $others = (int) $db->scalar("SELECT COALESCE(SUM(pledged_cents),0) FROM pool_members WHERE pool_id = ? AND account_id <> ? AND status IN ('coordinator','joined')", [$poolId, $accountId]);
            if ($others + $cents > (int) $pool['goal_cents']) {
                throw new HttpException(422, 'Esse valor passa da meta. Falta ' . \ALista\UI::money(max(0, (int) $pool['goal_cents'] - $others) / 100) . '. Fale com quem organiza se a meta precisar mudar.');
            }
            $status = $me !== null && $me['status'] === 'coordinator' ? 'coordinator' : 'joined';
            if ($me === null) {
                $db->run('INSERT INTO pool_members (pool_id, account_id, status, pledged_cents, shares) VALUES (?, ?, ?, ?, ?)', [$poolId, $accountId, $status, $cents, $shares]);
                $memberId = (int) $db->pdo()->lastInsertId();
            } else {
                // Quem volta depois de sair retoma o que já tinha pago: a devolução pendente deixa de existir.
                $db->run("UPDATE pool_members SET status = ?, pledged_cents = ?, shares = ?, refund_status = IF(refund_status = 'pending', 'none', refund_status) WHERE id = ?", [$status, $cents, $shares, (int) $me['id']]);
                $memberId = (int) $me['id'];
                $this->syncPending($db, $poolId);
            }
            $this->event($db, $poolId, $memberId, $accountId, $me === null || $me['status'] === 'invited' ? 'joined' : 'pledge_changed', $cents);
            if ($others + $cents < (int) $pool['goal_cents'] && $pool['status'] === 'committed') {
                $db->run("UPDATE gift_pools SET status = 'open' WHERE id = ?", [$poolId]);
            }
            if ($others + $cents >= (int) $pool['goal_cents'] && $pool['status'] === 'open') {
                $db->run("UPDATE gift_pools SET status = 'committed' WHERE id = ?", [$poolId]);
                $this->notifications->notify((int) $pool['coordinator_account_id'], 'collective', 'A meta do coletivo foi alcançada', 'Confira as contribuições e organize a compra.', '/vou-presentear/coletivos/' . $poolId, 'pool-goal:' . $poolId, 'gift_pool', $poolId);
            }
        });
    }

    public function decline(int $accountId, int $poolId): void
    {
        $this->db->run("UPDATE pool_members SET status = 'declined' WHERE pool_id = ? AND account_id = ? AND status = 'invited'", [$poolId, $accountId]);
    }

    /** Desistir: se já houve valor confirmado, fica pendente de devolução ou acordo (PRD 11.1). */
    public function withdraw(int $accountId, int $poolId): void
    {
        $this->db->transaction(function (Database $db) use ($accountId, $poolId): void {
            $pool = $db->one('SELECT * FROM gift_pools WHERE id = ? FOR UPDATE', [$poolId]) ?? throw new HttpException(404, 'Coletivo não encontrado.');
            $me = $db->one("SELECT * FROM pool_members WHERE pool_id = ? AND account_id = ? AND status = 'joined' FOR UPDATE", [$poolId, $accountId]);
            if ($me === null) {
                throw new HttpException(404, 'Participação não encontrada.');
            }
            $pending = (int) $me['confirmed_cents'] > 0;
            $db->run("UPDATE pool_members SET status = 'withdrawn', pledged_cents = 0, shares = 0, refund_status = ? WHERE id = ?", [$pending ? 'pending' : 'none', (int) $me['id']]);
            if ($pending) {
                $db->run('UPDATE gift_pools SET needs_resolution = 1 WHERE id = ?', [$poolId]);
            }
            if ($pool['status'] === 'committed') {
                $db->run("UPDATE gift_pools SET status = 'open' WHERE id = ?", [$poolId]);
            }
            $this->event($db, $poolId, (int) $me['id'], $accountId, 'withdrawn', (int) $me['pledged_cents']);
            $this->notifications->notify((int) $pool['coordinator_account_id'], 'collective', 'Alguém saiu de um presente coletivo', $pending ? 'Há valor confirmado a resolver com essa pessoa.' : 'Confira se a meta ainda fecha.', '/vou-presentear/coletivos/' . $poolId, null, 'gift_pool', $poolId);
        });
    }

    /** Só o coordenador confirma recebimento; fica registrado e o participante pode contestar. */
    public function confirm(int $coordinatorId, int $poolId, int $memberId, int $cents): void
    {
        $this->coordinated($coordinatorId, $poolId);
        $m = $this->member($poolId, $memberId);
        if (!in_array($m['status'], ['coordinator', 'joined', 'withdrawn'], true)) {
            throw new HttpException(422, 'Essa pessoa ainda não participa do coletivo.');
        }
        if ($cents <= 0) {
            // Zero desfaz um registro feito por engano.
            $this->db->run('UPDATE pool_members SET confirmed_cents = 0, confirmed_at = NULL, disputed_at = NULL, dispute_note = NULL WHERE id = ?', [$memberId]);
            $this->event($this->db, $poolId, $memberId, $coordinatorId, 'unconfirmed', null);
            return;
        }
        $this->db->run('UPDATE pool_members SET confirmed_cents = ?, confirmed_at = UTC_TIMESTAMP(6), disputed_at = NULL, dispute_note = NULL WHERE id = ?', [max(0, $cents), $memberId]);
        $this->event($this->db, $poolId, $memberId, $coordinatorId, 'confirmed', max(0, $cents));
        if ((int) $m['account_id'] !== $coordinatorId) {
            $this->notifications->notify((int) $m['account_id'], 'collective', 'Sua contribuição foi confirmada', 'Se o valor não estiver certo, você pode contestar no coletivo.', '/vou-presentear/coletivos/' . $poolId, null, 'gift_pool', $poolId);
        }
    }

    public function dispute(int $accountId, int $poolId, string $note): void
    {
        $m = $this->db->one('SELECT * FROM pool_members WHERE pool_id = ? AND account_id = ?', [$poolId, $accountId]) ?? throw new HttpException(404, 'Participação não encontrada.');
        if ($m['confirmed_at'] === null) {
            throw new HttpException(422, 'Quem organiza ainda não registrou o seu pagamento.');
        }
        $note = mb_substr(WishInput::multiline($note), 0, 500);
        $this->db->run('UPDATE pool_members SET disputed_at = UTC_TIMESTAMP(6), dispute_note = ? WHERE id = ?', [$note ?: null, (int) $m['id']]);
        $this->event($this->db, $poolId, (int) $m['id'], $accountId, 'disputed', null, $note ?: null);
        $coord = (int) $this->db->scalar('SELECT coordinator_account_id FROM gift_pools WHERE id = ?', [$poolId]);
        $this->notifications->notify($coord, 'collective', 'Uma contribuição foi contestada', 'Abra o coletivo para conferir.', '/vou-presentear/coletivos/' . $poolId, null, 'gift_pool', $poolId);
    }

    /** @param 'refunded'|'agreed' $how */
    public function resolve(int $coordinatorId, int $poolId, int $memberId, string $how): void
    {
        $this->coordinated($coordinatorId, $poolId);
        $this->member($poolId, $memberId);
        $this->db->run("UPDATE pool_members SET refund_status = ? WHERE id = ? AND refund_status = 'pending'", [$how === 'refunded' ? 'refunded' : 'agreed', $memberId]);
        $this->event($this->db, $poolId, $memberId, $coordinatorId, 'refund_' . $how, null);
        $this->syncPending($this->db, $poolId);
    }

    private function syncPending(Database $db, int $poolId): void
    {
        $left = (int) $db->scalar("SELECT COUNT(*) FROM pool_members WHERE pool_id = ? AND refund_status = 'pending'", [$poolId]);
        $db->run('UPDATE gift_pools SET needs_resolution = ? WHERE id = ?', [$left > 0 ? 1 : 0, $poolId]);
    }

    /** Corrige prazo, detalhes e instruções (uma chave Pix errada não pode obrigar a criar outro coletivo). */
    public function changeDetails(int $coordinatorId, int $poolId, array $in): void
    {
        $pool = $this->coordinated($coordinatorId, $poolId);
        $this->assertActive($pool);
        $title = mb_substr(WishInput::text($in['title'] ?? ''), 0, 160);
        $deadline = self::date($in['deadline'] ?? null);
        if ($title === '') {
            throw new HttpException(422, 'O coletivo precisa de um nome.');
        }
        if (trim((string) ($in['deadline'] ?? '')) !== '' && $deadline === null) {
            throw new HttpException(422, 'Digite o prazo como 20/12/2026.');
        }
        // Prazo que já venceu pode ficar como está; um novo precisa ser de hoje em diante.
        if ($deadline !== null && $deadline !== $pool['deadline'] && $deadline < OccasionService::localToday('America/Sao_Paulo')->format('Y-m-d')) {
            throw new HttpException(422, 'Essa data já passou. Escolha outro prazo.');
        }
        $instructions = mb_substr(WishInput::multiline($in['instructions'] ?? ''), 0, 1000) ?: null;
        $this->db->run('UPDATE gift_pools SET title = ?, description = ?, deadline = ?, instructions = ? WHERE id = ?',
            [$title, mb_substr(WishInput::multiline($in['description'] ?? ''), 0, 1500) ?: null, $deadline, $instructions, $poolId]);
        $this->event($this->db, $poolId, null, $coordinatorId, 'details_changed', null);
        if ($instructions !== null && $instructions !== $pool['instructions']) {
            foreach ($this->participants($poolId, $coordinatorId) as $acc) {
                $this->notifications->notify($acc, 'collective', 'As instruções de um coletivo mudaram', 'Confira antes de pagar.', '/vou-presentear/coletivos/' . $poolId, null, 'gift_pool', $poolId);
            }
        }
    }

    public function changeGoal(int $coordinatorId, int $poolId, int $goalCents): void
    {
        $pool = $this->coordinated($coordinatorId, $poolId);
        $this->assertActive($pool);
        if ($goalCents < 100) {
            throw new HttpException(422, 'Informe a meta em reais.');
        }
        $this->db->transaction(function (Database $db) use ($poolId, $goalCents, $coordinatorId): void {
            $db->one('SELECT id FROM gift_pools WHERE id = ? FOR UPDATE', [$poolId]);
            $pledged = (int) $db->scalar("SELECT COALESCE(SUM(pledged_cents),0) FROM pool_members WHERE pool_id = ? AND status IN ('coordinator','joined')", [$poolId]);
            $db->run("UPDATE gift_pools SET goal_cents = ?, status = IF(status IN ('open','committed'), IF(? >= ?, 'committed', 'open'), status) WHERE id = ?", [$goalCents, $pledged, $goalCents, $poolId]);
            $this->event($db, $poolId, null, $coordinatorId, 'goal_changed', $goalCents);
        });
    }

    /** Avança a etapa da compra. Compra e entrega do coletivo também ficam nas reservas das unidades. */
    public function advance(int $coordinatorId, int $poolId, string $to): void
    {
        $pool = $this->coordinated($coordinatorId, $poolId);
        $order = ['open' => 0, 'committed' => 1, 'purchasing' => 2, 'purchased' => 3, 'delivered' => 4];
        if (!isset($order[$to], $order[$pool['status']])) {
            throw new HttpException(422, 'Essa mudança não é possível.');
        }
        if ($to === 'open' || $to === 'committed') {
            $to = $this->totals($poolId)['remaining'] > 0 ? 'open' : 'committed';
        }
        if ($to === $pool['status']) {
            return;
        }
        $forward = $order[$to] > $order[$pool['status']];
        $this->db->transaction(function (Database $db) use ($pool, $poolId, $to, $coordinatorId): void {
            if ($pool['wish_id'] !== null) {
                $db->one('SELECT id FROM wishes WHERE id = ? FOR UPDATE', [(int) $pool['wish_id']]);
            }
            $db->one('SELECT id FROM gift_pools WHERE id = ? FOR UPDATE', [$poolId]);
            $db->run('UPDATE gift_pools SET status = ? WHERE id = ?', [$to, $poolId]);
            $rstatus = match ($to) { 'purchased' => 'purchased', 'delivered' => 'delivered', default => 'reserved' };
            $db->run("UPDATE reservations SET status = ?, status_changed_at = UTC_TIMESTAMP(6) WHERE gift_pool_id = ? AND status IN ('reserved','purchased','delivered')", [$rstatus, $poolId]);
            $this->event($db, $poolId, null, $coordinatorId, 'status_' . $to, null);
        });
        foreach ($forward ? $this->participants($poolId, $coordinatorId) : [] as $acc) {
            $this->notifications->notify($acc, 'collective', 'O presente coletivo avançou', 'Situação: ' . mb_strtolower(self::STATUS_LABEL[$to]) . '.', '/vou-presentear/coletivos/' . $poolId, 'pool-status:' . $poolId . ':' . $to, 'gift_pool', $poolId);
        }
    }

    /** Cancelar libera as unidades; valores confirmados ficam pendentes até o coordenador registrar a solução. */
    public function cancel(int $coordinatorId, int $poolId): void
    {
        $pool = $this->coordinated($coordinatorId, $poolId);
        $this->assertActive($pool);
        $this->db->transaction(function (Database $db) use ($pool, $poolId, $coordinatorId): void {
            if ($pool['wish_id'] !== null) {
                $db->one('SELECT id FROM wishes WHERE id = ? FOR UPDATE', [(int) $pool['wish_id']]);
            }
            $db->one('SELECT id FROM gift_pools WHERE id = ? FOR UPDATE', [$poolId]);
            $db->run("UPDATE reservations SET status = 'released', status_changed_at = UTC_TIMESTAMP(6) WHERE gift_pool_id = ? AND status IN ('reserved','purchased','delivered')", [$poolId]);
            $db->run("UPDATE pool_members SET refund_status = 'pending' WHERE pool_id = ? AND confirmed_cents > 0 AND account_id <> ? AND refund_status = 'none'", [$poolId, $coordinatorId]);
            $pending = (int) $db->scalar("SELECT COUNT(*) FROM pool_members WHERE pool_id = ? AND refund_status = 'pending'", [$poolId]);
            $db->run("UPDATE gift_pools SET status = 'cancelled', needs_resolution = ? WHERE id = ?", [$pending > 0 ? 1 : 0, $poolId]);
            $this->event($db, $poolId, null, $coordinatorId, 'cancelled', null);
        });
        foreach ($this->participants($poolId, $coordinatorId) as $acc) {
            $this->notifications->notify($acc, 'collective', 'Um presente coletivo foi cancelado', 'Se você já contribuiu, combine a devolução com quem organizou. Nada é devolvido automaticamente.', '/vou-presentear/coletivos/' . $poolId, 'pool-cancel:' . $poolId, 'gift_pool', $poolId);
        }
    }

    /** Coletivos em que a conta coordena, participa ou foi convidada. @return list<array> */
    public function mine(int $accountId): array
    {
        return $this->db->all(
            "SELECT g.*, m.status AS my_status, m.pledged_cents AS my_pledged, m.refund_status AS my_refund, p.display_name AS recipient_name, a.display_name AS coordinator_name,
                    (SELECT COALESCE(SUM(pledged_cents),0) FROM pool_members x WHERE x.pool_id = g.id AND x.status IN ('coordinator','joined')) AS pledged_total,
                    (SELECT COUNT(*) FROM pool_members x WHERE x.pool_id = g.id AND x.status IN ('coordinator','joined')) AS participants
               FROM pool_members m JOIN gift_pools g ON g.id = m.pool_id JOIN profiles p ON p.id = g.recipient_profile_id
               JOIN accounts a ON a.id = g.coordinator_account_id
              WHERE m.account_id = ? AND m.status IN ('coordinator','invited','joined','withdrawn')
                AND NOT (p.kind = 'personal' AND p.account_id = m.account_id)
              ORDER BY g.status IN ('delivered','cancelled','closed_changed'), g.deadline IS NULL, g.deadline, g.id DESC",
            [$accountId],
        );
    }

    /** Coletivos abertos de um desejo que a conta pode ver (convidada, participante ou entrada aberta). @return list<array> */
    public function forWish(int $accountId, int $wishId): array
    {
        if ($this->wishes->isRecipient($accountId, $wishId)) {
            return [];
        }
        return $this->db->all(
            "SELECT g.id, g.title, g.status, g.open_join, m.status AS my_status FROM gift_pools g
               LEFT JOIN pool_members m ON m.pool_id = g.id AND m.account_id = ?
              WHERE g.wish_id = ? AND g.status IN ('open','committed','purchasing','purchased')
                AND (g.open_join = 1 OR m.status IN ('coordinator','invited','joined','withdrawn'))",
            [$accountId, $wishId],
        );
    }

    /** Chamado quando unidades de um coletivo são encerradas por mudança no desejo (PRD 11.1). */
    public static function closeByWishChange(Database $db, int $poolId): void
    {
        $active = (int) $db->scalar("SELECT COUNT(*) FROM reservations WHERE gift_pool_id = ? AND status IN ('reserved','purchased','delivered')", [$poolId]);
        if ($active > 0) {
            return;
        }
        $db->run("UPDATE pool_members SET refund_status = 'pending' WHERE pool_id = ? AND confirmed_cents > 0 AND status <> 'coordinator' AND refund_status = 'none'", [$poolId]);
        $db->run(
            "UPDATE gift_pools SET status = 'closed_changed',
                    needs_resolution = EXISTS (SELECT 1 FROM pool_members WHERE pool_id = ? AND refund_status = 'pending')
              WHERE id = ? AND status IN ('open','committed','purchasing','purchased')",
            [$poolId, $poolId],
        );
    }

    public function events(int $coordinatorId, int $poolId): array
    {
        $this->coordinated($coordinatorId, $poolId);
        return $this->db->all('SELECT e.*, a.display_name AS actor FROM pool_events e JOIN accounts a ON a.id = e.actor_id WHERE e.pool_id = ? ORDER BY e.id DESC LIMIT 50', [$poolId]);
    }

    /* ------------------------------------------------------------ internos */

    private function assertCanGift(int $accountId, int $profileId): void
    {
        if ($this->profiles->isOwnPersonal($accountId, $profileId) || !$this->profiles->canViewAsGiver($accountId, $profileId)) {
            throw new HttpException(404, 'Perfil não encontrado.');
        }
    }

    private function pool(int $poolId): array
    {
        return $this->db->one('SELECT * FROM gift_pools WHERE id = ?', [$poolId]) ?? throw new HttpException(404, 'Coletivo não encontrado.');
    }

    private function coordinated(int $accountId, int $poolId): array
    {
        $pool = $this->pool($poolId);
        if ((int) $pool['coordinator_account_id'] !== $accountId) {
            throw new HttpException(404, 'Coletivo não encontrado.');
        }
        return $pool;
    }

    private function member(int $poolId, int $memberId): array
    {
        return $this->db->one('SELECT * FROM pool_members WHERE id = ? AND pool_id = ?', [$memberId, $poolId]) ?? throw new HttpException(404, 'Participante não encontrado.');
    }

    private function assertActive(array $pool): void
    {
        if (!in_array($pool['status'], self::ACTIVE, true)) {
            throw new HttpException(409, 'Este coletivo já foi encerrado.');
        }
    }

    /** @return list<int> */
    private function participants(int $poolId, int $except): array
    {
        return array_map('intval', array_column($this->db->all("SELECT account_id FROM pool_members WHERE pool_id = ? AND status = 'joined' AND account_id <> ?", [$poolId, $except]), 'account_id'));
    }

    private function event(Database $db, int $poolId, ?int $memberId, int $actor, string $kind, ?int $amount, ?string $note = null): void
    {
        $db->run('INSERT INTO pool_events (pool_id, member_id, actor_id, kind, amount_cents, note) VALUES (?, ?, ?, ?, ?, ?)', [$poolId, $memberId, $actor, $kind, $amount, $note !== null ? mb_substr($note, 0, 500) : null]);
    }

    public static function cents(mixed $v): ?int
    {
        $v = trim((string) $v);
        if ($v === '') {
            return null;
        }
        $f = \ALista\Mask::moedaParaFloat($v);
        $c = $f === null ? null : (int) round($f * 100);
        return $c !== null && $c > self::MAX_CENTS ? null : $c;
    }

    public static function date(mixed $v): ?string
    {
        $v = trim((string) $v);
        if ($v === '') {
            return null;
        }
        if (preg_match('/^\d{4}-\d{2}-\d{2}$/', $v)) {
            return checkdate((int) substr($v, 5, 2), (int) substr($v, 8, 2), (int) substr($v, 0, 4)) ? $v : null;
        }
        return \ALista\Mask::dataParaIso($v);
    }
}

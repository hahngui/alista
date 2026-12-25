<?php
declare(strict_types=1);

namespace App\Services;

use App\Core\Database;
use App\Core\HttpException;
use App\Policies\GroupPolicy;
use App\Policies\ProfilePolicy;

/**
 * Amigo-secreto (PRD 12).
 * - Participantes são perfis do grupo; quem responde por um perfil administrado é um responsável.
 * - Sorteio com random_int (CSPRNG): ninguém tira a si mesmo; exclusões e "sem pares recíprocos" são respeitados.
 *   Se não houver solução, o sorteio falha com explicação, nunca relaxa restrições.
 * - Cada conta lê só as linhas dos perfis que ela controla. O organizador vê situação, não a relação.
 * - Mudar participantes ou restrições depois do sorteio invalida as atribuições e exige novo sorteio explícito.
 */
final class ExchangeService
{
    public function __construct(
        private Database $db,
        private GroupPolicy $groups,
        private ProfilePolicy $profiles,
        private NotificationService $notifications,
    ) {
    }

    /**
     * @param list<int> $profileIds
     * @return array{ok:bool, id?:int, errors?:array<string,string>}
     */
    public function create(int $organizerId, int $groupId, array $in, array $profileIds): array
    {
        if (!$this->groups->isMember($organizerId, $groupId)) {
            throw new HttpException(404, 'Grupo não encontrado.');
        }
        $errors = [];
        $name = mb_substr(WishInput::text($in['name'] ?? ''), 0, 120);
        $date = CollectiveService::date($in['event_date'] ?? null);
        $acceptBy = CollectiveService::date($in['accept_by'] ?? null);
        $min = CollectiveService::cents($in['budget_min'] ?? null);
        $max = CollectiveService::cents($in['budget_max'] ?? null);
        if ($name === '') {
            $errors['name'] = 'Dê um nome, como "Amigo-secreto de Natal".';
        }
        if (($in['event_date'] ?? '') !== '' && $date === null) {
            $errors['event_date'] = 'Use uma data como 24/12/2026.';
        }
        if (($in['accept_by'] ?? '') !== '' && $acceptBy === null) {
            $errors['accept_by'] = 'Use uma data como 15/12/2026.';
        }
        $today = OccasionService::localToday('America/Sao_Paulo')->format('Y-m-d');
        if ($date !== null && $date < $today) {
            $errors['event_date'] = 'Essa data já passou.';
        }
        if ($acceptBy !== null && $acceptBy < $today) {
            $errors['accept_by'] = 'Essa data já passou.';
        } elseif ($acceptBy !== null && $date !== null && $acceptBy > $date) {
            $errors['accept_by'] = 'O prazo para responder precisa ser antes da troca.';
        }
        if ($min !== null && $max !== null && $min > $max) {
            $errors['budget_max'] = 'O valor máximo precisa ser maior que o mínimo.';
        }
        $valid = $this->groupProfiles($groupId);
        $chosen = array_values(array_intersect(array_unique(array_map('intval', $profileIds)), array_keys($valid)));
        if (count($chosen) < 3) {
            $errors['participants'] = 'Escolha pelo menos três pessoas.';
        }
        if ($errors) {
            return ['ok' => false, 'errors' => $errors];
        }
        $id = $this->db->transaction(function (Database $db) use ($organizerId, $groupId, $in, $name, $date, $acceptBy, $min, $max, $chosen): int {
            $id = $db->insert(
                'INSERT INTO exchanges (group_id, name, event_date, budget_min_cents, budget_max_cents, accept_by, rules, no_reciprocal, organizer_account_id) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)',
                [$groupId, $name, $date, $min, $max, $acceptBy, mb_substr(WishInput::multiline($in['rules'] ?? ''), 0, 1000) ?: null, !empty($in['no_reciprocal']) ? 1 : 0, $organizerId],
            );
            foreach ($chosen as $p) {
                $db->run('INSERT INTO exchange_participants (exchange_id, profile_id) VALUES (?, ?)', [$id, $p]);
            }
            return $id;
        });
        $this->sendInvites($id, $name, $chosen);
        return ['ok' => true, 'id' => $id];
    }

    /** @param list<int> $profileIds */
    private function sendInvites(int $exchangeId, string $name, array $profileIds): void
    {
        foreach ($profileIds as $p) {
            $who = $this->managedName($p);
            foreach ($this->controllers($p) as $acc) {
                $this->notifications->notify($acc, 'exchange', 'Convite para amigo-secreto', 'Responda se ' . ($who !== null ? $who . ' ' : '') . 'vai participar de "' . $name . '".', '/amigo-secreto/' . $exchangeId, 'exchange-invite:' . $exchangeId . ':' . $p, 'exchange', $exchangeId);
            }
        }
    }

    /** Aceitar ou recusar por um perfil que a conta controla (pessoal ou administrado). */
    public function respond(int $accountId, int $exchangeId, int $profileId, bool $accept): void
    {
        $ex = $this->exchange($exchangeId);
        if (!$this->profiles->canManage($accountId, $profileId)) {
            throw new HttpException(404, 'Participação não encontrada.');
        }
        if ($ex['status'] === 'cancelled') {
            throw new HttpException(409, 'Este amigo-secreto foi cancelado.');
        }
        $before = $this->db->scalar('SELECT status FROM exchange_participants WHERE exchange_id = ? AND profile_id = ?', [$exchangeId, $profileId]);
        if ($before === null) {
            throw new HttpException(404, 'Participação não encontrada.');
        }
        $after = $accept ? 'accepted' : 'declined';
        if ($before === $after) {
            return;
        }
        $this->db->run(
            'UPDATE exchange_participants SET status = ?, responded_by = ?, responded_at = UTC_TIMESTAMP(6) WHERE exchange_id = ? AND profile_id = ?',
            [$after, $accountId, $exchangeId, $profileId],
        );
        // Quem não estava no sorteio e recusa não muda nada: o resultado dos outros continua valendo.
        if ($ex['status'] === 'drawn' && ($accept || $before === 'accepted')) {
            $this->invalidate($exchangeId, (int) $ex['organizer_account_id'], 'Uma participação mudou depois do sorteio.');
        }
    }

    /**
     * Salvar sem mudar nada não desfaz o sorteio. Quem entra na lista recebe convite.
     * @param list<array{0:int,1:int}> $exclusions pares [quem dá, quem recebe] que não podem sair
     * @return bool se algo mudou
     */
    public function setRules(int $organizerId, int $exchangeId, array $exclusions, bool $noReciprocal, ?array $participants = null): bool
    {
        $ex = $this->organized($organizerId, $exchangeId);
        if ($ex['status'] === 'cancelled') {
            throw new HttpException(409, 'Este amigo-secreto foi cancelado.');
        }
        $have = array_map('intval', array_column($this->db->all('SELECT profile_id FROM exchange_participants WHERE exchange_id = ?', [$exchangeId]), 'profile_id'));
        $final = $have;
        if ($participants !== null) {
            $final = array_values(array_intersect(array_unique(array_map('intval', $participants)), array_keys($this->groupProfiles((int) $ex['group_id']))));
            if (count($final) < 3) {
                throw new HttpException(422, 'Escolha pelo menos três pessoas.');
            }
        }
        $added = array_values(array_diff($final, $have));
        $removed = array_values(array_diff($have, $final));
        $wanted = [];
        foreach ($exclusions as [$g, $r]) {
            if ((int) $g !== (int) $r && in_array((int) $g, $final, true) && in_array((int) $r, $final, true)) {
                $wanted[(int) $g . '-' . (int) $r] = [(int) $g, (int) $r];
            }
        }
        $current = array_map(static fn ($x) => $x['giver_profile_id'] . '-' . $x['receiver_profile_id'], $this->db->all('SELECT giver_profile_id, receiver_profile_id FROM exchange_exclusions WHERE exchange_id = ?', [$exchangeId]));
        $keys = array_map('strval', array_keys($wanted));
        sort($current);
        sort($keys);
        if ($added === [] && $removed === [] && $current === $keys && (bool) $ex['no_reciprocal'] === $noReciprocal) {
            return false;
        }
        $this->db->transaction(function (Database $db) use ($exchangeId, $wanted, $noReciprocal, $added, $removed): void {
            $db->run('UPDATE exchanges SET no_reciprocal = ? WHERE id = ?', [$noReciprocal ? 1 : 0, $exchangeId]);
            foreach ($added as $p) {
                $db->run('INSERT INTO exchange_participants (exchange_id, profile_id) VALUES (?, ?)', [$exchangeId, $p]);
            }
            foreach ($removed as $p) {
                $db->run('DELETE FROM exchange_participants WHERE exchange_id = ? AND profile_id = ?', [$exchangeId, $p]);
            }
            $db->run('DELETE FROM exchange_exclusions WHERE exchange_id = ?', [$exchangeId]);
            foreach ($wanted as [$g, $r]) {
                $db->run('INSERT INTO exchange_exclusions (exchange_id, giver_profile_id, receiver_profile_id) VALUES (?, ?, ?)', [$exchangeId, $g, $r]);
            }
        });
        if ($ex['status'] === 'drawn') {
            $this->invalidate($exchangeId, $organizerId, 'Participantes ou restrições mudaram.');
        }
        $this->sendInvites($exchangeId, (string) $ex['name'], $added);
        return true;
    }

    /** Sorteia (ou refaz) com os aceitos. @return int número de participantes sorteados */
    public function draw(int $organizerId, int $exchangeId): int
    {
        $ex = $this->organized($organizerId, $exchangeId);
        if ($ex['status'] === 'cancelled') {
            throw new HttpException(409, 'Este amigo-secreto foi cancelado.');
        }
        $people = array_map('intval', array_column($this->db->all("SELECT profile_id FROM exchange_participants WHERE exchange_id = ? AND status = 'accepted' ORDER BY profile_id", [$exchangeId]), 'profile_id'));
        // Quem confirmou e depois saiu do grupo não entra: ninguém poderia ver a lista dessa pessoa.
        $people = array_values(array_intersect($people, array_keys($this->groupProfiles((int) $ex['group_id']))));
        if (count($people) < 3) {
            throw new HttpException(422, 'São precisos pelo menos três participantes confirmados para sortear.');
        }
        $excluded = [];
        foreach ($this->db->all('SELECT giver_profile_id, receiver_profile_id FROM exchange_exclusions WHERE exchange_id = ?', [$exchangeId]) as $x) {
            $excluded[(int) $x['giver_profile_id']][(int) $x['receiver_profile_id']] = true;
        }
        $pairs = self::solve($people, $excluded, (bool) $ex['no_reciprocal']);
        if ($pairs === null) {
            throw new HttpException(422, 'Não existe sorteio possível com essas restrições. Em "Participantes e restrições", tire alguma restrição e tente de novo.');
        }
        $redraw = (int) $ex['draw_version'] > 0;
        $this->db->transaction(function (Database $db) use ($exchangeId, $pairs): void {
            $ex = $db->one('SELECT draw_version FROM exchanges WHERE id = ? FOR UPDATE', [$exchangeId]);
            $v = (int) $ex['draw_version'] + 1;
            $db->run('UPDATE exchange_assignments SET invalidated_at = UTC_TIMESTAMP(6) WHERE exchange_id = ? AND invalidated_at IS NULL', [$exchangeId]);
            foreach ($pairs as $giver => $receiver) {
                $db->run('INSERT INTO exchange_assignments (exchange_id, draw_version, giver_profile_id, receiver_profile_id) VALUES (?, ?, ?, ?)', [$exchangeId, $v, $giver, $receiver]);
            }
            $db->run("UPDATE exchanges SET status = 'drawn', draw_version = ?, drawn_at = UTC_TIMESTAMP(6) WHERE id = ?", [$v, $exchangeId]);
        });
        foreach ($people as $p) {
            $who = $this->managedName($p);
            $see = $who !== null ? 'Veja quem ' . $who . ' tirou' : 'Veja quem você tirou';
            foreach ($this->controllers($p) as $acc) {
                $this->notifications->notify(
                    $acc, 'exchange', $redraw ? 'O amigo-secreto foi sorteado de novo' : 'O amigo-secreto foi sorteado',
                    $redraw ? 'O resultado anterior não vale mais. ' . $see . ' agora. Um novo sorteio não apaga o que alguém já viu.' : $see . '. ' . ($who !== null ? 'Só quem cuida da lista vê.' : 'Só você vê.'),
                    '/amigo-secreto/' . $exchangeId, 'exchange-draw:' . $exchangeId . ':' . ($ex['draw_version'] + 1) . ':' . $p, 'exchange', $exchangeId,
                );
            }
        }
        return count($pairs);
    }

    public function cancel(int $organizerId, int $exchangeId): void
    {
        $ex = $this->organized($organizerId, $exchangeId);
        if ($ex['status'] === 'cancelled') {
            return;
        }
        $this->db->run("UPDATE exchanges SET status = 'cancelled' WHERE id = ?", [$exchangeId]);
        $this->db->run('UPDATE exchange_assignments SET invalidated_at = UTC_TIMESTAMP(6) WHERE exchange_id = ? AND invalidated_at IS NULL', [$exchangeId]);
        foreach ($this->db->all("SELECT profile_id FROM exchange_participants WHERE exchange_id = ? AND status <> 'declined'", [$exchangeId]) as $p) {
            foreach ($this->controllers((int) $p['profile_id']) as $acc) {
                if ($acc !== $organizerId) {
                    $this->notifications->notify($acc, 'exchange', 'Um amigo-secreto foi cancelado', '"' . $ex['name'] . '" não vai mais acontecer. Presentes já reservados continuam com você.', '/amigo-secreto/' . $exchangeId, 'exchange-cancel:' . $exchangeId, 'exchange', $exchangeId);
                }
            }
        }
    }

    /**
     * Visão de quem abre a página. 404 para quem não está no grupo.
     * @return array{exchange:array, organizer:bool, mine:list<array>, gone:list<string>, participants:list<array>, exclusions:list<array>, groupProfiles:array<int,string>}
     */
    public function view(int $accountId, int $exchangeId): array
    {
        $ex = $this->exchange($exchangeId);
        $organizer = (int) $ex['organizer_account_id'] === $accountId;
        $mine = $this->db->all(
            "SELECT ep.profile_id, ep.status, p.display_name, p.kind,
                    a.receiver_profile_id, a.viewed_at, rp.display_name AS receiver_name
               FROM exchange_participants ep JOIN profiles p ON p.id = ep.profile_id
               LEFT JOIN exchange_assignments a ON a.exchange_id = ep.exchange_id AND a.giver_profile_id = ep.profile_id
                     AND a.draw_version = ? AND a.invalidated_at IS NULL
               LEFT JOIN profiles rp ON rp.id = a.receiver_profile_id
              WHERE ep.exchange_id = ?
                AND ((p.kind = 'personal' AND p.account_id = ?) OR (p.kind = 'managed' AND EXISTS (SELECT 1 FROM profile_managers pm WHERE pm.profile_id = p.id AND pm.account_id = ?)))",
            [(int) $ex['draw_version'], $exchangeId, $accountId, $accountId],
        );
        if (!$organizer && $mine === [] && !$this->groups->isMember($accountId, (int) $ex['group_id'])) {
            throw new HttpException(404, 'Amigo-secreto não encontrado.');
        }
        foreach ($mine as $m) {
            if ($m['receiver_profile_id'] !== null && $m['viewed_at'] === null) {
                $this->db->run('UPDATE exchange_assignments SET viewed_at = UTC_TIMESTAMP(6) WHERE exchange_id = ? AND draw_version = ? AND giver_profile_id = ?', [$exchangeId, (int) $ex['draw_version'], (int) $m['profile_id']]);
            }
        }
        $ex['organizer_name'] = (string) $this->db->scalar('SELECT display_name FROM accounts WHERE id = ?', [(int) $ex['organizer_account_id']]);
        $inGroup = $this->groupProfiles((int) $ex['group_id']);
        foreach ($mine as &$m) {
            $m['receiver_in_group'] = $m['receiver_profile_id'] === null || isset($inGroup[(int) $m['receiver_profile_id']]);
        }
        unset($m);
        $gone = [];
        if ($organizer && $ex['status'] === 'drawn') {
            foreach ($this->db->all(
                'SELECT p.id, p.display_name FROM exchange_assignments a JOIN profiles p ON p.id = a.giver_profile_id
                  WHERE a.exchange_id = ? AND a.draw_version = ? AND a.invalidated_at IS NULL ORDER BY p.display_name', [$exchangeId, (int) $ex['draw_version']]) as $p) {
                if (!isset($inGroup[(int) $p['id']])) {
                    $gone[] = (string) $p['display_name'];
                }
            }
        }
        return [
            'exchange' => $ex,
            'organizer' => $organizer,
            'mine' => $mine,
            // Quem estava no sorteio e saiu do grupo: só os nomes, nunca quem tirou quem.
            'gone' => $gone,
            // Situação de participação é pública no evento; a relação de quem tirou quem nunca sai daqui.
            'participants' => array_map(
                static fn (array $p): array => $p + ['in_group' => isset($inGroup[(int) $p['profile_id']])],
                $this->db->all('SELECT ep.profile_id, ep.status, p.display_name FROM exchange_participants ep JOIN profiles p ON p.id = ep.profile_id WHERE ep.exchange_id = ? ORDER BY p.display_name', [$exchangeId]),
            ),
            'exclusions' => $organizer ? $this->db->all('SELECT giver_profile_id, receiver_profile_id FROM exchange_exclusions WHERE exchange_id = ?', [$exchangeId]) : [],
            'groupProfiles' => $organizer ? $inGroup : [],
        ];
    }

    /** Eventos em que a conta participa (por algum perfil) ou organiza. @return list<array> */
    public function mine(int $accountId): array
    {
        return $this->db->all(
            "SELECT DISTINCT e.* FROM exchanges e
               LEFT JOIN exchange_participants ep ON ep.exchange_id = e.id
               LEFT JOIN profiles p ON p.id = ep.profile_id
              WHERE e.status <> 'cancelled' AND (e.organizer_account_id = ?
                 OR (p.kind = 'personal' AND p.account_id = ?)
                 OR (p.kind = 'managed' AND EXISTS (SELECT 1 FROM profile_managers pm WHERE pm.profile_id = p.id AND pm.account_id = ?)))
              ORDER BY e.event_date IS NULL, e.event_date, e.id DESC",
            [$accountId, $accountId, $accountId],
        );
    }

    /** @return list<array> */
    public function forGroup(int $accountId, int $groupId): array
    {
        if (!$this->groups->isMember($accountId, $groupId)) {
            return [];
        }
        return $this->db->all("SELECT * FROM exchanges WHERE group_id = ? AND status <> 'cancelled' ORDER BY id DESC", [$groupId]);
    }

    /** @return array<int,string> perfil => nome, dos perfis que participam do grupo */
    public function groupProfiles(int $groupId): array
    {
        $rows = $this->db->all("SELECT p.id, p.display_name FROM group_profiles gp JOIN profiles p ON p.id = gp.profile_id AND p.status = 'active' WHERE gp.group_id = ? ORDER BY p.display_name", [$groupId]);
        return array_column($rows, 'display_name', 'id');
    }

    /**
     * Encontra uma atribuição válida aleatória. Primeiro tenta permutações aleatórias (distribuição uniforme entre as
     * válidas); se as restrições forem apertadas, busca com retrocesso em ordem aleatória, que também prova se não há solução.
     * @param list<int> $people
     * @param array<int,array<int,bool>> $excluded
     * @return array<int,int>|null quem dá => quem recebe
     */
    public static function solve(array $people, array $excluded, bool $noReciprocal): ?array
    {
        $ok = static function (int $g, int $r, array $pairs) use ($excluded, $noReciprocal): bool {
            return $g !== $r && empty($excluded[$g][$r]) && !($noReciprocal && ($pairs[$r] ?? null) === $g);
        };
        for ($try = 0; $try < 2000; $try++) {
            $perm = self::shuffle($people);
            $pairs = [];
            $valid = true;
            foreach ($people as $i => $g) {
                if (!$ok($g, $perm[$i], $pairs)) {
                    $valid = false;
                    break;
                }
                $pairs[$g] = $perm[$i];
            }
            if ($valid) {
                return $pairs;
            }
        }
        // Busca com retrocesso: decide primeiro quem tem menos opções e abandona cedo os ramos em que
        // já não há como todos tirarem alguém (emparelhamento), para grupos grandes não travarem a página.
        $deadline = microtime(true) + 5;
        $search = static function (array $result, array $free) use (&$search, $people, $ok, $deadline): ?array {
            $left = array_values(array_diff($people, array_keys($result)));
            if ($left === []) {
                return $result;
            }
            $options = [];
            foreach ($left as $g) {
                $options[$g] = array_values(array_filter($free, static fn (int $r): bool => $ok($g, $r, $result)));
            }
            if (microtime(true) > $deadline || !self::matchable($options)) {
                return null;
            }
            uasort($options, static fn (array $a, array $b): int => count($a) <=> count($b));
            $g = array_key_first($options);
            foreach (self::shuffle($options[$g]) as $r) {
                $found = $search($result + [$g => $r], array_values(array_diff($free, [$r])));
                if ($found !== null) {
                    return $found;
                }
            }
            return null;
        };
        return $search([], self::shuffle($people));
    }

    /** Existe um jeito de dar uma pessoa diferente a cada um? (caminhos aumentantes) @param array<int,list<int>> $options */
    private static function matchable(array $options): bool
    {
        $owner = [];
        $assign = static function (int $g, array &$seen) use (&$assign, &$owner, $options): bool {
            foreach ($options[$g] as $r) {
                if (isset($seen[$r])) {
                    continue;
                }
                $seen[$r] = true;
                if (!isset($owner[$r]) || $assign($owner[$r], $seen)) {
                    $owner[$r] = $g;
                    return true;
                }
            }
            return false;
        };
        foreach (array_keys($options) as $g) {
            $seen = [];
            if (!$assign($g, $seen)) {
                return false;
            }
        }
        return true;
    }

    /** Fisher-Yates com random_int (CSPRNG). @param list<int> $a @return list<int> */
    private static function shuffle(array $a): array
    {
        for ($i = count($a) - 1; $i > 0; $i--) {
            $j = random_int(0, $i);
            [$a[$i], $a[$j]] = [$a[$j], $a[$i]];
        }
        return $a;
    }

    private function invalidate(int $exchangeId, int $organizerId, string $why): void
    {
        $this->db->run('UPDATE exchange_assignments SET invalidated_at = UTC_TIMESTAMP(6) WHERE exchange_id = ? AND invalidated_at IS NULL', [$exchangeId]);
        $this->db->run("UPDATE exchanges SET status = 'inviting' WHERE id = ?", [$exchangeId]);
        foreach ($this->db->all('SELECT profile_id FROM exchange_participants WHERE exchange_id = ?', [$exchangeId]) as $p) {
            foreach ($this->controllers((int) $p['profile_id']) as $acc) {
                $this->notifications->notify($acc, 'exchange', 'O sorteio do amigo-secreto precisa ser refeito', $why . ' O resultado anterior não vale mais.', '/amigo-secreto/' . $exchangeId, null, 'exchange', $exchangeId);
            }
        }
        if ($organizerId > 0) {
            $this->notifications->notify($organizerId, 'exchange', 'Refaça o sorteio do amigo-secreto', $why, '/amigo-secreto/' . $exchangeId, null, 'exchange', $exchangeId);
        }
    }

    /** Nome do perfil quando outra pessoa responde por ele; null quando é o da própria conta. */
    private function managedName(int $profileId): ?string
    {
        $name = $this->db->scalar("SELECT display_name FROM profiles WHERE id = ? AND kind = 'managed'", [$profileId]);
        return $name ? (string) $name : null;
    }

    /** Contas que respondem por um perfil: o titular ou os responsáveis. @return list<int> */
    private function controllers(int $profileId): array
    {
        $p = $this->db->one('SELECT kind, account_id FROM profiles WHERE id = ?', [$profileId]);
        if ($p === null) {
            return [];
        }
        if ($p['kind'] === 'personal') {
            return [(int) $p['account_id']];
        }
        return array_map('intval', array_column($this->db->all('SELECT account_id FROM profile_managers WHERE profile_id = ?', [$profileId]), 'account_id'));
    }

    private function exchange(int $id): array
    {
        return $this->db->one('SELECT * FROM exchanges WHERE id = ?', [$id]) ?? throw new HttpException(404, 'Amigo-secreto não encontrado.');
    }

    private function organized(int $accountId, int $id): array
    {
        $ex = $this->exchange($id);
        if ((int) $ex['organizer_account_id'] !== $accountId) {
            throw new HttpException(404, 'Amigo-secreto não encontrado.');
        }
        return $ex;
    }
}

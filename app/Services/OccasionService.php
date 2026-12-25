<?php
declare(strict_types=1);

namespace App\Services;

use App\Core\Database;
use App\Core\HttpException;
use App\Policies\GroupPolicy;
use App\Policies\ProfilePolicy;
use DateTimeImmutable;
use DateTimeZone;

/**
 * Ocasiões, calendário e lembretes (PRD 9). Datas são civis; o fuso da conta só decide o momento do aviso.
 * Nada aqui toca em reservas: passar a data não libera, revela nem entrega presentes.
 */
final class OccasionService
{
    public const array LEADS = [30, 14, 7, 3, 1, 0];

    public function __construct(
        private Database $db,
        private GroupPolicy $groups,
        private ProfilePolicy $profiles,
        private NotificationService $notifications,
    ) {
    }

    /** Data em que um dia/mês cai no ano dado. 29/2 vira 28/2 em ano não bissexto; dia 31 vira o último dia do mês. */
    public static function occurrence(int $month, int $day, int $year): string
    {
        $last = (int) (new DateTimeImmutable(sprintf('%04d-%02d-01', $year, $month)))->format('t');
        return sprintf('%04d-%02d-%02d', $year, $month, min($day, $last));
    }

    /** Próxima ocorrência a partir de $today (inclusive). */
    public static function next(int $month, int $day, string $today): string
    {
        $y = (int) substr($today, 0, 4);
        $d = self::occurrence($month, $day, $y);
        return $d >= $today ? $d : self::occurrence($month, $day, $y + 1);
    }

    public static function localToday(string $timezone, ?DateTimeImmutable $now = null): DateTimeImmutable
    {
        try {
            $tz = new DateTimeZone($timezone);
        } catch (\Throwable) {
            $tz = new DateTimeZone('America/Sao_Paulo');
        }
        return ($now ?? new DateTimeImmutable('now', new DateTimeZone('UTC')))->setTimezone($tz);
    }

    public static function daysBetween(string $from, string $to): int
    {
        return (int) (new DateTimeImmutable($from))->diff(new DateTimeImmutable($to))->format('%r%a');
    }

    /**
     * Próximas datas que a conta pode ver: aniversários dos perfis que pode presentear e ocasiões dos seus grupos.
     * @return list<array{kind:string,id:int,title:string,date:string,days:int,href:string,group?:string}>
     */
    public function upcoming(int $accountId, int $withinDays = 366, ?string $today = null): array
    {
        $today ??= self::localToday($this->timezone($accountId))->format('Y-m-d');
        $items = [];
        $ids = array_column($this->profiles->giftableProfiles($accountId), 'id');
        if ($ids !== []) {
            $in = implode(',', array_fill(0, count($ids), '?'));
            foreach ($this->db->all("SELECT id, display_name, birth_day, birth_month FROM profiles WHERE id IN ($in) AND birth_day IS NOT NULL AND birth_month IS NOT NULL", $ids) as $p) {
                $date = self::next((int) $p['birth_month'], (int) $p['birth_day'], $today);
                $items[] = ['kind' => 'birthday', 'id' => (int) $p['id'], 'title' => 'Aniversário de ' . $p['display_name'], 'date' => $date,
                    'days' => self::daysBetween($today, $date), 'href' => '/familia/perfis/' . (int) $p['id']];
            }
        }
        foreach ($this->visibleOccasions($accountId) as $o) {
            $date = (string) $o['event_date'];
            if ((int) $o['yearly'] === 1) {
                $date = self::next((int) substr($date, 5, 2), (int) substr($date, 8, 2), $today);
            } elseif ($date < $today) {
                continue;
            }
            $items[] = ['kind' => 'occasion', 'id' => (int) $o['id'], 'title' => (string) $o['name'], 'date' => $date,
                'days' => self::daysBetween($today, $date), 'href' => '/ocasioes/' . (int) $o['id'], 'group' => (string) $o['group_name']];
        }
        $items = array_values(array_filter($items, static fn ($i) => $i['days'] <= $withinDays));
        usort($items, static fn ($a, $b) => [$a['date'], $a['title']] <=> [$b['date'], $b['title']]);
        return $items;
    }

    /** @return list<array> */
    private function visibleOccasions(int $accountId): array
    {
        return $this->db->all(
            "SELECT o.*, g.name AS group_name FROM occasions o
               JOIN family_groups g ON g.id = o.group_id AND g.status = 'active'
               JOIN memberships m ON m.group_id = o.group_id AND m.account_id = ? AND m.status = 'approved'
              WHERE o.status = 'active' ORDER BY o.event_date",
            [$accountId],
        );
    }

    /** @return array{ok:bool,id?:int,errors?:array<string,string>} */
    public function create(int $accountId, int $groupId, array $in): array
    {
        if (!$this->groups->isAdmin($accountId, $groupId)) {
            throw new HttpException(404, 'Grupo não encontrado.');
        }
        [$data, $errors] = $this->validate($in, self::localToday($this->timezone($accountId))->format('Y-m-d'));
        if ($errors) {
            return ['ok' => false, 'errors' => $errors];
        }
        return $this->db->transaction(function () use ($accountId, $groupId, $data, $in): array {
            $id = $this->db->insert(
                'INSERT INTO occasions (group_id, name, event_date, yearly, budget_min_cents, budget_max_cents, notes, created_by) VALUES (?, ?, ?, ?, ?, ?, ?, ?)',
                [$groupId, $data['name'], $data['event_date'], $data['yearly'], $data['budget_min_cents'], $data['budget_max_cents'], $data['notes'], $accountId],
            );
            $this->setParticipants($id, $groupId, (array) ($in['participantes'] ?? []));
            return ['ok' => true, 'id' => $id];
        });
    }

    /** @return array{ok:bool,errors?:array<string,string>} */
    public function update(int $accountId, int $occasionId, array $in): array
    {
        $o = $this->managed($accountId, $occasionId);
        // Uma ocasião antiga ainda pode ter o texto corrigido sem trocar a data.
        [$data, $errors] = $this->validate($in, min((string) $o['event_date'], self::localToday($this->timezone($accountId))->format('Y-m-d')));
        if ($errors) {
            return ['ok' => false, 'errors' => $errors];
        }
        // Os lembretes são calculados a partir da data atual da ocasião, então mudar a data já recalcula os próximos.
        $this->db->transaction(function () use ($occasionId, $o, $data, $in): void {
            $this->db->run(
                'UPDATE occasions SET name = ?, event_date = ?, yearly = ?, budget_min_cents = ?, budget_max_cents = ?, notes = ? WHERE id = ?',
                [$data['name'], $data['event_date'], $data['yearly'], $data['budget_min_cents'], $data['budget_max_cents'], $data['notes'], $occasionId],
            );
            $this->setParticipants($occasionId, (int) $o['group_id'], (array) ($in['participantes'] ?? []));
        });
        return ['ok' => true];
    }

    public function cancel(int $accountId, int $occasionId): void
    {
        $this->managed($accountId, $occasionId);
        $this->db->run("UPDATE occasions SET status = 'cancelled' WHERE id = ?", [$occasionId]);
        // Vínculos privados com a ocasião deixam de apontar para ela; as reservas continuam como estão.
        $this->db->run('UPDATE reservations SET occasion_id = NULL WHERE occasion_id = ?', [$occasionId]);
    }

    /** @return array{occasion:array, participants:list<array>, admin:bool, next:string, days:int} */
    public function view(int $accountId, int $occasionId): array
    {
        $o = $this->db->one("SELECT o.*, g.name AS group_name FROM occasions o JOIN family_groups g ON g.id = o.group_id WHERE o.id = ? AND o.status = 'active'", [$occasionId]);
        if ($o === null || !$this->groups->isMember($accountId, (int) $o['group_id'])) {
            throw new HttpException(404, 'Ocasião não encontrada.');
        }
        $today = self::localToday($this->timezone($accountId))->format('Y-m-d');
        $next = (int) $o['yearly'] === 1 ? self::next((int) substr($o['event_date'], 5, 2), (int) substr($o['event_date'], 8, 2), $today) : (string) $o['event_date'];
        return [
            'occasion' => $o,
            'participants' => $this->db->all('SELECT p.id, p.display_name FROM occasion_participants op JOIN profiles p ON p.id = op.profile_id WHERE op.occasion_id = ? ORDER BY p.display_name', [$occasionId]),
            'admin' => $this->groups->isAdmin($accountId, (int) $o['group_id']),
            'next' => $next,
            'days' => self::daysBetween($today, $next),
        ];
    }

    /** Ocasiões ativas de um grupo, para a página do grupo. @return list<array> */
    public function forGroup(int $accountId, int $groupId): array
    {
        if (!$this->groups->isMember($accountId, $groupId)) {
            return [];
        }
        $today = self::localToday($this->timezone($accountId))->format('Y-m-d');
        $out = [];
        foreach ($this->db->all("SELECT id, name, event_date, yearly FROM occasions WHERE group_id = ? AND status = 'active'", [$groupId]) as $o) {
            $date = (int) $o['yearly'] === 1 ? self::next((int) substr($o['event_date'], 5, 2), (int) substr($o['event_date'], 8, 2), $today) : (string) $o['event_date'];
            if ($date >= $today) {
                $out[] = ['id' => (int) $o['id'], 'name' => (string) $o['name'], 'date' => $date, 'days' => self::daysBetween($today, $date)];
            }
        }
        usort($out, static fn ($a, $b) => $a['date'] <=> $b['date']);
        return $out;
    }

    /** Perfis do grupo que podem participar da ocasião. @return list<array{id:int,display_name:string}> */
    public function groupProfiles(int $groupId): array
    {
        return array_map(static fn ($r) => ['id' => (int) $r['id'], 'display_name' => (string) $r['display_name']], $this->db->all(
            "SELECT p.id, p.display_name FROM group_profiles gp JOIN profiles p ON p.id = gp.profile_id AND p.status = 'active' WHERE gp.group_id = ? ORDER BY p.display_name",
            [$groupId],
        ));
    }

    /** Ocasiões que a conta pode usar para marcar um compromisso seu (privado). @return list<array{id:int,label:string}> */
    public function choices(int $accountId): array
    {
        $out = [];
        foreach ($this->upcoming($accountId) as $i) {
            if ($i['kind'] === 'occasion') {
                $out[] = ['id' => $i['id'], 'label' => $i['title'] . ' (' . date('d/m', strtotime($i['date'])) . ')'];
            }
        }
        return $out;
    }

    /** Vincula (ou desvincula) uma reserva do próprio autor a uma ocasião visível. Privado: ninguém mais vê. */
    public function tagReservation(int $accountId, int $reservationId, ?int $occasionId): void
    {
        $author = $this->db->scalar('SELECT author_account_id FROM reservations WHERE id = ?', [$reservationId]);
        if ($author === null || (int) $author !== $accountId) {
            throw new HttpException(404, 'Reserva não encontrada.');
        }
        if ($occasionId !== null && !in_array($occasionId, array_column($this->choices($accountId), 'id'), true)) {
            throw new HttpException(422, 'Escolha uma ocasião da sua família.');
        }
        $this->db->run('UPDATE reservations SET occasion_id = ? WHERE id = ? AND author_account_id = ?', [$occasionId, $reservationId, $accountId]);
    }

    /** @return array{birthdays:bool,occasions:bool,leads:list<int>,hour:int} */
    public function settings(int $accountId): array
    {
        $r = $this->db->one('SELECT * FROM reminder_settings WHERE account_id = ?', [$accountId]);
        if ($r === null) {
            return ['birthdays' => true, 'occasions' => true, 'leads' => [14, 3], 'hour' => 9];
        }
        $leads = array_values(array_filter(array_map('intval', explode(',', (string) $r['lead_days'])), static fn ($d) => in_array($d, self::LEADS, true)));
        return ['birthdays' => (bool) $r['birthdays'], 'occasions' => (bool) $r['occasions'], 'leads' => $leads, 'hour' => (int) $r['send_hour']];
    }

    public function saveSettings(int $accountId, array $in): void
    {
        $leads = array_values(array_unique(array_filter(array_map('intval', (array) ($in['antecedencia'] ?? [])), static fn ($d) => in_array($d, self::LEADS, true))));
        rsort($leads);
        $hour = max(0, min(23, (int) ($in['hora'] ?? 9)));
        $this->db->run(
            'INSERT INTO reminder_settings (account_id, birthdays, occasions, lead_days, send_hour) VALUES (?, ?, ?, ?, ?)
             ON DUPLICATE KEY UPDATE birthdays = VALUES(birthdays), occasions = VALUES(occasions), lead_days = VALUES(lead_days), send_hour = VALUES(send_hour)',
            [$accountId, !empty($in['aniversarios']) ? 1 : 0, !empty($in['ocasioes']) ? 1 : 0, implode(',', $leads), $hour],
        );
    }

    /**
     * Envia os lembretes devidos agora (rodar pelo worker a cada poucos minutos).
     * Só dispara no dia exato da antecedência, a partir do horário da conta: nunca retroativo.
     * Vários lembretes do mesmo dia viram um aviso só.
     */
    public function sendDue(?DateTimeImmutable $nowUtc = null): int
    {
        $sent = 0;
        foreach ($this->db->all("SELECT id, timezone FROM accounts WHERE status = 'active'") as $acc) {
            $accountId = (int) $acc['id'];
            $s = $this->settings($accountId);
            if ((!$s['birthdays'] && !$s['occasions']) || $s['leads'] === []) {
                continue;
            }
            $local = self::localToday((string) $acc['timezone'], $nowUtc);
            if ((int) $local->format('G') < $s['hour']) {
                continue;
            }
            $today = $local->format('Y-m-d');
            $lines = [];
            foreach ($this->upcoming($accountId, max($s['leads']), $today) as $i) {
                if (($i['kind'] === 'birthday' && !$s['birthdays']) || ($i['kind'] === 'occasion' && !$s['occasions']) || !in_array($i['days'], $s['leads'], true)) {
                    continue;
                }
                $fresh = $this->db->run('INSERT IGNORE INTO reminder_log (account_id, subject_key, occurs_on, lead_days) VALUES (?, ?, ?, ?)', [$accountId, $i['kind'] . ':' . $i['id'], $i['date'], $i['days']])->rowCount();
                if ($fresh < 1) {
                    continue;
                }
                $lines[] = $i['title'] . ' ' . self::whenText($i['days'], $i['date']);
            }
            if ($lines === []) {
                continue;
            }
            $title = count($lines) === 1 ? $lines[0] : count($lines) . ' datas chegando';
            $this->notifications->notify($accountId, 'occasion', mb_substr($title, 0, 160), count($lines) > 1 ? implode('. ', $lines) . '.' : 'Veja a lista e escolha com calma.', '/ocasioes', 'reminders:' . $today . ':' . md5(implode('|', $lines)), 'occasion', null);
            $sent++;
        }
        return $sent;
    }

    /** U22: onde a data completa já aparece ao lado, use $withDate = false para não repeti-la. */
    public static function whenText(int $days, string $date, bool $withDate = true): string
    {
        return match (true) {
            $days === -1 => 'foi ontem',
            $days < -1 => 'foi há ' . -$days . ' dias',
            $days === 0 => 'é hoje',
            $days === 1 => 'é amanhã',
            default => 'em ' . $days . ' dias' . ($withDate ? ' (' . date('d/m', strtotime($date)) . ')' : ''),
        };
    }

    /** Calendário (iCalendar) só com datas autorizadas: sem reservas, sorteados ou autores (PRD 9, CA-60). */
    public function ics(int $accountId): string
    {
        $today = self::localToday($this->timezone($accountId))->format('Y-m-d');
        $lines = ['BEGIN:VCALENDAR', 'VERSION:2.0', 'PRODID:-//A Lista//Ocasioes//PT-BR', 'CALSCALE:GREGORIAN', 'X-WR-CALNAME:A Lista'];
        $stamp = gmdate('Ymd\THis\Z');
        foreach ($this->upcoming($accountId, 366, $today) as $i) {
            $years = $i['kind'] === 'birthday' || $this->isYearly($i) ? 3 : 1;
            for ($k = 0; $k < $years; $k++) {
                $date = $k === 0 ? $i['date'] : self::occurrence((int) substr($i['date'], 5, 2), $this->baseDay($i), (int) substr($i['date'], 0, 4) + $k);
                $d = new DateTimeImmutable($date);
                $lines[] = 'BEGIN:VEVENT';
                $lines[] = 'UID:' . $i['kind'] . '-' . $i['id'] . '-' . $d->format('Y') . '@alista';
                $lines[] = 'DTSTAMP:' . $stamp;
                $lines[] = 'DTSTART;VALUE=DATE:' . $d->format('Ymd');
                $lines[] = 'DTEND;VALUE=DATE:' . $d->modify('+1 day')->format('Ymd');
                $lines[] = 'SUMMARY:' . self::icsText($i['title']);
                $lines[] = 'END:VEVENT';
            }
        }
        $lines[] = 'END:VCALENDAR';
        return implode("\r\n", array_map(self::icsFold(...), $lines)) . "\r\n";
    }

    private function isYearly(array $i): bool
    {
        return $i['kind'] === 'occasion' && (int) $this->db->scalar('SELECT yearly FROM occasions WHERE id = ?', [$i['id']]) === 1;
    }

    /** Dia cadastrado (preserva 29/2 entre anos). */
    private function baseDay(array $i): int
    {
        $day = $i['kind'] === 'birthday'
            ? $this->db->scalar('SELECT birth_day FROM profiles WHERE id = ?', [$i['id']])
            : $this->db->scalar('SELECT DAY(event_date) FROM occasions WHERE id = ?', [$i['id']]);
        return (int) $day;
    }

    /** Linhas de até 75 bytes, sem partir letra acentuada (RFC 5545, 3.1). */
    private static function icsFold(string $line): string
    {
        $out = '';
        while (strlen($line) > 73) {
            $part = mb_strcut($line, 0, 73, 'UTF-8');
            $out .= $part . "\r\n ";
            $line = substr($line, strlen($part));
        }
        return $out . $line;
    }

    private static function icsText(string $s): string
    {
        return str_replace(["\\", ';', ',', "\n", "\r"], ['\\\\', '\\;', '\\,', '\\n', ''], $s);
    }

    private function timezone(int $accountId): string
    {
        return (string) ($this->db->scalar('SELECT timezone FROM accounts WHERE id = ?', [$accountId]) ?: 'America/Sao_Paulo');
    }

    private function managed(int $accountId, int $occasionId): array
    {
        $o = $this->db->one("SELECT * FROM occasions WHERE id = ? AND status = 'active'", [$occasionId]);
        if ($o === null || !$this->groups->isAdmin($accountId, (int) $o['group_id'])) {
            throw new HttpException(404, 'Ocasião não encontrada.');
        }
        return $o;
    }

    private function setParticipants(int $occasionId, int $groupId, array $profileIds): void
    {
        $allowed = array_column($this->groupProfiles($groupId), 'id');
        $this->db->run('DELETE FROM occasion_participants WHERE occasion_id = ?', [$occasionId]);
        foreach (array_unique(array_map('intval', $profileIds)) as $pid) {
            if (in_array($pid, $allowed, true)) {
                $this->db->run('INSERT INTO occasion_participants (occasion_id, profile_id) VALUES (?, ?)', [$occasionId, $pid]);
            }
        }
    }

    /** @return array{0:array,1:array<string,string>} */
    private function validate(array $in, string $notBefore): array
    {
        $errors = [];
        $name = mb_substr(WishInput::text($in['name'] ?? ''), 0, 120);
        if ($name === '') {
            $errors['name'] = 'Dê um nome para a ocasião.';
        }
        $date = CollectiveService::date($in['date'] ?? '');
        if ($date === null) {
            $errors['date'] = 'Digite a data como 24/12/2026.';
        } elseif ($date < $notBefore && empty($in['yearly'])) {
            $errors['date'] = 'Essa data já passou. Se acontece todo ano, marque "Repete todo ano".';
        }
        $min = trim((string) ($in['budget_min'] ?? '')) !== '' ? CollectiveService::cents($in['budget_min']) : null;
        $max = trim((string) ($in['budget_max'] ?? '')) !== '' ? CollectiveService::cents($in['budget_max']) : null;
        if ((trim((string) ($in['budget_min'] ?? '')) !== '' && $min === null) || (trim((string) ($in['budget_max'] ?? '')) !== '' && $max === null)) {
            $errors['budget'] = 'Digite valores como 100,00.';
        } elseif ($min !== null && $max !== null && $min > $max) {
            $errors['budget'] = 'O valor mínimo é maior que o máximo.';
        }
        return [[
            'name' => $name, 'event_date' => $date, 'yearly' => !empty($in['yearly']) ? 1 : 0,
            'budget_min_cents' => $min, 'budget_max_cents' => $max,
            'notes' => mb_substr(WishInput::multiline($in['notes'] ?? ''), 0, 1000) ?: null,
        ], $errors];
    }
}

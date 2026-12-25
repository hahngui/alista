<?php
declare(strict_types=1);

namespace Tests\Database;

use App\Core\HttpException;
use App\Policies\GroupPolicy;
use App\Policies\ProfilePolicy;
use App\Policies\WishPolicy;
use App\Repositories\WishRepository;
use App\Services\NotificationService;
use App\Services\OccasionService;
use App\Services\ReservationService;
use DateTimeImmutable;
use DateTimeZone;
use Tests\DatabaseTestCase;
use Tests\Support\Browser;

/** Ocasiões, calendário e lembretes (PRD 9; CA-59, CA-60). */
final class OccasionTest extends DatabaseTestCase
{
    private OccasionService $svc;

    public function setUp(): void
    {
        parent::setUp();
        $_SESSION = [];
        $this->svc = new OccasionService($this->database, new GroupPolicy($this->database), new ProfilePolicy($this->database), new NotificationService($this->database));
    }

    private static function utc(string $s): DateTimeImmutable
    {
        return new DateTimeImmutable($s, new DateTimeZone('UTC'));
    }

    /** @return array{marina:int, ana:int, beto:int, group:int} */
    private function scene(): array
    {
        $marina = $this->makeAccount('Marina');
        $ana = $this->makeAccount('Ana');
        $beto = $this->makeAccount('Beto');
        $group = $this->makeGroup($marina, [$ana, $beto]);
        foreach ([$marina, $ana, $beto] as $a) {
            $this->database->run('INSERT INTO group_profiles (group_id, profile_id, added_by) VALUES (?, ?, ?)', [$group, $this->personalProfile($a), $a]);
        }
        return compact('marina', 'ana', 'beto', 'group');
    }

    public function testLeapDayAndMonthEnd(): void
    {
        $this->assertSame('2027-02-28', OccasionService::occurrence(2, 29, 2027));
        $this->assertSame('2028-02-29', OccasionService::occurrence(2, 29, 2028));
        $this->assertSame('2027-04-30', OccasionService::occurrence(4, 31, 2027));
        $this->assertSame('2027-02-28', OccasionService::next(2, 29, '2026-12-10'));
        $this->assertSame('2026-12-24', OccasionService::next(12, 24, '2026-12-24'));
        $this->assertSame('2027-12-09', OccasionService::next(12, 9, '2026-12-10'));
    }

    /** CA-59: 29/2 e fusos diferentes; lembrete só a partir do horário local e nunca retroativo. */
    public function testRemindersFollowTimezoneAndDoNotRepeat(): void
    {
        $s = $this->scene();
        $this->database->run('UPDATE profiles SET birth_day = 29, birth_month = 2 WHERE id = ?', [$this->personalProfile($s['marina'])]);
        $this->database->run("UPDATE accounts SET timezone = 'Asia/Tokyo' WHERE id = ?", [$s['beto']]);
        // 2027 não é bissexto: aniversário em 28/02; 14 dias antes = 14/02.
        // 14/02 às 10h UTC: São Paulo 07h (antes das 9h), Tóquio 19h.
        $this->assertSame(1, $this->svc->sendDue(self::utc('2027-02-14 10:00')));
        $this->assertSame(1, (int) $this->database->scalar("SELECT COUNT(*) FROM notifications WHERE account_id = ? AND category = 'occasion'", [$s['beto']]));
        $this->assertSame(0, (int) $this->database->scalar("SELECT COUNT(*) FROM notifications WHERE account_id = ? AND category = 'occasion'", [$s['ana']]));
        // 12h UTC = 09h em São Paulo: Ana recebe; Beto não recebe de novo.
        $this->assertSame(1, $this->svc->sendDue(self::utc('2027-02-14 12:00')));
        $this->assertSame(0, $this->svc->sendDue(self::utc('2027-02-14 13:00')));
        // A própria aniversariante não recebe lembrete do próprio aniversário.
        $this->assertSame(0, (int) $this->database->scalar("SELECT COUNT(*) FROM notifications WHERE account_id = ?", [$s['marina']]));
        // Dia seguinte, fora das antecedências: nada retroativo.
        $this->assertSame(0, $this->svc->sendDue(self::utc('2027-02-15 15:00')));
        $this->assertContains('14 dias', (string) $this->database->scalar('SELECT title FROM notifications WHERE account_id = ?', [$s['ana']]));
        // Desligar aniversários suprime.
        $this->svc->saveSettings($s['ana'], ['ocasioes' => '1', 'antecedencia' => ['14', '3'], 'hora' => '9']);
        $this->assertSame(1, $this->svc->sendDue(self::utc('2027-02-25 13:00'))); // 3 dias antes: Beto sim (Tóquio 22h), Ana desligou
    }

    public function testOccasionsConsolidateAndRecalculate(): void
    {
        $s = $this->scene();
        $this->assertThrows(HttpException::class, fn () => $this->svc->create($s['ana'], $s['group'], ['name' => 'Natal', 'date' => '24/12/2027']));
        $r = $this->svc->create($s['marina'], $s['group'], ['name' => 'Natal', 'date' => '24/12/2027', 'budget_max' => '100,00', 'participantes' => [$this->personalProfile($s['ana'])]]);
        $this->assertTrue($r['ok']);
        $id = $r['id'];
        $r2 = $this->svc->create($s['marina'], $s['group'], ['name' => 'Ceia', 'date' => '24/12/2027']);
        $this->database->run('UPDATE profiles SET birth_day = 24, birth_month = 12 WHERE id = ?', [$this->personalProfile($s['beto'])]);
        $this->assertSame('Natal', $this->svc->view($s['ana'], $id)['occasion']['name']);
        $outsider = $this->makeAccount('Zeca');
        $this->assertThrows(HttpException::class, fn () => $this->svc->view($outsider, $id));

        // Três datas no mesmo dia viram um aviso só para Ana.
        $this->svc->sendDue(self::utc('2027-12-10 15:00'));
        $this->assertSame(1, (int) $this->database->scalar("SELECT COUNT(*) FROM notifications WHERE account_id = ? AND category = 'occasion'", [$s['ana']]));
        $this->assertContains('3 datas', (string) $this->database->scalar('SELECT title FROM notifications WHERE account_id = ?', [$s['ana']]));

        // Mudar a data recalcula: no novo dia de antecedência dispara de novo.
        $this->svc->update($s['marina'], $id, ['name' => 'Natal', 'date' => '25/12/2027']);
        $this->svc->sendDue(self::utc('2027-12-11 15:00'));
        $this->assertSame(2, (int) $this->database->scalar("SELECT COUNT(*) FROM notifications WHERE account_id = ? AND category = 'occasion'", [$s['ana']]));
        $this->svc->cancel($s['marina'], (int) $r2['id']);
        $this->assertSame(['Natal'], array_column(array_filter($this->svc->upcoming($s['ana'], 400, '2027-12-01'), static fn ($i) => $i['kind'] === 'occasion'), 'title'));
    }

    /** CA-60: calendário sem reservas; vínculo de compromisso é privado do autor. */
    public function testCalendarAndPrivateTag(): void
    {
        $s = $this->scene();
        $id = $this->svc->create($s['marina'], $s['group'], ['name' => 'Natal', 'date' => '24/12/2026', 'yearly' => '1'])['id'];
        $this->database->run('UPDATE profiles SET birth_day = 29, birth_month = 2 WHERE id = ?', [$this->personalProfile($s['marina'])]);
        $wish = (new WishRepository($this->database))->create(['profile_id' => $this->personalProfile($s['marina']), 'author_account_id' => $s['marina'], 'title' => 'Luminária secreta', 'status' => 'active', 'quantity_requested' => 1]);
        $this->shareWish($wish, $s['group'], $s['marina']);
        $res = (new ReservationService($this->database, new WishPolicy($this->database), new NotificationService($this->database)))->reserve($s['ana'], $wish, 1, 'k1');
        $rid = (int) $this->database->scalar('SELECT id FROM reservations WHERE author_account_id = ?', [$s['ana']]);
        $this->svc->tagReservation($s['ana'], $rid, $id);
        $this->assertSame($id, (int) $this->database->scalar('SELECT occasion_id FROM reservations WHERE id = ?', [$rid]));
        $this->assertThrows(HttpException::class, fn () => $this->svc->tagReservation($s['beto'], $rid, $id));

        $ics = $this->svc->ics($s['ana']);
        $this->assertContains('BEGIN:VCALENDAR', $ics);
        $this->assertContains('SUMMARY:Natal', $ics);
        $this->assertContains('Aniversário de Marina', $ics);
        $this->assertContains('DTSTART;VALUE=DATE:20280229', $ics); // 29/2 preservado no ano bissexto
        $this->assertNotContains('Luminária', $ics);
        unset($res);
    }

    public function testPagesRender(): void
    {
        $s = $this->scene();
        $marina = new Browser($this->database);
        $marina->login('marina@exemplo.test');
        $this->assertSame(200, $marina->get('/familia/grupos/' . $s['group'] . '/ocasioes/nova')->status);
        $res = $marina->post('/familia/grupos/' . $s['group'] . '/ocasioes', ['name' => 'Amigo da firma', 'date' => '20/06/2027', 'notes' => 'Levar sobremesa']);
        $this->assertContains('/ocasioes/', $res->headers['Location']);
        $this->assertContains('Levar sobremesa', $marina->get($res->headers['Location'])->body);
        $this->assertSame(200, $marina->get($res->headers['Location'] . '/editar')->status);
        $this->assertContains('Amigo da firma', $marina->get('/ocasioes')->body);
        $this->assertContains('Amigo da firma', $marina->get('/familia/grupos/' . $s['group'])->body);
        $this->assertSame(200, $marina->get('/inicio')->status);
        $cal = $marina->get('/ocasioes/calendario.ics');
        $this->assertContains('text/calendar', $cal->headers['Content-Type']);
        $this->assertSame('/ocasioes#lembretes', $marina->post('/ocasioes/lembretes', ['aniversarios' => '1', 'antecedencia' => ['7'], 'hora' => '20'])->headers['Location']);
        $this->assertSame(20, (int) $this->database->scalar('SELECT send_hour FROM reminder_settings WHERE account_id = ?', [$s['marina']]));
    }

    public function testPastDatesAndLongCalendarLines(): void
    {
        $this->assertSame('foi ontem', OccasionService::whenText(-1, '2026-12-24', false));
        $this->assertSame('foi há 15 dias', OccasionService::whenText(-15, '2026-12-10', false));
        $s = $this->scene();
        $past = $this->svc->create($s['marina'], $s['group'], ['name' => 'Formatura', 'date' => '10/01/2020']);
        $this->assertFalse($past['ok']);
        $this->assertTrue(isset($past['errors']['date']));
        $this->assertTrue($this->svc->create($s['marina'], $s['group'], ['name' => 'Natal', 'date' => '24/12/2020', 'yearly' => '1'])['ok']);

        $marina = new Browser($this->database);
        $marina->login('marina@exemplo.test');
        $marina->post('/familia/grupos/' . $s['group'] . '/ocasioes', ['name' => str_repeat('Comemoração ', 9), 'date' => date('d/m/Y', strtotime('+40 days'))]);
        $ics = $marina->get('/ocasioes/calendario.ics')->body;
        foreach (explode("\r\n", $ics) as $line) {
            $this->assertTrue(strlen($line) <= 75, $line);
            $this->assertTrue(mb_check_encoding($line, 'UTF-8'));
        }
        $this->assertContains(trim(str_repeat('Comemoração ', 9)), str_replace("\r\n ", '', $ics));
    }
}

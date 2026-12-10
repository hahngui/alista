<?php
declare(strict_types=1);

namespace Tests\Database;

use App\Core\Database;
use App\Repositories\WishRepository;
use Tests\DatabaseTestCase;

/** PRD 18.3 e 21: nenhuma dupla reserva de unidade, garantido pelo banco. */
final class ReservationIntegrityTest extends DatabaseTestCase
{
    public function testOneBlockingCommitmentPerUnit(): void
    {
        $marina = $this->makeAccount('Marina');
        $ana = $this->makeAccount('Ana');
        $beto = $this->makeAccount('Beto');
        $wish = (new WishRepository($this->database))->create(['profile_id' => $this->personalProfile($marina), 'author_account_id' => $marina, 'title' => 'Livro', 'status' => 'active', 'quantity_requested' => 2]);
        [$u1, $u2] = $this->unitsOf($wish);

        $r = $this->reserveUnit($u1, $ana);
        $this->assertThrows(\PDOException::class, fn () => $this->reserveUnit($u1, $beto), 'Segunda reserva da mesma unidade');
        $this->assertThrows(\PDOException::class, fn () => $this->reserveUnit($u1, $beto, 'purchased'));
        $this->reserveUnit($u2, $beto); // outra unidade do mesmo desejo: ok

        // Comprado e entregue continuam bloqueando; liberado devolve a unidade.
        $this->database->run("UPDATE reservations SET status = 'delivered' WHERE id = ?", [$r]);
        $this->assertThrows(\PDOException::class, fn () => $this->reserveUnit($u1, $beto));
        $this->database->run("UPDATE reservations SET status = 'released' WHERE id = ?", [$r]);
        $this->reserveUnit($u1, $beto);
        $this->assertSame(3, (int) $this->database->scalar('SELECT COUNT(*) FROM reservations'));
    }

    public function testConcurrentConnectionsProduceOneWinner(): void
    {
        $marina = $this->makeAccount('Marina');
        $ana = $this->makeAccount('Ana');
        $beto = $this->makeAccount('Beto');
        $wish = (new WishRepository($this->database))->create(['profile_id' => $this->personalProfile($marina), 'author_account_id' => $marina, 'title' => 'Caneca', 'status' => 'active']);
        [$unit] = $this->unitsOf($wish);

        $c1 = Database::fromConfig(self::testConfig());
        $c2 = Database::fromConfig(self::testConfig());
        $c1->pdo()->beginTransaction();
        $c1->run('INSERT INTO reservations (wish_unit_id, author_account_id) VALUES (?, ?)', [$unit, $ana]);
        $c2->pdo()->exec('SET SESSION innodb_lock_wait_timeout = 1');
        $c2->pdo()->beginTransaction();
        // A segunda espera o bloqueio da primeira e não consegue inserir.
        $this->assertThrows(\PDOException::class, fn () => $c2->run('INSERT INTO reservations (wish_unit_id, author_account_id) VALUES (?, ?)', [$unit, $beto]));
        $c2->pdo()->rollBack();
        $c1->pdo()->commit();
        $this->assertSame(1, (int) $this->database->scalar('SELECT COUNT(*) FROM reservations WHERE active_unit_id = ?', [$unit]));
    }

    public function testSecondPersonalProfileForSameAccountIsRejected(): void
    {
        $a = $this->makeAccount('Ana');
        $this->assertThrows(\PDOException::class, fn () => $this->database->run("INSERT INTO profiles (kind, account_id, display_name) VALUES ('personal', ?, 'Outra')", [$a]));
        // Perfil administrado não tem conta própria.
        $this->assertThrows(\PDOException::class, fn () => $this->database->run("INSERT INTO profiles (kind, account_id, display_name) VALUES ('managed', ?, 'Filho')", [$a]));
        $this->database->run("INSERT INTO profiles (kind, account_id, display_name) VALUES ('managed', NULL, 'Filho')");
        $this->assertTrue(true);
    }
}

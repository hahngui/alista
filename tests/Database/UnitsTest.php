<?php
declare(strict_types=1);

namespace Tests\Database;

use App\Policies\WishPolicy;
use App\Projections\WishProjection;
use App\Repositories\WishRepository;
use App\Services\NotificationService;
use App\Services\UnitService;
use App\Services\WishService;
use Tests\DatabaseTestCase;

/** PRD 8.1, 8.4; CA-06, CA-28, CA-34, CA-35, CA-36, CA-74. */
final class UnitsTest extends DatabaseTestCase
{
    private function services(): array
    {
        $policy = new WishPolicy($this->database);
        $notes = new NotificationService($this->database);
        $units = new UnitService($this->database, $policy, $notes);
        return [new WishService($this->database, $policy, $units), $units, $notes];
    }

    private function scenario(int $qty = 3): array
    {
        $marina = $this->makeAccount('Marina');
        $ana = $this->makeAccount('Ana');
        $beto = $this->makeAccount('Beto');
        $g = $this->makeGroup($marina, [$ana, $beto]);
        [$wishes] = $this->services();
        $id = $wishes->createDraft($marina, $this->personalProfile($marina), ['title' => 'Taça de vinho', 'quantity' => $qty]);
        $r = $wishes->save($marina, $id, ['title' => 'Taça de vinho', 'type' => 'product', 'quantity' => $qty, 'groups' => [$g]]);
        $this->assertTrue($r['ok'], json_encode($r['errors']));
        return [$marina, $ana, $beto, $g, $id];
    }

    private function ownerView(int $marina): array
    {
        return array_map([WishProjection::class, 'forOwner'], (new WishRepository($this->database))->listForOwner($this->personalProfile($marina)));
    }

    public function testDraftThenPublishWithExplicitGroups(): void
    {
        [$marina, $ana, , $g, $id] = $this->scenario();
        $this->assertSame('active', $this->database->scalar('SELECT status FROM wishes WHERE id = ?', [$id]));
        $this->assertSame(3, (int) $this->database->scalar("SELECT COUNT(*) FROM wish_units WHERE wish_id = ? AND status = 'active'", [$id]));
        $this->assertTrue((new WishPolicy($this->database))->canViewAsGiver($ana, $id));

        // Entrar em outro grupo não compartilha desejos antigos (CA-06).
        $carla = $this->makeAccount('Carla');
        $g2 = $this->makeGroup($carla, [$marina]);
        $this->assertFalse((new WishPolicy($this->database))->canViewAsGiver($carla, $id));
        [$wishes] = $this->services();
        $r = $wishes->save($marina, $id, ['title' => 'Taça de vinho', 'quantity' => 3, 'groups' => [$g, 999]]);
        $this->assertFalse($r['ok'], 'Grupo inexistente ou alheio é recusado');
    }

    public function testReduceQuantityPrefersFreeThenReservedAndKeepsOwnerViewIdentical(): void
    {
        [$marina, $ana, $beto, , $id] = $this->scenario(3);
        [$u1, $u2] = $this->unitsOf($id);
        $this->reserveUnit($u1, $ana, 'purchased');
        $this->reserveUnit($u2, $beto, 'reserved');
        [, $units, $notes] = $this->services();

        $units->setQuantity($marina, $id, 2); // retira a livre
        $this->assertSame(0, $notes->unreadCount($ana) + $notes->unreadCount($beto));
        $units->setQuantity($marina, $id, 1); // retira a reservada (não comprada), preserva a comprada
        $this->assertSame('closed', $this->database->scalar('SELECT status FROM reservations WHERE wish_unit_id = ?', [$u2]));
        $this->assertSame('purchased', $this->database->scalar('SELECT status FROM reservations WHERE wish_unit_id = ?', [$u1]));
        $this->assertSame(1, $notes->unreadCount($beto));
        $this->assertSame(0, $notes->unreadCount($marina), 'Titular nunca recebe aviso de reserva');

        // Visão do titular igual à de um desejo equivalente sem reservas (CA-35).
        $view = $this->ownerView($marina)[0];
        $this->assertSame(1, $view['quantity_requested']);
        $this->assertFalse(array_key_exists('quantity_available', $view));
    }

    public function testReceivePartialThenWantAgainStartsClean(): void
    {
        [$marina, $ana, , , $id] = $this->scenario(3);
        [$u1] = $this->unitsOf($id);
        $this->reserveUnit($u1, $ana, 'delivered');
        [$wishes, $units, $notes] = $this->services();
        $units->receive($marina, $id, 1);
        // Entregue é encerrado primeiro; o aviso não diz quem deu.
        $this->assertSame('received', $this->database->scalar('SELECT status FROM wish_units WHERE id = ?', [$u1]));
        $this->assertSame(1, (int) $this->database->scalar('SELECT quantity_received FROM wishes WHERE id = ?', [$id]));
        $this->assertContains('recebimento', (string) $this->database->scalar('SELECT title FROM notifications WHERE account_id = ?', [$ana]));
        $units->receive($marina, $id, 5);
        $this->assertSame('received', $this->database->scalar('SELECT status FROM wishes WHERE id = ?', [$id]));

        $again = $wishes->copy($marina, $id, $this->personalProfile($marina));
        $this->assertSame('draft', $this->database->scalar('SELECT status FROM wishes WHERE id = ?', [$again]));
        $this->assertSame(0, (int) $this->database->scalar('SELECT COUNT(*) FROM reservations r JOIN wish_units u ON u.id = r.wish_unit_id WHERE u.wish_id = ?', [$again]));
        $this->assertSame(0, (int) $this->database->scalar('SELECT COUNT(*) FROM wish_shares WHERE wish_id = ?', [$again]));
    }

    public function testEditNotifiesCommitmentAuthorsPrivatelyAndArchiveCloses(): void
    {
        [$marina, $ana, , $g, $id] = $this->scenario(1);
        [$u1] = $this->unitsOf($id);
        $this->reserveUnit($u1, $ana);
        [$wishes, $units, $notes] = $this->services();
        $before = $this->ownerView($marina);
        $wishes->save($marina, $id, ['title' => 'Taça de vinho', 'quantity' => 1, 'variant_color' => 'Transparente', 'groups' => [$g]]);
        $this->assertSame(1, $notes->unreadCount($ana));
        $this->assertSame(0, $notes->unreadCount($marina));
        $after = $this->ownerView($marina);
        $this->assertSame($before[0]['status'], $after[0]['status']);

        // Remover o último compartilhamento retira de circulação (PRD 7).
        $wishes->save($marina, $id, ['title' => 'Taça de vinho', 'quantity' => 1, 'variant_color' => 'Transparente', 'groups' => []]);
        $this->assertSame('archived', $this->database->scalar('SELECT status FROM wishes WHERE id = ?', [$id]));
        $this->assertSame('closed', $this->database->scalar('SELECT status FROM reservations WHERE wish_unit_id = ?', [$u1]));
    }

    public function testManagedProfileResponsibleCanManage(): void
    {
        $paula = $this->makeAccount('Paula');
        $theo = $this->database->insert("INSERT INTO profiles (kind, display_name) VALUES ('managed', 'Theo')");
        $this->database->run('INSERT INTO profile_managers (profile_id, account_id) VALUES (?, ?)', [$theo, $paula]);
        [$wishes] = $this->services();
        $id = $wishes->createDraft($paula, $theo, ['title' => 'Bicicleta aro 16']);
        $this->assertTrue($id > 0);
        $estranho = $this->makeAccount('Estranho');
        $this->assertThrows(\App\Core\HttpException::class, fn () => $wishes->createDraft($estranho, $theo, ['title' => 'X y']));
    }
}

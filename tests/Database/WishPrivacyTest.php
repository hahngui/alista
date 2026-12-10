<?php
declare(strict_types=1);

namespace Tests\Database;

use App\Policies\WishPolicy;
use App\Projections\WishProjection;
use App\Repositories\WishRepository;
use Tests\DatabaseTestCase;

/** PRD 3.1 e 3.2: a visão do destinatário não muda por causa de reserva. */
final class WishPrivacyTest extends DatabaseTestCase
{
    public function testOwnerViewIsIdenticalBeforeAndAfterReservation(): void
    {
        [$repo, $marina, $ana, $wishes] = $this->scenario();
        $profile = $this->personalProfile($marina);
        $before = array_map([WishProjection::class, 'forOwner'], $repo->listForOwner($profile));

        $this->reserveUnit($this->unitsOf($wishes[1])[0], $ana);
        $this->database->run("UPDATE reservations SET status = 'purchased'");

        $after = array_map([WishProjection::class, 'forOwner'], $repo->listForOwner($profile));
        $this->assertSame($before, $after);
    }

    public function testGiverSeesReducedAvailabilityWithoutIdentity(): void
    {
        [$repo, $marina, $ana, $wishes, $beto] = $this->scenario();
        $profile = $this->personalProfile($marina);
        $this->reserveUnit($this->unitsOf($wishes[1])[0], $ana);

        $forBeto = array_column(array_map([WishProjection::class, 'forGiver'], $repo->listForGiver($profile, $beto)), null, 'id');
        $this->assertSame('chosen', $forBeto[$wishes[1]]['state']);
        $this->assertSame('available', $forBeto[$wishes[0]]['state']);
        $this->assertSame(2, $forBeto[$wishes[0]]['quantity_available']);

        $forAna = array_column(array_map([WishProjection::class, 'forGiver'], $repo->listForGiver($profile, $ana)), null, 'id');
        $this->assertSame('mine', $forAna[$wishes[1]]['state']);
        // Ordem igual para todos e igual à do dono.
        $ownerOrder = array_values(array_filter(array_column($repo->listForOwner($profile), 'id'), static fn ($id) => isset($forAna[$id])));
        $this->assertSame(array_keys($forAna), $ownerOrder);
    }

    public function testAccessRules(): void
    {
        [$repo, $marina, $ana, $wishes, $beto, $estranho] = $this->scenario();
        $policy = new WishPolicy($this->database);
        $this->assertFalse($policy->canReserve($marina, $wishes[0]), 'Autorreserva');
        $this->assertTrue($policy->canReserve($ana, $wishes[0]));
        $this->assertFalse($policy->canViewAsGiver($estranho, $wishes[0]), 'Fora do grupo');
        $this->assertSame([], $repo->listForGiver($this->personalProfile($marina), $estranho));

        // Pendente não vê; desejo não compartilhado não aparece.
        $g2 = $this->makeGroup($marina);
        $this->database->run("INSERT INTO memberships (group_id, account_id, status) VALUES (?, ?, 'pending')", [$g2, $estranho]);
        $this->shareWish($wishes[2], $g2, $marina);
        $this->assertFalse($policy->canViewAsGiver($estranho, $wishes[2]));
        $this->assertFalse($policy->canViewAsGiver($ana, $wishes[2]), 'Compartilhado só com outro grupo');

        // Grupo encerrado revoga o acesso.
        $this->database->run("UPDATE family_groups SET status = 'closed'");
        $this->assertFalse($policy->canViewAsGiver($ana, $wishes[0]));
    }

    /** Marina tem 3 desejos; os dois primeiros compartilhados com o grupo de Ana e Beto. */
    private function scenario(): array
    {
        $repo = new WishRepository($this->database);
        $marina = $this->makeAccount('Marina');
        $ana = $this->makeAccount('Ana');
        $beto = $this->makeAccount('Beto');
        $estranho = $this->makeAccount('Estranho');
        $profile = $this->personalProfile($marina);
        $g = $this->makeGroup($marina, [$ana, $beto]);
        $wishes = [];
        foreach ([['Fone de ouvido', 2], ['Livro de receitas', 1], ['Caneca', 1]] as [$title, $qty]) {
            $wishes[] = $repo->create(['profile_id' => $profile, 'author_account_id' => $marina, 'title' => $title, 'status' => 'active', 'quantity_requested' => $qty]);
        }
        $this->shareWish($wishes[0], $g, $marina);
        $this->shareWish($wishes[1], $g, $marina);
        return [$repo, $marina, $ana, $wishes, $beto, $estranho];
    }
}

<?php
declare(strict_types=1);

namespace Tests\Unit;

use App\Projections\WishProjection;
use Tests\TestCase;

final class WishProjectionTest extends TestCase
{
    private function row(array $extra = []): array
    {
        return $extra + [
            'id' => 7, 'profile_id' => 3, 'type' => 'product', 'status' => 'active', 'title' => 'Fone de ouvido',
            'description' => null, 'category' => null, 'variant_size' => null, 'variant_color' => 'Preto',
            'variant_model' => null, 'alternatives' => 'unanswered', 'is_favorite' => 1, 'sort_position' => null,
            'quantity_requested' => 2, 'quantity_received' => 0, 'created_at' => '2026-12-01', 'content_updated_at' => '2026-12-02',
        ];
    }

    public function testOwnerNeverReceivesReservationData(): void
    {
        $out = WishProjection::forOwner($this->row([
            'units_open' => 0, 'units_mine' => 1, 'state' => 'chosen', 'author_account_id' => 99, 'reserved_by' => 'Ana',
        ]));
        foreach (['units_open', 'units_mine', 'state', 'quantity_available', 'quantity_mine', 'author_account_id', 'reserved_by'] as $k) {
            $this->assertFalse(array_key_exists($k, $out), "Campo vazou para o dono: $k");
        }
        $this->assertSame(2, $out['quantity_requested']);
        $this->assertSame('2026-12-02', $out['updated_at']);
    }

    public function testOwnerProjectionIsIdenticalWithOrWithoutReservations(): void
    {
        $this->assertSame(
            WishProjection::forOwner($this->row()),
            WishProjection::forOwner($this->row(['units_open' => 0, 'units_mine' => 0])),
        );
    }

    public function testGiverStates(): void
    {
        $this->assertSame('available', WishProjection::forGiver($this->row(['units_open' => 2, 'units_mine' => 0]))['state']);
        $this->assertSame('chosen', WishProjection::forGiver($this->row(['units_open' => 0, 'units_mine' => 0]))['state']);
        $this->assertSame('mine', WishProjection::forGiver($this->row(['units_open' => 1, 'units_mine' => 1]))['state']);
    }

    public function testGiverNeverReceivesIdentityOrRequestedTotals(): void
    {
        $out = WishProjection::forGiver($this->row(['units_open' => 1, 'units_mine' => 0, 'author_account_id' => 5]));
        foreach (['author_account_id', 'quantity_received', 'status', 'created_at', 'updated_at'] as $k) {
            $this->assertFalse(array_key_exists($k, $out), "Campo indevido para quem presenteia: $k");
        }
        $this->assertSame(1, $out['quantity_available']);
    }
}

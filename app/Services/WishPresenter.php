<?php
declare(strict_types=1);

namespace App\Services;

use App\Projections\WishProjection;
use App\Services\Import\Money;

/**
 * Monta props de WishCard a partir das projeções de privacidade.
 * Dono: nunca recebe available/stage/units. Familiar: só disponibilidade reduzida.
 */
final class WishPresenter
{
    private const array THUMB_BY_CATEGORY = ['Livros' => 'produto-livro', 'Cozinha' => 'produto-caneca', 'Eletrônicos' => 'produto-fone'];

    /** @param array<string,mixed> $row linha de WishRepository::searchForOwner */
    public static function ownerCard(array $row): array
    {
        $p = WishProjection::forOwner($row);
        $card = [
            'title' => $p['title'],
            'description' => self::subtitle($row),
            'href' => $p['status'] === 'draft' ? '/desejos/' . $p['id'] . '/editar' : '/desejos/' . $p['id'],
            'requested' => $p['quantity_requested'],
            'received' => $p['quantity_received'] ?: null,
            'favorite' => $p['is_favorite'],
            'id' => $p['id'],
            'favoriteAction' => $p['status'] === 'draft' ? null : '/desejos/' . $p['id'] . '/favorito',
            // U02: quem vê cada item (dado do próprio titular; nada de reserva).
            'audience' => match (true) {
                $p['status'] === 'draft' => 'Rascunho',
                !isset($row['share_count']) => null,
                (int) $row['share_count'] === 0 => 'Só você',
                (int) $row['share_count'] === 1 => 'Compartilhado com 1 grupo',
                default => 'Compartilhado com ' . (int) $row['share_count'] . ' grupos',
            },
        ];
        return $card + self::image($row);
    }

    /** @param array<string,mixed> $row linha de WishRepository::searchForGiver */
    public static function giverCard(array $row, ?string $reserveAction = null): array
    {
        $p = WishProjection::forGiver($row);
        $card = [
            'title' => $p['title'],
            'description' => self::subtitle($row),
            'href' => '/desejos/' . $p['id'],
            'id' => $p['id'],
            'role' => 'giver',
            'state' => match ($p['state']) { 'mine' => 'mine', 'chosen' => 'chosen', default => 'free' },
            'requested' => (int) $row['quantity_requested'] > 1 ? (int) $row['quantity_requested'] - (int) $row['quantity_received'] : null,
            'available' => $p['quantity_available'],
            'favorite' => $p['is_favorite'] ?: null,
            'units' => $p['quantity_mine'],
            // U07: etapa dos próprios compromissos (1 reservado, 2 comprado, 3 entregue); mista quando diferem.
            'stage' => [1 => 'reserved', 2 => 'bought', 3 => 'delivered'][(int) ($row['stage_mine_max'] ?? 1)] ?? 'reserved',
            'stageMixed' => isset($row['stage_mine_min'], $row['stage_mine_max']) && (int) $row['stage_mine_min'] !== (int) $row['stage_mine_max'],
        ];
        return $card + self::image($row);
    }

    public static function subtitle(array $row): string
    {
        $parts = [];
        $price = self::price($row);
        if ($price !== null) {
            $parts[] = $price;
        }
        $variant = implode(' · ', array_filter([$row['variant_model'] ?? null, $row['variant_color'] ?? null, $row['variant_size'] ?? null]));
        if ($variant !== '') {
            $parts[] = $variant;
        } elseif (!empty($row['category'])) {
            $parts[] = (string) $row['category'];
        }
        if (($row['type'] ?? 'product') !== 'product') {
            $parts[] = WishInput::TYPES[$row['type']] ?? '';
        }
        return implode(' · ', array_filter($parts));
    }

    /** Preço para exibição: valor manual do usuário, senão referência observada na loja. */
    public static function price(array $row): ?string
    {
        if (!empty($row['manual_price_cents'])) {
            return Money::format((int) $row['manual_price_cents'], (string) $row['manual_currency']);
        }
        if (isset($row['offer_price_cents']) && $row['offer_price_cents'] !== null && !empty($row['offer_currency'])) {
            $v = Money::format((int) $row['offer_price_cents'], (string) $row['offer_currency']);
            return match ($row['offer_price_kind'] ?? 'exact') {
                'from', 'range' => 'A partir de ' . $v,
                'to_check' => 'Preço a conferir',
                default => $v,
            };
        }
        return null;
    }

    /** @return array{image?:string,thumb?:string} */
    public static function image(array $row): array
    {
        if (!empty($row['main_media_id'])) {
            return ['image' => '/midia/' . (int) $row['main_media_id']];
        }
        return ['thumb' => self::THUMB_BY_CATEGORY[$row['category'] ?? ''] ?? 'produto-presente'];
    }

    public static function offerLabel(array $o): string
    {
        $price = Money::format($o['price_cents'] !== null ? (int) $o['price_cents'] : null, $o['currency']);
        $label = match ($o['price_kind']) {
            'from' => 'A partir de ' . $price,
            'range' => $price . ' a ' . Money::format($o['price_max_cents'] !== null ? (int) $o['price_max_cents'] : null, $o['currency']),
            'to_check' => 'Preço a conferir',
            'unknown' => 'Sem preço informado',
            default => $price,
        };
        $cond = match ($o['price_condition']) {
            'pix' => ' no Pix', 'coupon' => ' com cupom', 'subscription' => ' na assinatura', default => '',
        };
        return $label . $cond;
    }

    public static function availabilityLabel(string $a): ?string
    {
        return match ($a) {
            'in_stock' => 'Disponível na loja',
            'out_of_stock' => 'Indisponível na loja',
            'preorder' => 'Pré-venda',
            default => null,
        };
    }

    public static function observedLabel(?string $utc, string $tz = 'America/Sao_Paulo'): ?string
    {
        if ($utc === null) {
            return null;
        }
        $d = new \DateTimeImmutable($utc, new \DateTimeZone('UTC'));
        return 'Consultado em ' . $d->setTimezone(new \DateTimeZone($tz))->format('d/m/Y \à\s H:i');
    }
}

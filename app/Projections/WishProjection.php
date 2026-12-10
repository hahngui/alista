<?php
declare(strict_types=1);

namespace App\Projections;

/**
 * Projeções de privacidade do desejo (PRD 3.1, 3.2, 19.2).
 *
 * Esta é a única saída de dados de desejo para telas, API, notificações e exportação.
 * Funciona por lista branca: um campo novo só sai se for incluído aqui de propósito.
 *  - forOwner: titular (ou responsável olhando como dono) não recebe nenhum dado de reserva,
 *    nem contagem, nem data que mude por causa de reserva.
 *  - forGiver: familiar autorizado recebe quantidade disponível e estado reduzido,
 *    nunca a identidade de quem reservou.
 */
final class WishProjection
{
    /** Campos de conteúdo que qualquer leitor autorizado pode ver. */
    private const array CONTENT = [
        'id', 'profile_id', 'type', 'title', 'description', 'category',
        'variant_size', 'variant_color', 'variant_model', 'alternatives', 'is_favorite',
    ];

    /** @param array<string,mixed> $row @return array<string,mixed> */
    public static function forOwner(array $row): array
    {
        $out = self::pick($row, self::CONTENT);
        $out['status'] = (string) $row['status'];
        $out['quantity_requested'] = (int) $row['quantity_requested'];
        $out['quantity_received'] = (int) $row['quantity_received'];
        $out['sort_position'] = isset($row['sort_position']) ? (int) $row['sort_position'] : null;
        $out['created_at'] = $row['created_at'] ?? null;
        $out['updated_at'] = $row['content_updated_at'] ?? null;
        $out['is_favorite'] = (bool) ($row['is_favorite'] ?? false);
        return $out;
    }

    /**
     * @param array<string,mixed> $row deve trazer units_open (unidades ativas sem compromisso)
     *                                 e units_mine (compromissos ativos do próprio leitor)
     * @return array<string,mixed>
     */
    public static function forGiver(array $row): array
    {
        $out = self::pick($row, self::CONTENT);
        $out['is_favorite'] = (bool) ($row['is_favorite'] ?? false);
        $open = max(0, (int) ($row['units_open'] ?? 0));
        $mine = max(0, (int) ($row['units_mine'] ?? 0));
        $out['quantity_available'] = $open;
        $out['quantity_mine'] = $mine;
        $out['state'] = match (true) {
            $mine > 0  => 'mine',
            $open > 0  => 'available',
            default    => 'chosen',
        };
        return $out;
    }

    /** @param array<string,mixed> $row @param list<string> $keys @return array<string,mixed> */
    private static function pick(array $row, array $keys): array
    {
        $out = [];
        foreach ($keys as $k) {
            $out[$k] = $row[$k] ?? null;
        }
        return $out;
    }
}

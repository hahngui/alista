<?php
declare(strict_types=1);

namespace App\Services\Import;

/**
 * Leitura conservadora de condições de preço no texto da página (PRD 5.4, CA-15):
 * parcelas nunca viram preço total; Pix, cupom e assinatura são rotulados à parte.
 * Só marca e rotula; não inventa preço que não esteja no texto.
 */
final class PriceText
{
    private const string MONEY = '(R\$|US\$|€|£)\s?(\d{1,3}(?:[.\s]\d{3})*(?:,\d{2})?|\d+(?:,\d{2})?)';

    public static function annotate(array $c, string $text): array
    {
        $c['price_alternatives'] ??= [];
        $price = $c['price'];
        $text = mb_substr($text, 0, 12000);

        // Parcelas: "10x de R$ 39,90", "em até 12x R$ 99,00 sem juros"
        if (preg_match_all('/(\d{1,2})\s?x\s?(?:de\s)?' . self::MONEY . '(\s?sem juros|\s?com juros)?/iu', $text, $m, PREG_SET_ORDER)) {
            foreach ($m as $hit) {
                $cur = Money::currencyFromText($hit[2]);
                $cents = Money::toCents($hit[3], $cur);
                $label = trim(preg_replace('/\s+/', ' ', $hit[0]) ?? $hit[0]);
                $price['installments'] ??= mb_substr($label, 0, 80);
                if ($cents !== null && $price['cents'] !== null && $cents === $price['cents'] && (int) $hit[1] > 1) {
                    // O valor "encontrado" é a parcela, não o total.
                    $price['kind'] = 'to_check';
                    $c['evidence']['price'] = ['html', $label];
                }
            }
        }
        // Pix / boleto à vista com valor próprio.
        if (preg_match_all('/' . self::MONEY . '\s?(?:à vista\s)?(?:no|via|pagando com|com)\s(pix|boleto)/iu', $text, $m, PREG_SET_ORDER)) {
            foreach ($m as $hit) {
                $cur = Money::currencyFromText($hit[1]);
                $cents = Money::toCents($hit[2], $cur);
                if ($cents !== null && $cents !== $price['cents']) {
                    $c['price_alternatives'][] = ['label' => ucfirst(mb_strtolower($hit[3])), 'condition' => mb_strtolower($hit[3]) === 'pix' ? 'pix' : 'other', 'cents' => $cents, 'currency' => $cur];
                }
            }
        }
        if (preg_match('/\b(assinatura|assinante|clube)\b[^\n]{0,40}' . self::MONEY . '/iu', $text, $hit)) {
            $cur = Money::currencyFromText($hit[2]);
            $c['price_alternatives'][] = ['label' => 'Assinatura', 'condition' => 'subscription', 'cents' => Money::toCents($hit[3], $cur), 'currency' => $cur];
        }
        if (preg_match('/\bcupom\b[^\n]{0,60}' . self::MONEY . '/iu', $text, $hit)) {
            $cur = Money::currencyFromText($hit[1]);
            $c['price_alternatives'][] = ['label' => 'Com cupom', 'condition' => 'coupon', 'cents' => Money::toCents($hit[2], $cur), 'currency' => $cur];
        }
        if ($price['cents'] === null && $price['kind'] === 'unknown' && preg_match('/\ba partir de\s' . self::MONEY . '/iu', $text, $hit)) {
            $cur = Money::currencyFromText($hit[1]);
            $price = ['cents' => Money::toCents($hit[2], $cur), 'currency' => $cur, 'kind' => 'from'] + $price;
            $c['evidence']['price'] = ['html', $hit[0]];
        }
        $c['price_alternatives'] = array_slice($c['price_alternatives'], 0, 4);
        $c['price'] = $price;
        return $c;
    }
}

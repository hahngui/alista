<?php
declare(strict_types=1);

namespace App\Services\Import;

/**
 * Valores em centavos (inteiros) e moeda ISO 4217 preservada (PRD 5.4).
 * Nunca converte moeda; "sem preço" é null, nunca zero.
 */
final class Money
{
    /** Símbolos comuns para moeda, só quando inequívocos. */
    private const array SYMBOLS = ['R$' => 'BRL', 'US$' => 'USD', 'U$' => 'USD', '€' => 'EUR', '£' => 'GBP', 'C$' => 'CAD', 'A$' => 'AUD', '¥' => 'JPY'];

    /** Moedas sem casas decimais. */
    private const array ZERO_DECIMAL = ['JPY', 'CLP', 'KRW', 'PYG', 'VND'];

    /**
     * Converte um texto de preço em centavos. Aceita "1.299,90", "1,299.90", "1299.9", 1299.9.
     * Devolve null quando não há número utilizável.
     */
    public static function toCents(string|int|float|null $value, ?string $currency = null): ?int
    {
        if ($value === null || $value === '') {
            return null;
        }
        $factor = in_array($currency, self::ZERO_DECIMAL, true) ? 1 : 100;
        if (is_int($value) || is_float($value)) {
            return $value < 0 ? null : (int) round($value * $factor);
        }
        $s = preg_replace('/[^\d.,]/u', '', $value) ?? '';
        if ($s === '' || !preg_match('/\d/', $s)) {
            return null;
        }
        $lastComma = strrpos($s, ',');
        $lastDot = strrpos($s, '.');
        if ($lastComma !== false && $lastDot !== false) {
            $decimalSep = $lastComma > $lastDot ? ',' : '.';
        } elseif ($lastComma !== false) {
            // "1,299" (milhar) x "39,90" (decimal): 3 dígitos depois da vírgula única = milhar.
            $decimalSep = (strlen($s) - $lastComma - 1 === 3 && substr_count($s, ',') === 1 && $factor === 100 && $currency !== 'BRL') ? null : ',';
            if (substr_count($s, ',') > 1) {
                $decimalSep = null;
            }
        } elseif ($lastDot !== false) {
            $decimalSep = (strlen($s) - $lastDot - 1 === 3 && $currency === 'BRL') || substr_count($s, '.') > 1 ? null : '.';
        } else {
            $decimalSep = null;
        }
        if ($decimalSep === null) {
            $num = str_replace([',', '.'], '', $s);
        } else {
            $thousand = $decimalSep === ',' ? '.' : ',';
            $num = str_replace([$thousand], '', $s);
            $num = str_replace($decimalSep, '.', $num);
        }
        if (!is_numeric($num)) {
            return null;
        }
        return (int) round(((float) $num) * $factor);
    }

    public static function currencyFromText(string $text): ?string
    {
        foreach (self::SYMBOLS as $sym => $code) {
            if (str_contains($text, $sym)) {
                return $code;
            }
        }
        if (preg_match('/\b(BRL|USD|EUR|GBP|ARS|CLP|MXN|CAD|AUD|JPY)\b/', $text, $m)) {
            return $m[1];
        }
        return null;
    }

    public static function normalizeCurrency(?string $c): ?string
    {
        $c = strtoupper(trim((string) $c));
        if (isset(self::SYMBOLS[$c])) {
            return self::SYMBOLS[$c];
        }
        return preg_match('/^[A-Z]{3}$/', $c) ? $c : null;
    }

    /** Formata na moeda de origem, sem converter. */
    public static function format(?int $cents, ?string $currency): string
    {
        if ($cents === null || $currency === null) {
            return 'Sem preço';
        }
        $zero = in_array($currency, self::ZERO_DECIMAL, true);
        $value = $zero ? (float) $cents : $cents / 100;
        $num = number_format($value, $zero ? 0 : 2, ',', '.');
        return match ($currency) {
            'BRL' => 'R$ ' . $num,
            'USD' => 'US$ ' . $num,
            'EUR' => '€ ' . $num,
            'GBP' => '£ ' . $num,
            default => $currency . ' ' . $num,
        };
    }
}

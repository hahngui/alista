<?php
declare(strict_types=1);

namespace App\Services;

use App\Services\Import\Money;

/**
 * Validação e normalização dos campos de um desejo (PRD 7 e 7.1).
 * Rascunho exige só título e tipo; publicar valida tudo.
 */
final class WishInput
{
    public const array TYPES = [
        'product' => 'Produto específico',
        'idea' => 'Ideia aberta',
        'experience' => 'Experiência',
        'goal' => 'Contribuição para um objetivo',
    ];

    public const array CATEGORIES = [
        'Casa', 'Cozinha', 'Livros', 'Moda', 'Beleza e cuidado', 'Eletrônicos', 'Esporte', 'Brinquedos', 'Jogos',
        'Música', 'Viagem', 'Experiências', 'Papelaria', 'Jardim', 'Pets', 'Bebê', 'Outros',
    ];

    public const array ALTERNATIVES = [
        'unanswered' => 'Sem resposta',
        'exact' => 'Quero este modelo',
        'similar' => 'Aceito algo parecido',
    ];

    public const int MAX_TITLE = 120;
    public const int MAX_DESCRIPTION = 1500;

    /**
     * Texto digitado no campo único do novo desejo (U04): a primeira linha vira o nome e as seguintes, os detalhes.
     * Nome longo não é cortado em silêncio: o excedente vai para o começo dos detalhes. Se não couber nos limites,
     * devolve erro para a tela mostrar com o original editável.
     * @return array{title:string, description:string, moved:bool, error:?string}
     */
    public static function splitTyped(string $text): array
    {
        $text = self::multiline($text);
        $lines = $text === '' ? [] : explode("\n", $text);
        $first = self::text(array_shift($lines) ?? '');
        $rest = trim(implode("\n", $lines));
        $moved = false;
        if (mb_strlen($first) > self::MAX_TITLE) {
            $cut = mb_substr($first, 0, self::MAX_TITLE);
            $space = mb_strrpos($cut, ' ');
            if ($space !== false && $space > 40) {
                $cut = mb_substr($cut, 0, $space);
            }
            $rest = trim(mb_substr($first, mb_strlen($cut)) . ($rest !== '' ? "\n" . $rest : ''));
            $first = rtrim($cut);
            $moved = true;
        }
        $error = mb_strlen($rest) > self::MAX_DESCRIPTION
            ? 'O texto ficou maior que o limite: até ' . self::MAX_TITLE . ' letras no nome e ' . number_format(self::MAX_DESCRIPTION, 0, ',', '.') . ' nos detalhes. Encurte um pouco para continuar.'
            : null;
        return ['title' => $first, 'description' => $rest, 'moved' => $moved, 'error' => $error];
    }

    /** Campos de conteúdo que contam como edição do usuário (o enriquecimento tardio respeita). */
    public const array CONTENT_FIELDS = ['title', 'description', 'category', 'variant_size', 'variant_color', 'variant_model', 'variant_sku', 'manual_price_cents', 'type', 'alternatives'];

    /**
     * @param array<string,mixed> $in
     * @return array{0:array<string,mixed>,1:array<string,string>} [dados limpos, erros por campo]
     */
    public static function validate(array $in, int $maxQuantity = 99): array
    {
        $errors = [];
        $out = [];

        $title = self::text($in['title'] ?? '');
        $len = mb_strlen($title);
        if ($len < 2) {
            $errors['title'] = 'Dê um nome ao desejo, com pelo menos 2 letras.';
        } elseif ($len > 120) {
            $errors['title'] = 'Use até 120 caracteres no nome.';
        }
        $out['title'] = $title;

        $type = (string) ($in['type'] ?? 'product');
        if (!isset(self::TYPES[$type])) {
            $errors['type'] = 'Escolha o tipo de desejo.';
            $type = 'product';
        }
        $out['type'] = $type;

        $desc = self::multiline($in['description'] ?? '');
        if (mb_strlen($desc) > 1500) {
            $errors['description'] = 'Use até 1.500 caracteres na descrição.';
        }
        $out['description'] = $desc === '' ? null : $desc;

        $cat = trim((string) ($in['category'] ?? ''));
        if ($cat !== '' && !in_array($cat, self::CATEGORIES, true)) {
            $cat = '';
        }
        $out['category'] = $cat === '' ? null : $cat;

        $qty = filter_var($in['quantity'] ?? 1, FILTER_VALIDATE_INT);
        if ($qty === false || $qty < 1 || $qty > $maxQuantity) {
            $errors['quantity'] = "Escolha de 1 a $maxQuantity unidades.";
            $qty = 1;
        }
        $out['quantity'] = $qty;

        foreach (['variant_size' => 'tamanho', 'variant_color' => 'cor', 'variant_model' => 'modelo', 'variant_sku' => 'código'] as $f => $label) {
            $v = self::text($in[$f] ?? '');
            if (mb_strlen($v) > 120) {
                $errors[$f] = "Use até 120 caracteres em $label.";
            }
            $out[$f] = $v === '' ? null : $v;
        }

        $alt = (string) ($in['alternatives'] ?? 'unanswered');
        $out['alternatives'] = isset(self::ALTERNATIVES[$alt]) ? $alt : 'unanswered';

        $out['is_favorite'] = !empty($in['is_favorite']) ? 1 : 0;

        $price = trim((string) ($in['manual_price'] ?? ''));
        $currency = Money::normalizeCurrency((string) ($in['manual_currency'] ?? 'BRL')) ?? 'BRL';
        if ($price === '') {
            $out['manual_price_cents'] = null;
            $out['manual_currency'] = null;
        } else {
            // "300" são trezentos reais, não três: o campo não tem máscara de centavos.
            $cents = Money::toCents($price, $currency);
            if ($cents === null || $cents <= 0) {
                $errors['manual_price'] = 'Digite um valor como R$ 149,90, ou deixe em branco.';
                $out['manual_price_cents'] = null;
                $out['manual_currency'] = null;
            } else {
                $out['manual_price_cents'] = $cents;
                $out['manual_currency'] = $currency;
            }
        }

        $url = self::completeUrl(trim((string) ($in['source_url'] ?? '')));
        if ($url !== '' && (!preg_match('#^https?://#i', $url) || filter_var($url, FILTER_VALIDATE_URL) === false || strlen($url) > 2048)) {
            $errors['source_url'] = 'Esse link não parece completo. Copie o endereço da página da loja e cole aqui.';
            $url = '';
        }
        $out['source_url'] = $url === '' ? null : $url;

        $groups = $in['groups'] ?? [];
        $out['groups'] = array_values(array_unique(array_filter(array_map('intval', is_array($groups) ? $groups : []), static fn ($g) => $g > 0)));

        return [$out, $errors];
    }

    /** Uma linha de texto simples: sem tags, sem controles, espaços normalizados. */
    public static function text(mixed $v): string
    {
        $s = is_scalar($v) ? (string) $v : '';
        $s = preg_replace('/[\x00-\x1F\x7F]/u', ' ', $s) ?? '';
        return trim(preg_replace('/\s+/u', ' ', strip_tags($s)) ?? '');
    }

    /** Texto simples com quebras de linha preservadas. */
    public static function multiline(mixed $v): string
    {
        $s = is_scalar($v) ? (string) $v : '';
        $s = str_replace(["\r\n", "\r"], "\n", $s);
        $s = preg_replace('/[\x00-\x09\x0B-\x1F\x7F]/u', ' ', $s) ?? '';
        $s = strip_tags($s);
        $s = preg_replace("/\n{3,}/", "\n\n", $s) ?? $s;
        return trim($s);
    }

    /** Endereço escrito sem "https://" ("www.loja.com.br/x", "loja.com.br/x"), como muita gente digita ou copia. */
    private const string BARE_URL = '~(?<![\w@/.:=?&%#+-])(?:www\.[a-z0-9-]+(?:\.[a-z0-9-]+)+(?:/[^\s<>"\']*)?|[a-z0-9-]+(?:\.[a-z0-9-]+)*\.(?:com|net|org|br|shop|store|app|co|me|ly|io|eu|to)/[^\s<>"\']+)~iu';

    /**
     * Prepara um texto colado para achar links: completa endereços sem "https://" e codifica acentos no endereço
     * (senão o link com "ã" ou "é" virava o nome do desejo).
     */
    public static function completeLinks(string $text): string
    {
        $text = preg_replace(self::BARE_URL, 'https://$0', $text) ?? $text;
        return preg_replace_callback('~https?://[^\s<>"\']+~iu', static function (array $m): string {
            [$scheme, $rest] = explode('://', $m[0], 2);
            $cut = strcspn($rest, '/?#');
            $path = preg_replace_callback('/[^\x00-\x7F…]+/u', static fn (array $x): string => rawurlencode($x[0]), substr($rest, $cut)) ?? substr($rest, $cut);
            return $scheme . '://' . substr($rest, 0, $cut) . $path;
        }, $text) ?? $text;
    }

    /** Um link digitado sozinho num campo: completa o "https://" que faltou. */
    public static function completeUrl(string $url): string
    {
        if ($url !== '' && !preg_match('#^[a-z][a-z0-9+.-]*:#i', $url) && preg_match('#^[^\s/@]+\.[a-z]{2,}(?:[/?].*)?$#iu', $url)) {
            $url = 'https://' . $url;
        }
        return self::completeLinks($url);
    }

    public static function urlHash(?string $url): ?string
    {
        if ($url === null || $url === '') {
            return null;
        }
        return hash('sha256', self::canonicalUrl($url), true);
    }

    /**
     * URL comparável: sem fragmento, sem parâmetros de rastreamento, host minúsculo.
     * Preserva parâmetros que identificam produto ou variação (PRD 5.2).
     */
    public static function canonicalUrl(string $url): string
    {
        $p = parse_url(trim($url));
        if ($p === false || !isset($p['host'])) {
            return trim($url);
        }
        $q = [];
        parse_str($p['query'] ?? '', $q);
        foreach (array_keys($q) as $k) {
            $lk = strtolower((string) $k);
            if (str_starts_with($lk, 'utm_') || in_array($lk, ['gclid', 'fbclid', 'msclkid', 'ref', 'ref_', 'tag', 'affiliate', 'aff', 'srsltid', 'mc_cid', 'mc_eid', 'spm', 'source', 'cmp', '_ga'], true)) {
                unset($q[$k]);
            }
        }
        ksort($q);
        $host = strtolower(preg_replace('/^www\./', '', $p['host']) ?? $p['host']);
        $path = rtrim($p['path'] ?? '/', '/') ?: '/';
        return strtolower($p['scheme'] ?? 'https') . '://' . $host . $path . ($q ? '?' . http_build_query($q) : '');
    }
}

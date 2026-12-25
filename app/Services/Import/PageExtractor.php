<?php
declare(strict_types=1);

namespace App\Services\Import;

use DOMDocument;
use DOMXPath;

/**
 * Extração determinística de uma página (PRD 5.2): JSON-LD Product/Offer, microdata,
 * Open Graph, metadados e título. Não executa JavaScript; o HTML recebido nunca vai
 * para a interface, só textos curtos extraídos e escapados na renderização.
 *
 * Saída: ['candidates' => list<candidate>, 'page' => [...], 'text' => texto legível curto,
 *         'blocked' => bool, 'method' => string]
 * candidate: title, description, images[], brand, sku, color, size, model, category, url,
 *            merchant, seller, price{cents,currency,kind,condition,list_cents,max_cents,installments},
 *            availability, evidence[campo => [método, trecho]]
 */
final class PageExtractor
{
    private const int TEXT_LIMIT = 12000;

    public function extract(string $html, string $url): array
    {
        $html = self::toUtf8($html);
        $doc = new DOMDocument();
        $prev = libxml_use_internal_errors(true);
        $doc->loadHTML('<?xml encoding="UTF-8">' . $html, LIBXML_NONET | LIBXML_NOERROR | LIBXML_NOWARNING | LIBXML_COMPACT);
        libxml_clear_errors();
        libxml_use_internal_errors($prev);
        $xp = new DOMXPath($doc);

        $meta = $this->meta($xp);
        $title = self::clean($xp->evaluate('string(//title)'));
        $canonical = (string) $xp->evaluate('string(//link[@rel="canonical"]/@href)');
        $page = [
            'title' => $title,
            'site_name' => $meta['og:site_name'] ?? null,
            'canonical' => $canonical !== '' ? \App\Services\Http\SafeHttpClient::absolute($url, $canonical) : null,
            'url' => $url,
        ];

        $candidates = [];
        $method = 'none';
        foreach ($this->jsonLd($xp) as $node) {
            foreach ($this->productsFrom($node) as $p) {
                $candidates[] = $this->fromJsonLd($p, $url);
            }
        }
        if ($candidates !== []) {
            $method = 'jsonld';
        } elseif (($micro = $this->microdata($xp, $url)) !== null) {
            $candidates[] = $micro;
            $method = 'microdata';
        }

        $og = $this->fromOpenGraph($meta, $title, $url);
        if ($candidates === []) {
            if ($og['title'] !== null) {
                $candidates[] = $og;
                $method = isset($meta['og:title']) ? 'opengraph' : 'meta';
            }
        } else {
            // Completa lacunas do primeiro candidato com OG, sem substituir dados estruturados.
            foreach (['description', 'title'] as $f) {
                if (empty($candidates[0][$f]) && !empty($og[$f])) {
                    $candidates[0][$f] = $og[$f];
                    $candidates[0]['evidence'][$f] = $og['evidence'][$f] ?? ['opengraph', null];
                }
            }
            if ($candidates[0]['images'] === [] && $og['images'] !== []) {
                $candidates[0]['images'] = $og['images'];
                $candidates[0]['evidence']['images'] = ['opengraph', null];
            }
            if ($candidates[0]['price']['cents'] === null && $og['price']['cents'] !== null && count($candidates) === 1) {
                $candidates[0]['price'] = $og['price'];
                $candidates[0]['evidence']['price'] = $og['evidence']['price'];
            }
        }

        $merchant = $page['site_name'] ?: self::merchantFromHost($url);
        foreach ($candidates as &$c) {
            $c['merchant'] ??= $merchant;
            $c['url'] = $c['url'] ?: ($page['canonical'] ?? $url);
            $c['images'] = array_values(array_unique(array_slice($c['images'], 0, 6)));
        }
        unset($c);
        $candidates = self::dedupe($candidates);

        $text = $this->readableText($xp);
        $blocked = self::looksBlocked($title, $text);
        // Página de verificação ("Attention Required!", "Just a moment..."): o título dela não é nome de produto.
        if ($blocked && ($method === 'meta' || self::looksBlocked($candidates[0]['title'] ?? null, ''))) {
            $candidates = [];
            $method = 'none';
        }
        foreach ($candidates as &$c) {
            $c = PriceText::annotate($c, $text);
        }
        unset($c);
        return [
            'candidates' => array_slice($candidates, 0, 12),
            'page' => $page,
            'text' => $text,
            'blocked' => $blocked,
            'method' => $method,
        ];
    }

    /* ------------------------------------------------------------ JSON-LD */

    /** @return list<array> */
    private function jsonLd(DOMXPath $xp): array
    {
        $out = [];
        foreach ($xp->query('//script[@type="application/ld+json"]') as $s) {
            $raw = trim($s->textContent);
            $data = json_decode($raw, true);
            if (!is_array($data)) {
                $data = json_decode(preg_replace('/[\x00-\x1f]/', ' ', $raw) ?? '', true);
            }
            if (is_array($data)) {
                $out[] = $data;
            }
        }
        return $out;
    }

    /** @return list<array> Produtos (e variantes de ProductGroup) encontrados em qualquer nível. */
    private function productsFrom(array $node, int $depth = 0): array
    {
        if ($depth > 6) {
            return [];
        }
        if (array_is_list($node)) {
            $out = [];
            foreach ($node as $n) {
                if (is_array($n)) {
                    array_push($out, ...$this->productsFrom($n, $depth + 1));
                }
            }
            return $out;
        }
        $types = array_map('strval', (array) ($node['@type'] ?? []));
        if (in_array('ProductGroup', $types, true) && !empty($node['hasVariant'])) {
            $variants = [];
            foreach ((array) $node['hasVariant'] as $v) {
                if (is_array($v)) {
                    $variants[] = $v + array_intersect_key($node, array_flip(['brand', 'description', 'image', 'category']));
                }
            }
            if ($variants !== []) {
                return $variants;
            }
        }
        if (in_array('Product', $types, true) || in_array('ProductModel', $types, true) || in_array('IndividualProduct', $types, true)) {
            return [$node];
        }
        $out = [];
        foreach (['@graph', 'mainEntity', 'itemListElement', 'item'] as $k) {
            if (isset($node[$k]) && is_array($node[$k])) {
                array_push($out, ...$this->productsFrom($node[$k], $depth + 1));
            }
        }
        return $out;
    }

    private function fromJsonLd(array $p, string $url): array
    {
        $ev = [];
        $c = self::blank();
        $c['title'] = self::clean(self::str($p['name'] ?? null), 120);
        $ev['title'] = ['jsonld', $c['title']];
        $c['description'] = self::clean(self::str($p['description'] ?? null), 600);
        if ($c['description']) {
            $ev['description'] = ['jsonld', mb_substr($c['description'], 0, 120)];
        }
        $c['images'] = array_map(static fn ($u) => \App\Services\Http\SafeHttpClient::absolute($url, $u), self::images($p['image'] ?? null));
        if ($c['images']) {
            $ev['images'] = ['jsonld', null];
        }
        $brand = $p['brand'] ?? null;
        $c['brand'] = self::clean(is_array($brand) ? self::str($brand['name'] ?? null) : self::str($brand), 80);
        $c['sku'] = self::clean(self::str($p['sku'] ?? $p['mpn'] ?? $p['gtin13'] ?? $p['gtin'] ?? null), 120);
        $c['color'] = self::clean(self::str($p['color'] ?? null), 120);
        $c['size'] = self::clean(self::str(is_array($p['size'] ?? null) ? ($p['size']['name'] ?? null) : ($p['size'] ?? null)), 120);
        $c['model'] = self::clean(self::str($p['model'] ?? null), 120);
        $c['category'] = self::clean(self::str($p['category'] ?? null), 60);
        foreach (['sku', 'color', 'size', 'model', 'brand'] as $f) {
            if ($c[$f]) {
                $ev[$f] = ['jsonld', $c[$f]];
            }
        }
        $c['url'] = isset($p['url']) && is_string($p['url']) ? \App\Services\Http\SafeHttpClient::absolute($url, $p['url']) : null;

        $offers = $p['offers'] ?? null;
        if (is_array($offers)) {
            [$price, $availability, $seller, $priceEv] = $this->offer($offers);
            $c['price'] = $price;
            $c['availability'] = $availability;
            $c['seller'] = $seller;
            if ($price['cents'] !== null) {
                $ev['price'] = ['jsonld', $priceEv];
            }
            if ($availability !== 'unknown') {
                $ev['availability'] = ['jsonld', $availability];
            }
        }
        $c['evidence'] = $ev;
        return $c;
    }

    /** @return array{0:array,1:string,2:?string,3:?string} */
    private function offer(array $offers): array
    {
        $price = self::blankPrice();
        $list = array_is_list($offers) ? $offers : [$offers];
        $list = array_values(array_filter($list, 'is_array'));
        if ($list === []) {
            return [$price, 'unknown', null, null];
        }
        $first = $list[0];
        $type = (string) (is_array($first['@type'] ?? null) ? ($first['@type'][0] ?? '') : ($first['@type'] ?? ''));
        $currency = Money::normalizeCurrency(self::str($first['priceCurrency'] ?? ($first['priceSpecification']['priceCurrency'] ?? null)));
        $seller = is_array($first['seller'] ?? null) ? self::clean(self::str($first['seller']['name'] ?? null), 120) : null;
        $availability = self::availability(self::str($first['availability'] ?? null));

        if ($type === 'AggregateOffer' || count($list) > 1) {
            $lows = [];
            $highs = [];
            foreach ($list as $o) {
                $cur = Money::normalizeCurrency(self::str($o['priceCurrency'] ?? null)) ?? $currency;
                if ($cur !== $currency) {
                    // Moedas diferentes: não comparar (PRD 5.4).
                    $price['kind'] = 'to_check';
                    return [$price, $availability, $seller, null];
                }
                $low = Money::toCents(self::num($o['lowPrice'] ?? $o['price'] ?? null), $currency);
                $high = Money::toCents(self::num($o['highPrice'] ?? $o['price'] ?? null), $currency);
                if ($low !== null) { $lows[] = $low; }
                if ($high !== null) { $highs[] = $high; }
            }
            if ($lows !== []) {
                $min = min($lows);
                $max = $highs !== [] ? max($highs) : $min;
                $price['cents'] = $min;
                $price['currency'] = $currency;
                $price['kind'] = $min === $max && count($list) === 1 && $type !== 'AggregateOffer' ? 'exact' : ($min === $max ? 'from' : 'range');
                $price['max_cents'] = $max !== $min ? $max : null;
            }
            return [$price, $availability, $seller, $lows ? (string) min($lows) : null];
        }

        $raw = $first['price'] ?? ($first['priceSpecification']['price'] ?? null);
        if (is_array($first['priceSpecification'] ?? null) && array_is_list($first['priceSpecification'])) {
            // Várias especificações: preço cheio x Pix x parcelas.
            foreach ($first['priceSpecification'] as $spec) {
                if (!is_array($spec)) { continue; }
                $ptype = self::str($spec['priceType'] ?? null) ?? '';
                if (str_contains($ptype, 'ListPrice') || str_contains($ptype, 'StrikethroughPrice')) {
                    $price['list_cents'] = Money::toCents(self::num($spec['price'] ?? null), $currency);
                } elseif ($raw === null) {
                    $raw = $spec['price'] ?? null;
                }
            }
        }
        $cents = Money::toCents(self::num($raw), $currency);
        if ($cents !== null && $cents > 0 && $currency !== null) {
            $price['cents'] = $cents;
            $price['currency'] = $currency;
            $price['kind'] = 'exact';
        } elseif ($cents !== null && $currency === null) {
            $price['cents'] = $cents;
            $price['kind'] = 'to_check';
        }
        return [$price, $availability, $seller, is_scalar($raw) ? (string) $raw : null];
    }

    /* ------------------------------------------------------------ microdata e OG */

    private function microdata(DOMXPath $xp, string $url): ?array
    {
        $scope = $xp->query('//*[@itemtype and contains(@itemtype, "schema.org/Product")]')->item(0);
        if ($scope === null) {
            return null;
        }
        $prop = static function (string $name) use ($xp, $scope): ?string {
            $n = $xp->query('.//*[@itemprop="' . $name . '"]', $scope)->item(0);
            if ($n === null) { return null; }
            foreach (['content', 'src', 'href'] as $a) {
                if ($n instanceof \DOMElement && $n->hasAttribute($a)) { return $n->getAttribute($a); }
            }
            return $n->textContent;
        };
        $c = self::blank();
        $c['title'] = self::clean($prop('name'), 120);
        if ($c['title'] === null) {
            return null;
        }
        $c['description'] = self::clean($prop('description'), 600);
        $img = $prop('image');
        $c['images'] = $img ? [\App\Services\Http\SafeHttpClient::absolute($url, $img)] : [];
        $c['sku'] = self::clean($prop('sku'), 120);
        $currency = Money::normalizeCurrency($prop('priceCurrency'));
        $cents = Money::toCents($prop('price'), $currency);
        if ($cents !== null && $currency !== null) {
            $c['price'] = ['cents' => $cents, 'currency' => $currency, 'kind' => 'exact'] + self::blankPrice();
        }
        $c['availability'] = self::availability($prop('availability'));
        $c['evidence'] = ['title' => ['microdata', $c['title']]] + ($cents !== null ? ['price' => ['microdata', $prop('price')]] : []);
        return $c;
    }

    /** @return array<string,string> */
    private function meta(DOMXPath $xp): array
    {
        $out = [];
        foreach ($xp->query('//meta[@content]') as $m) {
            /** @var \DOMElement $m */
            $key = strtolower($m->getAttribute('property') ?: $m->getAttribute('name') ?: $m->getAttribute('itemprop'));
            if ($key !== '' && !isset($out[$key])) {
                $out[$key] = $m->getAttribute('content');
            }
        }
        return $out;
    }

    private function fromOpenGraph(array $meta, ?string $title, string $url): array
    {
        $c = self::blank();
        $ev = [];
        $t = self::clean($meta['og:title'] ?? $meta['twitter:title'] ?? null, 160) ?? self::titleWithoutSite($title);
        $c['title'] = $t !== null ? self::clean($t, 120) : null;
        if ($c['title']) { $ev['title'] = [isset($meta['og:title']) ? 'opengraph' : 'meta', $c['title']]; }
        $c['description'] = self::clean($meta['og:description'] ?? $meta['description'] ?? null, 600);
        if ($c['description']) { $ev['description'] = [isset($meta['og:description']) ? 'opengraph' : 'meta', mb_substr($c['description'], 0, 120)]; }
        $img = $meta['og:image'] ?? $meta['og:image:url'] ?? $meta['twitter:image'] ?? null;
        $c['images'] = $img ? [\App\Services\Http\SafeHttpClient::absolute($url, $img)] : [];
        $amount = $meta['product:price:amount'] ?? $meta['og:price:amount'] ?? null;
        $currency = Money::normalizeCurrency($meta['product:price:currency'] ?? $meta['og:price:currency'] ?? null);
        $cents = Money::toCents($amount, $currency);
        if ($cents !== null && $cents > 0 && $currency !== null) {
            $c['price'] = ['cents' => $cents, 'currency' => $currency, 'kind' => 'exact'] + self::blankPrice();
            $ev['price'] = ['opengraph', $amount];
        }
        $c['availability'] = self::availability($meta['product:availability'] ?? $meta['og:availability'] ?? null);
        $c['brand'] = self::clean($meta['product:brand'] ?? null, 80);
        $c['url'] = isset($meta['og:url']) ? \App\Services\Http\SafeHttpClient::absolute($url, $meta['og:url']) : null;
        $c['evidence'] = $ev;
        return $c;
    }

    /* ------------------------------------------------------------ texto e utilidades */

    private function readableText(DOMXPath $xp): string
    {
        foreach ($xp->query('//script|//style|//noscript|//svg|//nav|//footer|//header|//form|//iframe|//template') as $n) {
            $n->parentNode?->removeChild($n);
        }
        $main = $xp->query('//main|//*[@id="main"]|//article')->item(0) ?? $xp->query('//body')->item(0);
        $text = $main ? $main->textContent : '';
        $text = preg_replace('/[ \t\r\f\v]+/u', ' ', $text) ?? '';
        $text = preg_replace('/\s*\n\s*/u', "\n", $text) ?? '';
        $text = preg_replace("/\n{2,}/", "\n", trim($text)) ?? '';
        return mb_substr($text, 0, self::TEXT_LIMIT);
    }

    public static function looksBlocked(?string $title, string $text): bool
    {
        $hay = mb_strtolower(($title ?? '') . ' ' . mb_substr($text, 0, 2000));
        foreach (['captcha', 'access denied', 'acesso negado', 'are you a robot', 'robot check', 'você é um robô', 'não é um robô', 'não sou um robô', 'acesso bloqueado', 'just a moment...', 'pardon our interruption', 'verify you are human', 'attention required', 'unusual traffic', 'faça login para continuar', 'please enable javascript', 'enable javascript and cookies'] as $needle) {
            if (str_contains($hay, $needle)) {
                return true;
            }
        }
        return false;
    }

    private static function blank(): array
    {
        return ['title' => null, 'description' => null, 'images' => [], 'brand' => null, 'sku' => null, 'color' => null,
            'size' => null, 'model' => null, 'category' => null, 'url' => null, 'merchant' => null, 'seller' => null,
            'price' => self::blankPrice(), 'availability' => 'unknown', 'evidence' => []];
    }

    public static function blankPrice(): array
    {
        return ['cents' => null, 'currency' => null, 'kind' => 'unknown', 'condition' => 'regular', 'list_cents' => null, 'max_cents' => null, 'installments' => null];
    }

    private static function availability(?string $v): string
    {
        $v = strtolower((string) $v);
        return match (true) {
            $v === '' => 'unknown',
            str_contains($v, 'instock') || str_contains($v, 'in_stock') || str_contains($v, 'limitedavailability') || str_contains($v, 'onlineonly') => 'in_stock',
            str_contains($v, 'outofstock') || str_contains($v, 'out_of_stock') || str_contains($v, 'soldout') || str_contains($v, 'discontinued') => 'out_of_stock',
            str_contains($v, 'preorder') || str_contains($v, 'presale') || str_contains($v, 'backorder') => 'preorder',
            default => 'unknown',
        };
    }

    /** @return list<string> */
    private static function images(mixed $img): array
    {
        $out = [];
        foreach (is_array($img) && array_is_list($img) ? $img : [$img] as $i) {
            if (is_string($i) && $i !== '') {
                $out[] = $i;
            } elseif (is_array($i) && is_string($i['url'] ?? $i['contentUrl'] ?? null)) {
                $out[] = $i['url'] ?? $i['contentUrl'];
            }
        }
        return array_slice($out, 0, 6);
    }

    private static function dedupe(array $candidates): array
    {
        $seen = [];
        $out = [];
        foreach ($candidates as $c) {
            $key = mb_strtolower(($c['title'] ?? '') . '|' . ($c['sku'] ?? '') . '|' . ($c['color'] ?? '') . '|' . ($c['size'] ?? '') . '|' . ($c['price']['cents'] ?? ''));
            if (!isset($seen[$key])) {
                $seen[$key] = true;
                $out[] = $c;
            }
        }
        return $out;
    }

    private static function str(mixed $v): ?string
    {
        if (is_string($v)) { return $v; }
        if (is_int($v) || is_float($v)) { return (string) $v; }
        if (is_array($v) && array_is_list($v) && isset($v[0]) && is_string($v[0])) { return $v[0]; }
        return null;
    }

    private static function num(mixed $v): string|int|float|null
    {
        return is_int($v) || is_float($v) ? $v : self::str($v);
    }

    public static function clean(?string $s, int $max = 0): ?string
    {
        if ($s === null) {
            return null;
        }
        $s = html_entity_decode(strip_tags($s), ENT_QUOTES | ENT_HTML5, 'UTF-8');
        $s = trim(preg_replace('/\s+/u', ' ', $s) ?? '');
        if ($s === '') {
            return null;
        }
        if ($max > 0 && mb_strlen($s) > $max) {
            $s = rtrim(mb_substr($s, 0, $max - 1)) . '…';
        }
        return $s;
    }

    private static function titleWithoutSite(?string $title): ?string
    {
        if ($title === null) {
            return null;
        }
        $parts = preg_split('/\s+[|\-–—]\s+/u', $title) ?: [$title];
        return self::clean($parts[0]);
    }

    public static function merchantFromHost(string $url): string
    {
        $host = strtolower((string) parse_url($url, PHP_URL_HOST));
        return preg_replace('/^(www\d*|m|loja|shop)\./', '', $host) ?? $host;
    }

    private static function toUtf8(string $html): string
    {
        if (mb_check_encoding($html, 'UTF-8')) {
            return $html;
        }
        if (preg_match('/<meta[^>]+charset=["\']?([\w-]+)/i', $html, $m)) {
            $conv = @mb_convert_encoding($html, 'UTF-8', $m[1]);
            if (is_string($conv)) {
                return $conv;
            }
        }
        return mb_convert_encoding($html, 'UTF-8', 'ISO-8859-1');
    }
}

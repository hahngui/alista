<?php
declare(strict_types=1);

namespace App\Services;

use App\Core\Database;
use App\Core\HttpException;
use App\Core\Logger;
use App\Policies\WishPolicy;
use App\Services\Http\BlockedUrl;
use App\Services\Http\FetchFailed;
use App\Services\Http\SafeHttpClient;
use App\Services\Import\PageExtractor;

/**
 * Acompanhamento de preços (PRD 14). Privado: nenhuma consulta do titular toca em price_watches,
 * e a coleta nunca altera a oferta, o desejo, reservas ou coletivos (CA-31).
 * Coletas são públicas e compartilhadas por URL e variante; falha não apaga o último preço (CA-51).
 */
final class PriceService
{
    public const array MODES = ['target' => 'Quando chegar a um valor', 'drop' => 'Quando cair uma porcentagem', 'restock' => 'Quando voltar ao estoque'];

    public function __construct(
        private Database $db,
        private WishPolicy $wishes,
        private SafeHttpClient $http,
        private PageExtractor $extractor,
        private NotificationService $notifications,
        private Logger $logger,
        private int $intervalHours = 24,
    ) {
        $this->intervalHours = max(6, $this->intervalHours);
    }

    /** Oferta que a conta pode consultar (titular, responsável ou quem presenteia). */
    public function offer(int $accountId, int $offerId): array
    {
        $o = $this->db->one(
            "SELECT o.*, w.title AS wish_title, w.profile_id, w.status AS wish_status, m.name AS merchant_name, m.domain AS merchant_domain
               FROM offers o JOIN wishes w ON w.id = o.wish_id LEFT JOIN merchants m ON m.id = o.merchant_id WHERE o.id = ?",
            [$offerId],
        );
        if ($o === null || $o['wish_status'] !== 'active' || !$this->canSee($accountId, (int) $o['wish_id'])) {
            throw new HttpException(404, 'Oferta não encontrada.');
        }
        return $o;
    }

    private function canSee(int $accountId, int $wishId): bool
    {
        return $this->wishes->canManageWish($accountId, $wishId) || $this->wishes->canViewAsGiver($accountId, $wishId);
    }

    public static function variantKey(array $offer): string
    {
        return mb_strtolower(mb_substr(trim((string) ($offer['variant_sku'] ?: $offer['variant_label'] ?: '')), 0, 160));
    }

    /** @return array{ok:bool,id?:int,errors?:array<string,string>} */
    public function watch(int $accountId, int $offerId, array $in): array
    {
        $o = $this->offer($accountId, $offerId);
        $mode = (string) ($in['mode'] ?? '');
        $errors = [];
        if (!isset(self::MODES[$mode])) {
            $errors['mode'] = 'Escolha quando avisar.';
        }
        $last = $this->latest($o);
        $currency = $last['currency'] ?? $o['currency'];
        $target = null;
        $pct = null;
        if ($mode === 'target') {
            $target = Import\Money::toCents((string) ($in['target'] ?? ''), (string) ($currency ?? 'BRL'));
            $now = $last['price_cents'] ?? $o['price_cents'];
            if ($target === null || $target <= 0) {
                $errors['target'] = 'Digite o valor como 150,00.';
            } elseif ($now !== null && $target >= (int) $now) {
                $errors['target'] = 'O preço já está em ' . \ALista\UI::money((int) $now / 100, (string) $currency) . '. Digite um valor menor.';
            }
            if ($currency === null) {
                $errors['target'] = 'Esta oferta ainda não tem preço lido. Escolha "Quando voltar ao estoque" ou tente depois.';
            }
        } elseif ($mode === 'drop') {
            $pct = (int) ($in['percent'] ?? 0);
            if ($pct < 1 || $pct > 90) {
                $errors['percent'] = 'Escolha entre 1% e 90%.';
            }
            if (($last['price_cents'] ?? $o['price_cents']) === null) {
                $errors['percent'] = 'Sem um preço lido não dá para medir a queda.';
            }
        }
        if ($errors) {
            return ['ok' => false, 'errors' => $errors];
        }
        $channel = ($in['channel'] ?? 'app') === 'email' ? 'email' : 'app';
        $this->db->run(
            'INSERT INTO price_watches (account_id, offer_id, mode, target_cents, drop_percent, baseline_cents, currency, price_condition, channel, active, last_alert_key)
             VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, 1, NULL)
             ON DUPLICATE KEY UPDATE mode = VALUES(mode), target_cents = VALUES(target_cents), drop_percent = VALUES(drop_percent), baseline_cents = VALUES(baseline_cents),
                                     currency = VALUES(currency), price_condition = VALUES(price_condition), channel = VALUES(channel), active = 1, last_alert_key = NULL',
            [$accountId, $offerId, $mode, $target, $pct, $last['price_cents'] ?? $o['price_cents'], $currency, $last['price_condition'] ?? $o['price_condition'], $channel],
        );
        $this->schedule($o);
        return ['ok' => true, 'id' => (int) $this->db->scalar('SELECT id FROM price_watches WHERE account_id = ? AND offer_id = ?', [$accountId, $offerId])];
    }

    /** Acompanhamento que a conta já tem nesta oferta (a tela abre com ele, em vez de começar do zero). */
    public function existing(int $accountId, int $offerId): ?array
    {
        return $this->db->one('SELECT mode, target_cents, drop_percent, currency, channel, active FROM price_watches WHERE account_id = ? AND offer_id = ?', [$accountId, $offerId]);
    }

    public function setActive(int $accountId, int $watchId, bool $active): void
    {
        $this->db->run('UPDATE price_watches SET active = ? WHERE id = ? AND account_id = ?', [$active ? 1 : 0, $watchId, $accountId]);
    }

    public function remove(int $accountId, int $watchId): void
    {
        $this->db->run('DELETE FROM price_watches WHERE id = ? AND account_id = ?', [$watchId, $accountId]);
    }

    /**
     * Acompanhamentos da conta com histórico. Sem acesso ao desejo, mostra só o essencial e pausa.
     * @return list<array>
     */
    public function mine(int $accountId): array
    {
        $rows = $this->db->all(
            "SELECT pw.*, o.wish_id, o.url, o.url_hash, o.variant_sku, o.variant_label, o.price_cents AS offer_cents, o.currency AS offer_currency,
                    o.price_condition AS offer_condition, w.title AS wish_title, p.display_name AS profile_name, m.name AS merchant_name, m.domain AS merchant_domain
               FROM price_watches pw JOIN offers o ON o.id = pw.offer_id JOIN wishes w ON w.id = o.wish_id JOIN profiles p ON p.id = w.profile_id
               LEFT JOIN merchants m ON m.id = o.merchant_id
              WHERE pw.account_id = ? ORDER BY pw.active DESC, pw.created_at DESC",
            [$accountId],
        );
        foreach ($rows as &$r) {
            $r['has_access'] = $this->canSee($accountId, (int) $r['wish_id']);
            $r['history'] = $this->db->all(
                'SELECT observed_at, ok, price_cents, currency, price_condition, availability, error_code FROM offer_observations
                  WHERE url_hash = ? AND variant_key = ? ORDER BY observed_at DESC LIMIT 12',
                [$r['url_hash'], self::variantKey($r)],
            );
            unset($r['url_hash']);
        }
        return $rows;
    }

    /** Última coleta bem-sucedida (ou null). */
    public function latest(array $offer): ?array
    {
        return $this->db->one(
            'SELECT price_cents, currency, price_kind, price_condition, availability, observed_at FROM offer_observations
              WHERE url_hash = ? AND variant_key = ? AND ok = 1 ORDER BY observed_at DESC LIMIT 1',
            [$offer['url_hash'], self::variantKey($offer)],
        );
    }

    private function schedule(array $offer): void
    {
        $this->db->run(
            'INSERT IGNORE INTO offer_checks (url_hash, variant_key, url, next_check_at) VALUES (?, ?, ?, UTC_TIMESTAMP(6))',
            [$offer['url_hash'], self::variantKey($offer), $offer['url']],
        );
    }

    /**
     * Consulta as URLs devidas que têm algum acompanhamento ativo (worker).
     * @return int quantas URLs foram consultadas
     */
    public function checkDue(int $limit = 10): int
    {
        $due = $this->db->all(
            'SELECT c.* FROM offer_checks c WHERE c.next_check_at <= UTC_TIMESTAMP(6)
                AND EXISTS (SELECT 1 FROM offers o JOIN price_watches pw ON pw.offer_id = o.id AND pw.active = 1 WHERE o.url_hash = c.url_hash)
              ORDER BY c.next_check_at LIMIT ' . max(1, $limit),
        );
        foreach ($due as $c) {
            // Reagenda antes de consultar: se o processo cair, não repete em seguida.
            $this->db->run('UPDATE offer_checks SET next_check_at = UTC_TIMESTAMP(6) + INTERVAL ? HOUR WHERE url_hash = ? AND variant_key = ?', [$this->intervalHours, $c['url_hash'], $c['variant_key']]);
            $obs = $this->observe((string) $c['url'], (string) $c['variant_key']);
            $this->db->run(
                'INSERT INTO offer_observations (url_hash, variant_key, ok, price_cents, currency, price_kind, price_condition, availability, error_code) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)',
                [$c['url_hash'], $c['variant_key'], $obs['ok'] ? 1 : 0, $obs['price_cents'], $obs['currency'], $obs['price_kind'], $obs['price_condition'], $obs['availability'], $obs['error']],
            );
            $this->db->run(
                $obs['ok'] ? 'UPDATE offer_checks SET last_ok_at = UTC_TIMESTAMP(6), failures = 0 WHERE url_hash = ? AND variant_key = ?'
                           : 'UPDATE offer_checks SET failures = failures + 1 WHERE url_hash = ? AND variant_key = ?',
                [$c['url_hash'], $c['variant_key']],
            );
            if ($obs['ok']) {
                $this->evaluate((string) $c['url_hash'], (string) $c['variant_key'], $obs);
            }
        }
        return count($due);
    }

    /** @return array{ok:bool,price_cents:?int,currency:?string,price_kind:string,price_condition:string,availability:string,error:?string} */
    private function observe(string $url, string $variantKey): array
    {
        $fail = static fn (string $e) => ['ok' => false, 'price_cents' => null, 'currency' => null, 'price_kind' => 'unknown', 'price_condition' => 'regular', 'availability' => 'unknown', 'error' => $e];
        try {
            $res = $this->http->get($url);
            $page = $this->extractor->extract($res['body'], $res['url']);
        } catch (BlockedUrl $e) {
            return $fail('url_' . $e->reason);
        } catch (FetchFailed $e) {
            return $fail(mb_substr($e->reason, 0, 40));
        } catch (\Throwable $e) {
            $this->logger->warning('Falha ao consultar preço', ['type' => $e::class]);
            return $fail('internal');
        }
        $cands = $page['candidates'] ?? [];
        $c = count($cands) === 1 ? $cands[0] : null;
        if ($c === null && $variantKey !== '') {
            foreach ($cands as $cand) {
                $keys = array_map(static fn ($v) => mb_strtolower(trim((string) $v)), [$cand['sku'] ?? '', $cand['color'] ?? '', $cand['size'] ?? '', $cand['model'] ?? '']);
                if (in_array($variantKey, $keys, true)) {
                    $c = $cand;
                    break;
                }
            }
        }
        if ($c === null) {
            return $fail($cands === [] ? 'no_data' : 'ambiguous'); // nunca escolhe outra variante em silêncio
        }
        $p = $c['price'] ?? [];
        return [
            'ok' => true, 'price_cents' => isset($p['cents']) ? (int) $p['cents'] : null, 'currency' => $p['currency'] ?? null,
            'price_kind' => (string) ($p['kind'] ?? 'unknown'), 'price_condition' => (string) ($p['condition'] ?? 'regular'),
            'availability' => (string) ($c['availability'] ?? 'unknown'), 'error' => null,
        ];
    }

    /** Avalia os acompanhamentos ativos desta URL/variante. Alerta só quando a mudança é nova (deduplicado). */
    public function evaluate(string $urlHash, string $variantKey, array $obs): int
    {
        $sent = 0;
        $watches = $this->db->all(
            'SELECT pw.*, o.variant_sku, o.variant_label, o.wish_id, w.title AS wish_title FROM price_watches pw JOIN offers o ON o.id = pw.offer_id JOIN wishes w ON w.id = o.wish_id
              WHERE o.url_hash = ? AND pw.active = 1',
            [$urlHash],
        );
        foreach ($watches as $wt) {
            if (self::variantKey($wt) !== $variantKey) {
                continue;
            }
            // Sem acesso atual ao desejo, não avisa (CA-57).
            if (!$this->canSee((int) $wt['account_id'], (int) $wt['wish_id'])) {
                continue;
            }
            $key = null;
            $title = null;
            $price = $obs['price_cents'];
            $comparable = $price !== null && $obs['price_kind'] === 'exact' && $obs['currency'] === $wt['currency'] && $obs['price_condition'] === $wt['price_condition'];
            $money = static fn (int $c) => \ALista\UI::money($c / 100, (string) $wt['currency']);
            if ($wt['mode'] === 'restock') {
                if ($obs['availability'] === 'out_of_stock') {
                    $this->db->run("UPDATE price_watches SET last_alert_key = 'out' WHERE id = ?", [$wt['id']]);
                } elseif ($obs['availability'] === 'in_stock' && $wt['last_alert_key'] === 'out') {
                    $key = 'in_stock';
                    $title = 'Voltou ao estoque: ' . $wt['wish_title'];
                }
            } elseif ($comparable && $wt['mode'] === 'target' && $price <= (int) $wt['target_cents']) {
                $key = 'target:' . $price;
                $title = 'Preço alvo atingido: ' . $wt['wish_title'] . ' por ' . $money($price);
            } elseif ($comparable && $wt['mode'] === 'drop' && $wt['baseline_cents'] !== null
                && $price <= (int) floor((int) $wt['baseline_cents'] * (100 - (int) $wt['drop_percent']) / 100)) {
                $key = 'drop:' . $price;
                $title = 'O preço caiu: ' . $wt['wish_title'] . ' por ' . $money($price);
            }
            if ($key === null && $comparable && $wt['mode'] !== 'restock' && $wt['last_alert_key'] !== null) {
                // Saiu da condição: o próximo alerta volta a valer.
                $this->db->run('UPDATE price_watches SET last_alert_key = NULL WHERE id = ?', [$wt['id']]);
            }
            if ($key === null || $key === $wt['last_alert_key']) {
                continue;
            }
            $this->db->run('UPDATE price_watches SET last_alert_key = ?, last_alert_at = UTC_TIMESTAMP(6) WHERE id = ?', [$key, $wt['id']]);
            $this->notifications->notify((int) $wt['account_id'], 'price', mb_substr((string) $title, 0, 160), 'Preço de referência lido na loja. Confira antes de comprar.', '/precos#acompanhamento-' . (int) $wt['id'], 'price:' . $wt['id'] . ':' . $key, 'price_watch', (int) $wt['id']);
            $sent++;
        }
        return $sent;
    }
}

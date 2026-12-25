<?php
declare(strict_types=1);

namespace App\Services\Import;

use App\Core\Database;
use App\Core\HttpException;
use App\Core\Logger;
use App\Services\Http\BlockedUrl;
use App\Services\Http\FetchFailed;
use App\Services\Http\SafeHttpClient;
use App\Services\MediaRejected;
use App\Services\MediaService;
use App\Services\WishInput;
use App\Services\WishService;

/**
 * Importação (PRD 5, 6; RF-16, RF-18):
 * colar/soltar link → rascunho privado criado na hora → busca básica em requisição curta →
 * enriquecimento por IA em chamada separada → revisão → salvar com grupos.
 * Toda escrita no rascunho confere a versão do job: trocar o link ou cancelar invalida
 * respostas atrasadas, e campos editados pelo usuário nunca são sobrescritos.
 */
final class ImportService
{
    public const int MAX_BATCH = 10;
    private const int CACHE_HOURS = 6;

    /** Campo do candidato → coluna do desejo. */
    private const array FIELD_MAP = [
        'title' => 'title', 'description' => 'description', 'color' => 'variant_color', 'size' => 'variant_size',
        'model' => 'variant_model', 'sku' => 'variant_sku', 'category' => 'category',
    ];

    public function __construct(
        private Database $db,
        private WishService $wishes,
        private SafeHttpClient $http,
        private PageExtractor $extractor,
        private AiInterpreter $ai,
        private MediaService $media,
        private Logger $logger,
    ) {
    }

    /* ------------------------------------------------------------ entradas */

    /** Encontra URLs num texto colado (mensagem com link, vários links). @return list<string> */
    public static function urlsIn(string $text): array
    {
        preg_match_all('~https?://[^\s<>"\'\]\)]+~iu', $text, $m);
        $out = [];
        foreach ($m[0] as $u) {
            $u = rtrim($u, '.,;:!?…');
            if (filter_var($u, FILTER_VALIDATE_URL) && !in_array($u, $out, true)) {
                $out[] = $u;
            }
        }
        return $out;
    }

    /**
     * Começa a importar um link. Idempotente pela chave do cliente (CA-24).
     * @return array job
     */
    public function startUrl(int $accountId, int $profileId, string $url, string $idemKey, ?int $batchId = null, bool $process = true): array
    {
        $this->wishes->assertCanManage($accountId, $profileId);
        $idem = hash('sha256', 'url|' . $idemKey, true);
        if ($existing = $this->db->one('SELECT * FROM import_jobs WHERE account_id = ? AND idem_hash = ?', [$accountId, $idem])) {
            return $existing;
        }
        $wishId = $this->wishes->createDraft($accountId, $profileId, [
            'title' => PageExtractor::merchantFromHost($url) ?: 'Novo desejo',
            'source_url' => $url,
        ]);
        try {
            $jobId = $this->db->insert(
                "INSERT INTO import_jobs (account_id, profile_id, batch_id, idem_hash, source, input_url, url_hash, wish_id, status)
                 VALUES (?, ?, ?, ?, 'url', ?, ?, ?, 'pending')",
                [$accountId, $profileId, $batchId, $idem, $url, WishInput::urlHash($url), $wishId],
            );
        } catch (\PDOException $e) {
            // Corrida com a mesma chave: descarta o rascunho duplicado e devolve o existente.
            $this->wishes->deleteDraft($accountId, $wishId);
            return (array) $this->db->one('SELECT * FROM import_jobs WHERE account_id = ? AND idem_hash = ?', [$accountId, $idem]);
        }
        if ($process) {
            $this->process($jobId);
        }
        return $this->job($accountId, $jobId);
    }

    /** Lote de até 10 links: resultados independentes (CA-11). @return array{batch:int,jobs:list<array>} */
    public function startBatch(int $accountId, int $profileId, array $urls, string $idemKey): array
    {
        $this->wishes->assertCanManage($accountId, $profileId);
        $urls = array_values(array_unique($urls));
        if (count($urls) > self::MAX_BATCH) {
            // Nunca corta em silêncio (U05): quem chama mostra a contagem e deixa a pessoa escolher.
            throw new HttpException(422, 'Escolha até ' . self::MAX_BATCH . ' links por vez.');
        }
        if ($urls === []) {
            throw new HttpException(422, 'Cole pelo menos um link completo, começando com https://');
        }
        $existing = $this->db->scalar('SELECT batch_id FROM import_jobs WHERE account_id = ? AND idem_hash = ?', [$accountId, hash('sha256', 'url|' . $idemKey . '|0', true)]);
        if ($existing) {
            return ['batch' => (int) $existing, 'jobs' => $this->batchJobs($accountId, (int) $existing)];
        }
        $batch = $this->db->insert('INSERT INTO import_batches (account_id, profile_id) VALUES (?, ?)', [$accountId, $profileId]);
        foreach ($urls as $i => $u) {
            $this->startUrl($accountId, $profileId, $u, $idemKey . '|' . $i, $batch, false);
        }
        return ['batch' => $batch, 'jobs' => $this->batchJobs($accountId, $batch)];
    }

    /** Foto ou captura: guarda a imagem (sem metadados) e pede interpretação visual (CA-12). */
    public function startImage(int $accountId, int $profileId, string $bytes, string $idemKey): array
    {
        $this->wishes->assertCanManage($accountId, $profileId);
        $idem = hash('sha256', 'img|' . $idemKey, true);
        if ($existing = $this->db->one('SELECT * FROM import_jobs WHERE account_id = ? AND idem_hash = ?', [$accountId, $idem])) {
            return $existing;
        }
        $m = $this->media->store($accountId, $bytes, 'main'); // MediaRejected sobe com mensagem para o usuário
        $wishId = $this->wishes->createDraft($accountId, $profileId, ['title' => 'Novo desejo']);
        $this->media->attach($m['id'], $wishId, $accountId, 'main');
        $this->db->run('UPDATE wishes SET main_media_id = ? WHERE id = ?', [$m['id'], $wishId]);
        $jobId = $this->db->insert(
            "INSERT INTO import_jobs (account_id, profile_id, idem_hash, source, media_id, wish_id, status) VALUES (?, ?, ?, 'image', ?, ?, 'enriching')",
            [$accountId, $profileId, $idem, $m['id'], $wishId],
        );
        $version = 1;
        $file = $this->media->path((array) $this->media->find($m['id']));
        $res = $this->ai->fromImage($m['mime'], (string) file_get_contents($file), $accountId);
        if ($res['error'] !== null) {
            $this->finish($jobId, $version, 'partial', 'ai_' . $res['error']);
        } else {
            $this->apply($jobId, $version, $res['candidate'], true);
            $this->finish($jobId, $version, 'done', null, 'image_ai', $res['provider']);
        }
        return $this->job($accountId, $jobId);
    }

    /* ------------------------------------------------------------ processamento */

    /**
     * Busca básica (requisição curta, meta de 8 s). Pode ser chamado de novo por "Tentar de novo"
     * ou pelo worker para jobs pendentes; só processa jobs pendentes ou com falha recuperável.
     */
    public function process(int $jobId, bool $retry = false): void
    {
        $job = $this->db->one('SELECT * FROM import_jobs WHERE id = ?', [$jobId]);
        if ($job === null || $job['source'] !== 'url' || $job['wish_id'] === null) {
            return;
        }
        $allowed = $retry ? ['pending', 'fetching', 'failed', 'blocked', 'partial'] : ['pending'];
        if (!in_array($job['status'], $allowed, true)) {
            return;
        }
        $this->db->run("UPDATE import_jobs SET status = 'fetching', version = version + 1, error_code = NULL WHERE id = ?", [$jobId]);
        $version = (int) $job['version'] + 1;
        $url = (string) $job['input_url'];

        try {
            $result = $this->cached($url) ?? $this->fetch($url);
        } catch (BlockedUrl $e) {
            $this->finish($jobId, $version, 'failed', 'url_' . $e->reason);
            return;
        } catch (FetchFailed $e) {
            // Página bloqueada ou indisponível: preserva o link e orienta completar (CA-13).
            $this->finish($jobId, $version, $e->reason === 'blocked' ? 'blocked' : 'failed', $e->reason);
            return;
        } catch (\Throwable $e) {
            $this->logger->error('Falha inesperada na importação', ['job' => $jobId, 'type' => $e::class]);
            $this->finish($jobId, $version, 'failed', 'internal');
            return;
        }

        $cands = $result['candidates'];
        if ($result['blocked'] && $cands === []) {
            $this->finish($jobId, $version, 'blocked', 'blocked');
            return;
        }
        if (count($cands) > 1) {
            $this->db->run('DELETE FROM import_candidates WHERE job_id = ?', [$jobId]);
            foreach ($cands as $i => $c) {
                $this->db->run('INSERT INTO import_candidates (job_id, position, data) VALUES (?, ?, ?)', [$jobId, $i, json_encode($c, JSON_UNESCAPED_UNICODE)]);
            }
            // Vários produtos ou variantes: seleção explícita, nada é escolhido em silêncio (CA-14).
            $this->finish($jobId, $version, 'multiple', null, $result['method']);
            return;
        }
        $c = $cands[0] ?? null;
        if ($c === null) {
            $this->finish($jobId, $version, 'partial', 'no_data', $result['method']);
            return;
        }
        $this->apply($jobId, $version, $c);
        $complete = !empty($c['title']) && $c['price']['cents'] !== null && $c['price']['kind'] !== 'to_check' && $c['images'] !== [];
        $this->finish($jobId, $version, $complete ? 'done' : 'partial', null, $result['method']);
    }

    /**
     * Enriquecimento por IA, em chamada separada da busca básica (PRD 18.1).
     * Só completa lacunas; respeita versão e campos editados (CA-17).
     * @return array{status:string, error:?string}
     */
    public function enrich(int $accountId, int $jobId): array
    {
        $job = $this->job($accountId, $jobId);
        if ($job['source'] !== 'url' || !in_array($job['status'], ['partial', 'blocked', 'done'], true)) {
            return ['status' => $job['status'], 'error' => null];
        }
        if (!$this->ai->available()) {
            return ['status' => $job['status'], 'error' => 'ai_disabled'];
        }
        $version = (int) $job['version'];
        $page = $this->cached((string) $job['input_url']);
        if ($page === null || trim($page['text']) === '') {
            return ['status' => $job['status'], 'error' => 'no_text'];
        }
        $wish = $this->db->one('SELECT * FROM wishes WHERE id = ?', [(int) $job['wish_id']]);
        $base = $page['candidates'][0] ?? AiInterpreter::emptyCandidate();
        $res = $this->ai->fillFromPage($base, $page['text'], (string) ($page['page']['title'] ?? ''), $accountId);
        if ($res['error'] !== null) {
            return ['status' => $job['status'], 'error' => $res['error']];
        }
        if ($wish === null || !$this->apply($jobId, $version, $res['candidate'])) {
            return ['status' => 'cancelled', 'error' => 'stale'];
        }
        $c = $res['candidate'];
        $complete = !empty($c['title']) && $c['price']['cents'] !== null && $c['price']['kind'] !== 'to_check';
        $this->finish($jobId, $version, $complete ? 'done' : 'partial', null, null, $res['provider']);
        return ['status' => $complete ? 'done' : 'partial', 'error' => null];
    }

    /** Escolha explícita entre candidatos. */
    public function choose(int $accountId, int $jobId, int $position): void
    {
        $job = $this->job($accountId, $jobId);
        $row = $this->db->one('SELECT data FROM import_candidates WHERE job_id = ? AND position = ?', [$jobId, $position]);
        if ($row === null) {
            throw new HttpException(422, 'Escolha uma das opções encontradas.');
        }
        $c = json_decode((string) $row['data'], true);
        $this->db->run('UPDATE import_candidates SET chosen = (position = ?) WHERE job_id = ?', [$position, $jobId]);
        $this->apply($jobId, (int) $job['version'], $c);
        $complete = $c['price']['cents'] !== null && $c['price']['kind'] !== 'to_check';
        $this->finish($jobId, (int) $job['version'], $complete ? 'done' : 'partial', null);
    }

    /** Cancelar interrompe a atualização do formulário, mesmo que algo termine depois. */
    public function cancel(int $accountId, int $jobId): void
    {
        $this->job($accountId, $jobId);
        $this->db->run("UPDATE import_jobs SET status = 'cancelled', version = version + 1, finished_at = UTC_TIMESTAMP(6) WHERE id = ?", [$jobId]);
    }

    /** Processa jobs pendentes (worker do Agendador do Windows). */
    public function processPending(int $limit = 20): int
    {
        $n = 0;
        foreach ($this->db->all("SELECT id FROM import_jobs WHERE status = 'pending' AND source = 'url' ORDER BY id LIMIT ?", [$limit]) as $r) {
            $this->process((int) $r['id']);
            $n++;
        }
        // Recupera jobs presos em "fetching" depois de queda do servidor.
        $this->db->run("UPDATE import_jobs SET status = 'pending' WHERE status = 'fetching' AND updated_at < UTC_TIMESTAMP(6) - INTERVAL 5 MINUTE");
        return $n;
    }

    /* ------------------------------------------------------------ leitura */

    public function job(int $accountId, int $jobId): array
    {
        $job = $this->db->one('SELECT * FROM import_jobs WHERE id = ? AND account_id = ?', [$jobId, $accountId]);
        if ($job === null) {
            throw new HttpException(404, 'Importação não encontrada.');
        }
        return $job;
    }

    public function jobForWish(int $accountId, int $wishId): ?array
    {
        return $this->db->one('SELECT * FROM import_jobs WHERE wish_id = ? AND account_id = ? ORDER BY id DESC LIMIT 1', [$wishId, $accountId]);
    }

    /** @return list<array> */
    public function candidates(int $jobId): array
    {
        return array_map(static fn ($r) => ['position' => (int) $r['position'], 'chosen' => (bool) $r['chosen']] + (array) json_decode((string) $r['data'], true),
            $this->db->all('SELECT position, chosen, data FROM import_candidates WHERE job_id = ? ORDER BY position', [$jobId]));
    }

    /** @return array<string,array{method:string,evidence:?string}> */
    public function evidence(int $wishId): array
    {
        $out = [];
        foreach ($this->db->all('SELECT field, method, evidence FROM field_evidence WHERE wish_id = ? ORDER BY id', [$wishId]) as $r) {
            $out[$r['field']] = ['method' => $r['method'], 'evidence' => $r['evidence']];
        }
        return $out;
    }

    /** @return list<array> */
    public function batchJobs(int $accountId, int $batchId): array
    {
        return $this->db->all(
            'SELECT j.id, j.status, j.error_code, j.input_url, j.wish_id, w.title, w.status AS wish_status FROM import_jobs j LEFT JOIN wishes w ON w.id = j.wish_id
              WHERE j.batch_id = ? AND j.account_id = ? ORDER BY j.id',
            [$batchId, $accountId],
        );
    }

    /* ------------------------------------------------------------ internos */

    private function fetch(string $url): array
    {
        $res = $this->http->get($url);
        $result = $this->extractor->extract($res['body'], $res['url']);
        $result['final_url'] = $res['url'];
        $this->db->run(
            'REPLACE INTO page_cache (url_hash, url, status, result, expires_at) VALUES (?, ?, ?, ?, UTC_TIMESTAMP(6) + INTERVAL ' . self::CACHE_HOURS . ' HOUR)',
            [WishInput::urlHash($url), mb_substr($url, 0, 2048), $res['status'], json_encode($result, JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE)],
        );
        return $result;
    }

    private function cached(string $url): ?array
    {
        $row = $this->db->scalar('SELECT result FROM page_cache WHERE url_hash = ? AND expires_at > UTC_TIMESTAMP(6)', [WishInput::urlHash($url)]);
        $data = is_string($row) ? json_decode($row, true) : null;
        return is_array($data) ? $data : null;
    }

    /**
     * Aplica um candidato ao rascunho, se o job ainda estiver na mesma versão.
     * Não sobrescreve campos editados pelo usuário. Devolve false se a resposta ficou velha.
     */
    private function apply(int $jobId, int $version, array $c, bool $fromImage = false): bool
    {
        $downloaded = null;
        $job = $this->db->one('SELECT * FROM import_jobs WHERE id = ?', [$jobId]);
        if ($job === null || (int) $job['version'] !== $version || $job['wish_id'] === null) {
            return false;
        }
        $wishId = (int) $job['wish_id'];
        // Imagem antes da transação (rede), já protegida contra destinos proibidos.
        $wishNow = $this->db->one('SELECT main_media_id FROM wishes WHERE id = ?', [$wishId]);
        if (!$fromImage && ($wishNow['main_media_id'] ?? null) === null && !empty($c['images'][0])) {
            $downloaded = $this->media->storeRemote((int) $job['account_id'], (string) $c['images'][0]);
        }
        return $this->db->transaction(function (Database $db) use ($jobId, $version, $c, $wishId, $job, $downloaded): bool {
            $locked = $db->one('SELECT version FROM import_jobs WHERE id = ? FOR UPDATE', [$jobId]);
            if ((int) ($locked['version'] ?? -1) !== $version) {
                return false;
            }
            $wish = $db->one('SELECT * FROM wishes WHERE id = ? FOR UPDATE', [$wishId]);
            if ($wish === null || $wish['status'] !== 'draft') {
                return false;
            }
            $edited = WishService::editedList($wish);
            $set = [];
            $params = [];
            foreach (self::FIELD_MAP as $from => $col) {
                $v = $c[$from] ?? null;
                if ($from === 'category') {
                    $v = self::category($v);
                }
                if ($from === 'description' && is_string($v)) {
                    $v = mb_substr($v, 0, 1500);
                }
                if ($v === null || $v === '' || in_array($col, $edited, true)) {
                    continue;
                }
                if ($from === 'title' && mb_strlen($v) < 2) {
                    continue;
                }
                $set[] = "$col = ?";
                $params[] = $v;
                $ev = $c['evidence'][$from] ?? null;
                $db->run('INSERT INTO field_evidence (job_id, wish_id, field, value, method, evidence) VALUES (?, ?, ?, ?, ?, ?)',
                    [$jobId, $wishId, $col, mb_substr((string) $v, 0, 2048), $ev[0] ?? 'html', isset($ev[1]) ? mb_substr((string) $ev[1], 0, 500) : null]);
            }
            if (!in_array('type', $edited, true) && !empty($c['conceptual'])) {
                $set[] = "type = 'idea'";
            }
            if ($downloaded !== null) {
                $set[] = 'main_media_id = ?';
                $params[] = $downloaded['id'];
                $db->run("UPDATE media SET wish_id = ?, role = 'main' WHERE id = ?", [$wishId, $downloaded['id']]);
            }
            $finalUrl = $c['url'] ?? $job['input_url'];
            if ($set) {
                $params[] = $wishId;
                $db->run('UPDATE wishes SET ' . implode(', ', $set) . ', draft_version = draft_version + 1 WHERE id = ?', $params);
            }
            if ($finalUrl) {
                $db->run("DELETE FROM offers WHERE wish_id = ? AND source = 'import'", [$wishId]);
                // Só uma loja principal: duas faziam o desejo aparecer repetido na lista.
                $db->run('UPDATE offers SET is_primary = 0 WHERE wish_id = ?', [$wishId]);
                $p = $c['price'] ?? PageExtractor::blankPrice();
                $host = (string) parse_url((string) $finalUrl, PHP_URL_HOST);
                $merchantId = $this->wishes->merchantId($host, $c['merchant'] ?? null, !empty($c['seller']) && ($c['seller'] ?? '') !== ($c['merchant'] ?? ''));
                $db->run(
                    'INSERT INTO offers (wish_id, merchant_id, seller_name, url, url_hash, variant_label, variant_sku, price_cents, currency, price_kind, price_condition,
                        list_price_cents, price_max_cents, installments, availability, source, is_primary, observed_at)
                     VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, \'import\', 1, UTC_TIMESTAMP(6))',
                    [$wishId, $merchantId, $c['seller'] ?? null, mb_substr((string) $finalUrl, 0, 2048), WishInput::urlHash((string) $finalUrl),
                        self::variantLabel($c), $c['sku'] ?? null, $p['cents'], $p['currency'], $p['kind'], $p['condition'] ?? 'regular',
                        $p['list_cents'] ?? null, $p['max_cents'] ?? null, $p['installments'] ?? null, $c['availability'] ?? 'unknown'],
                );
                if (isset($c['evidence']['price'])) {
                    $db->run('INSERT INTO field_evidence (job_id, wish_id, field, value, method, evidence) VALUES (?, ?, \'price\', ?, ?, ?)',
                        [$jobId, $wishId, (string) $p['cents'], $c['evidence']['price'][0], isset($c['evidence']['price'][1]) ? mb_substr((string) $c['evidence']['price'][1], 0, 500) : null]);
                }
                foreach ($c['price_alternatives'] ?? [] as $alt) {
                    if (($alt['cents'] ?? null) !== null && ($alt['currency'] ?? null) !== null) {
                        $db->run(
                            'INSERT INTO offers (wish_id, merchant_id, url, url_hash, price_cents, currency, price_kind, price_condition, availability, source, is_primary, observed_at)
                             VALUES (?, ?, ?, ?, ?, ?, \'exact\', ?, ?, \'import\', 0, UTC_TIMESTAMP(6))',
                            [$wishId, $merchantId, mb_substr((string) $finalUrl, 0, 2048), WishInput::urlHash((string) $finalUrl), $alt['cents'], $alt['currency'], $alt['condition'], $c['availability'] ?? 'unknown'],
                        );
                    }
                }
            }
            return true;
        });
    }

    private function finish(int $jobId, int $version, string $status, ?string $error, ?string $method = null, ?string $provider = null): void
    {
        $this->db->run(
            'UPDATE import_jobs SET status = ?, error_code = ?, extract_method = COALESCE(?, extract_method), ai_provider = COALESCE(?, ai_provider), finished_at = UTC_TIMESTAMP(6)
              WHERE id = ? AND version = ?',
            [$status, $error, $method, $provider, $jobId, $version],
        );
    }

    private static function category(mixed $v): ?string
    {
        if (!is_string($v) || $v === '') {
            return null;
        }
        $l = mb_strtolower($v);
        foreach (WishInput::CATEGORIES as $cat) {
            if (str_contains($l, mb_strtolower($cat))) {
                return $cat;
            }
        }
        $map = ['eletr' => 'Eletrônicos', 'celular' => 'Eletrônicos', 'fone' => 'Eletrônicos', 'livro' => 'Livros', 'roupa' => 'Moda', 'calçad' => 'Moda',
            'cozinha' => 'Cozinha', 'brinquedo' => 'Brinquedos', 'perfum' => 'Beleza e cuidado', 'beleza' => 'Beleza e cuidado', 'esport' => 'Esporte', 'game' => 'Jogos'];
        foreach ($map as $k => $cat) {
            if (str_contains($l, $k)) {
                return $cat;
            }
        }
        return null;
    }

    private static function variantLabel(array $c): ?string
    {
        $label = implode(' · ', array_filter([$c['model'] ?? null, $c['color'] ?? null, $c['size'] ?? null]));
        return $label === '' ? null : mb_substr($label, 0, 200);
    }
}

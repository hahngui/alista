<?php
declare(strict_types=1);

namespace App\Controllers;

use App\Controllers\Concerns\ActsForProfile;
use App\Core\Request;
use App\Core\Response;
use App\Core\Session;
use App\Repositories\WishRepository;
use App\Services\Import\ImportService;
use App\Services\MediaRejected;
use App\Services\WishInput;
use App\Services\WishPresenter;
use App\Services\WishService;

/** Área "Minha lista" (PRD 4.1): desejos do perfil em uso, importação, rascunhos e recebidos. */
final class MyListController extends Controller
{
    use ActsForProfile;

    private const int PAGE = 24;

    public function index(Request $request): Response
    {
        $ctx = $this->acting($request);
        $tab = in_array($request->query['ver'] ?? '', ['draft', 'received', 'archived'], true) ? $request->query['ver'] : 'active';
        $filters = self::filters($request);
        $page = max(1, (int) ($request->query['pagina'] ?? 1));
        $res = $this->c->get(WishRepository::class)->searchForOwner($ctx['profile'], $filters + ['status' => $tab], self::PAGE * $page);
        $counts = $this->c->get(\App\Core\Database::class)->all(
            'SELECT status, COUNT(*) AS n FROM wishes WHERE profile_id = ? GROUP BY status', [$ctx['profile']],
        );
        return $this->page('minha-lista/index', 'minha-lista', [
            'title' => 'Minha lista',
            'cards' => array_map([WishPresenter::class, 'ownerCard'], $res['items']), 'total' => $res['total'], 'page' => $page, 'perPage' => self::PAGE,
            'tab' => $tab, 'filters' => $filters, 'counts' => array_column($counts, 'n', 'status'),
            'isManaged' => $ctx['profileRow']['kind'] === 'managed', 'profileName' => $ctx['profileRow']['display_name'],
            'tease' => $tab === 'active' ? [
                'id' => 'lista', 'title' => 'Mandar a lista pelo WhatsApp',
                'text' => 'Escolha a frase. O WhatsApp abre com a mensagem e o link da lista; é só escolher para quem mandar.',
                'note' => 'Quem receber vê as fotos e os nomes dos desejos que estão nos seus grupos, mesmo sem conta. Rascunhos e desejos só seus não aparecem.',
                'options' => $this->c->get(\App\Services\TeaseService::class)->listOptions($ctx['profile']),
            ] : null,
        ]);
    }

    /** Tela de novo desejo: colar/soltar link, imagem, vários links ou digitar. */
    public function create(Request $request): Response
    {
        $this->acting($request);
        return $this->page('minha-lista/novo', 'minha-lista', [
            'title' => 'Novo desejo',
            'link' => (string) ($request->query['link'] ?? ''),
            'idem' => bin2hex(random_bytes(16)), 'aiAvailable' => $this->c->get(\App\Services\Ai\AiGateway::class)->available(),
        ]);
    }

    /** Recebe link, texto com links, vários links ou imagem. */
    public function import(Request $request): Response
    {
        $ctx = $this->acting($request);
        $svc = $this->c->get(ImportService::class);
        $idem = $this->idemKey($request);
        $file = $_FILES['imagem'] ?? null;
        try {
            if (is_array($file) && ($file['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_NO_FILE) {
                if ($file['error'] !== UPLOAD_ERR_OK || !is_uploaded_file($file['tmp_name'])) {
                    return $this->backToNew('Não conseguimos receber a imagem. Envie uma de até 5 MB.');
                }
                $job = $svc->startImage($ctx['account'], $ctx['profile'], (string) file_get_contents($file['tmp_name']), $idem);
                return Response::redirect('/desejos/' . (int) $job['wish_id'] . '/editar?importacao=' . (int) $job['id']);
            }
            $text = trim((string) ($request->input('link') ?? '') . "\n" . (string) ($request->input('links') ?? ''));
            $urls = ImportService::urlsIn($text);
            if ($urls === []) {
                // Campo único da tela Novo desejo: sem link, o texto vira o nome de um desejo digitado.
                $title = WishInput::text(mb_substr(strtok($text, "\n") ?: '', 0, 160));
                if ($title === '') {
                    return $this->backToNew('Cole o link da loja ou escreva o que você quer ganhar.', $text);
                }
                $id = $this->c->get(WishService::class)->createDraft($ctx['account'], $ctx['profile'], ['title' => $title], ['title']);
                return Response::redirect('/desejos/' . $id . '/editar');
            }
            if (count($urls) > 1) {
                $b = $svc->startBatch($ctx['account'], $ctx['profile'], $urls, $idem);
                return Response::redirect('/minha-lista/lote/' . $b['batch']);
            }
            $dups = $this->c->get(WishService::class)->findDuplicates($ctx['profile'], $urls[0]);
            $job = $svc->startUrl($ctx['account'], $ctx['profile'], $urls[0], $idem);
            $q = 'importacao=' . (int) $job['id'] . ($dups ? '&repetido=' . $dups[0]['id'] : '');
            return Response::redirect('/desejos/' . (int) $job['wish_id'] . '/editar?' . $q);
        } catch (MediaRejected $e) {
            return $this->backToNew($e->getMessage());
        }
    }

    /** "Prefiro digitar": cria rascunho vazio e abre o formulário (sempre disponível). */
    public function manual(Request $request): Response
    {
        $ctx = $this->acting($request);
        $title = WishInput::text($request->input('title') ?? '');
        $id = $this->c->get(WishService::class)->createDraft($ctx['account'], $ctx['profile'], ['title' => $title !== '' ? $title : 'Novo desejo'], $title !== '' ? ['title'] : []);
        return Response::redirect('/desejos/' . $id . '/editar');
    }

    public function batch(Request $request): Response
    {
        $ctx = $this->acting($request);
        $jobs = $this->c->get(ImportService::class)->batchJobs($ctx['account'], (int) $request->param('id'));
        if ($jobs === []) {
            throw new \App\Core\HttpException(404, 'Lote não encontrado.');
        }
        return $this->page('minha-lista/lote', 'minha-lista', [
            'title' => 'Vários links', 'jobs' => $jobs, 'batchId' => (int) $request->param('id'),
        ]);
    }

    public function reorder(Request $request): Response
    {
        $ctx = $this->acting($request);
        $ids = array_map('intval', (array) ($request->input('ordem') ?? []));
        $this->c->get(WishService::class)->reorder($ctx['account'], $ctx['profile'], $ids);
        return $request->wantsJson() ? $this->json(['ok' => true]) : Response::redirect('/minha-lista');
    }

    /** Receber compartilhamento do celular (Web Share Target) ou ?url= (PRD 5.1 item 4). */
    public function shareTarget(Request $request): Response
    {
        $text = implode("\n", array_map('strval', [$request->query['url'] ?? '', $request->query['text'] ?? '', $request->query['title'] ?? '']));
        $urls = ImportService::urlsIn($text);
        return Response::redirect('/minha-lista/novo' . ($urls ? '?link=' . rawurlencode($urls[0]) : ''));
    }

    /* ------------------------------------------------------------ utilidades */

    /** @return array<string,mixed> */
    public static function filters(Request $request): array
    {
        $q = $request->query;
        $toCents = static function ($v): ?int {
            $v = trim((string) $v);
            if ($v === '') { return null; }
            $f = \ALista\Mask::moedaParaFloat($v);
            return $f === null ? null : (int) round($f * 100);
        };
        return [
            'q' => mb_substr(trim((string) ($q['q'] ?? '')), 0, 80),
            'category' => in_array($q['categoria'] ?? '', WishInput::CATEGORIES, true) ? $q['categoria'] : '',
            'type' => isset(WishInput::TYPES[$q['tipo'] ?? '']) ? $q['tipo'] : '',
            'favorites' => !empty($q['favoritos']),
            'min' => $toCents($q['de'] ?? ''),
            'max' => $toCents($q['ate'] ?? ''),
            'unknown_price' => !empty($q['sem_preco']),
            'availability' => in_array($q['disponibilidade'] ?? '', ['available', 'chosen'], true) ? $q['disponibilidade'] : '',
        ];
    }

    private function backToNew(string $error, string $link = ''): Response
    {
        $this->flash($error, 'error');
        return Response::redirect('/minha-lista/novo' . ($link !== '' ? '?link=' . rawurlencode(mb_substr($link, 0, 500)) : ''));
    }
}

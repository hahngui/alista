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
            'priceChecks' => $tab === 'active' ? $this->c->get(WishService::class)->pricesToCheck($ctx['profile']) : [], 'priceCheckReturn' => '/minha-lista',
            'tab' => $tab, 'filters' => $filters, 'counts' => array_column($counts, 'n', 'status'),
            'isManaged' => $ctx['profileRow']['kind'] === 'managed', 'profileName' => $ctx['profileRow']['display_name'],
            'tease' => $tab === 'active' ? [
                'id' => 'lista', 'title' => 'Mandar uma dica pelo WhatsApp', 'button' => 'Mandar uma dica', 'variant' => 'ghost',
                // U09: o alcance vem antes das frases, com a mesma regra da prévia pública.
                'scope' => 'Quem receber o link poderá ver seu primeiro nome, os nomes e as fotos dos desejos compartilhados, mesmo sem entrar no app. A prévia pode juntar desejos de grupos diferentes e muda junto com a lista. Rascunhos e desejos só seus não aparecem.',
                'text' => 'Escolha uma frase. O WhatsApp abre com a mensagem e o link; a mensagem só vai quando você enviar por lá.',
                'preview' => '/p/' . $this->c->get(\App\Services\TeaseService::class)->token('l', $ctx['profile']),
                'options' => $this->c->get(\App\Services\TeaseService::class)->listOptions($ctx['profile']),
            ] : null,
        ]);
    }

    /** Tela de novo desejo: colar/soltar link, imagem, vários links ou digitar. */
    public function create(Request $request): Response
    {
        $ctx = $this->acting($request);
        $session = $this->c->get(Session::class);
        // Conteúdo recebido pelo compartilhamento do celular fica na sessão, não na URL (U04, U15).
        $shared = (string) $session->get('_shared_text', '');
        $session->forget('_shared_text');
        return $this->renderNew($ctx, $shared !== '' ? $shared : (string) ($request->query['link'] ?? ''));
    }

    /**
     * Recebe link, texto com links, vários links, texto digitado e foto, tudo como uma intenção só (U04).
     * Antes de gravar, confere se o perfil ainda é o que a tela mostrava (U01).
     */
    public function import(Request $request): Response
    {
        $text = str_replace(["\r\n", "\r"], "\n", trim((string) ($request->input('link') ?? '') . "\n" . (string) ($request->input('links') ?? '')));
        $text = WishInput::completeLinks($text);
        $file = $_FILES['imagem'] ?? null;
        $hasFile = is_array($file) && ($file['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_NO_FILE;
        $d = $this->confirmDestination($request, $this->acting($request));
        $ctx = $d['ctx'];
        if ($d['conflict'] !== null) {
            return $this->renderNew($ctx, $text, null, $d['conflict'], $hasFile, 409);
        }
        $svc = $this->c->get(ImportService::class);
        $wishes = $this->c->get(WishService::class);
        $idem = $this->idemKey($request);
        $urls = ImportService::urlsIn($text);
        try {
            if ($hasFile && ($file['error'] !== UPLOAD_ERR_OK || !is_uploaded_file($file['tmp_name']))) {
                return $this->renderNew($ctx, $text, 'Não conseguimos receber a foto. Use JPG, PNG ou WebP de até 5 MB. O que você escreveu continua aqui; pode continuar sem a foto.', null, false, 422);
            }
            if (count($urls) > ImportService::MAX_BATCH) {
                return $this->renderNew($ctx, $text, 'Há ' . count($urls) . ' links. Escolha até ' . ImportService::MAX_BATCH . ' para este lote; os outros continuam aqui para a próxima vez.', null, $hasFile, 422);
            }
            if (count($urls) > 1) {
                $b = $svc->startBatch($ctx['account'], $ctx['profile'], $urls, $idem);
                return Response::redirect('/minha-lista/lote/' . $b['batch']);
            }
            if (count($urls) === 1) {
                $dups = $wishes->findDuplicates($ctx['profile'], $urls[0]);
                $job = $svc->startUrl($ctx['account'], $ctx['profile'], $urls[0], $idem);
                $wishId = (int) $job['wish_id'];
                // Observação escrita junto do link vai para os detalhes, como edição da pessoa.
                $note = WishInput::multiline(trim(str_replace($urls[0], '', $text)));
                if ($note !== '') {
                    $wishes->saveDraft($ctx['account'], $wishId, ['description' => mb_substr($note, 0, WishInput::MAX_DESCRIPTION)]);
                }
                if ($hasFile) {
                    $this->attachUpload($ctx['account'], $wishId, (string) file_get_contents($file['tmp_name']));
                }
                $q = 'importacao=' . (int) $job['id'] . ($dups ? '&repetido=' . $dups[0]['id'] : '');
                return Response::redirect('/desejos/' . $wishId . '/editar?' . $q);
            }
            $typed = WishInput::splitTyped($text);
            if ($typed['error'] !== null) {
                return $this->renderNew($ctx, $text, $typed['error'], null, $hasFile, 422);
            }
            if ($hasFile) {
                $job = $svc->startImage($ctx['account'], $ctx['profile'], (string) file_get_contents($file['tmp_name']), $idem);
                if ($typed['title'] !== '') {
                    // O que a pessoa digitou vale mais que a leitura da foto.
                    $wishes->saveDraft($ctx['account'], (int) $job['wish_id'], array_filter(['title' => $typed['title'], 'description' => $typed['description']], static fn ($v) => $v !== ''));
                }
                return Response::redirect('/desejos/' . (int) $job['wish_id'] . '/editar?importacao=' . (int) $job['id']);
            }
            if ($typed['title'] === '') {
                return $this->renderNew($ctx, $text, 'Cole o link da loja ou escreva o que você quer ganhar.', null, false, 422);
            }
            // Toque duplo ou reenvio da mesma tela não cria dois rascunhos iguais.
            $session = $this->c->get(Session::class);
            $last = (array) $session->get('_typed_draft', []);
            if (($last['idem'] ?? null) === $idem && $this->c->get(\App\Policies\WishPolicy::class)->canManageWish($ctx['account'], (int) $last['wish'])) {
                return Response::redirect('/desejos/' . (int) $last['wish'] . '/editar');
            }
            $fields = ['title' => $typed['title']] + ($typed['description'] !== '' ? ['description' => $typed['description']] : []);
            $id = $wishes->createDraft($ctx['account'], $ctx['profile'], $fields, array_keys($fields));
            $session->set('_typed_draft', ['idem' => $idem, 'wish' => $id]);
            if ($typed['moved']) {
                $this->flash('O nome ficou com até ' . WishInput::MAX_TITLE . ' letras. O resto foi para os detalhes.', 'neutral');
            }
            return Response::redirect('/desejos/' . $id . '/editar');
        } catch (MediaRejected $e) {
            return $this->renderNew($ctx, $text, $e->getMessage() . ' O que você escreveu continua aqui; pode continuar sem a foto.', null, false, 422);
        }
    }

    /** "Prefiro digitar": cria rascunho vazio e abre o formulário (sempre disponível). */
    public function manual(Request $request): Response
    {
        $d = $this->confirmDestination($request, $this->acting($request));
        $ctx = $d['ctx'];
        $title = WishInput::text($request->input('title') ?? '');
        if ($d['conflict'] !== null) {
            return $this->renderNew($ctx, $title, null, $d['conflict'], false, 409);
        }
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
        $text = WishInput::completeLinks($text);
        $this->account($request);
        $urls = ImportService::urlsIn($text);
        // Todos os links e a observação seguem para a tela, pela sessão (nunca de volta na URL). Nada é gravado
        // antes de a pessoa ver o destino e tocar em Continuar.
        $rest = WishInput::multiline(trim(str_replace($urls, '', $text)));
        $content = trim(implode("\n", $urls) . ($rest !== '' ? "\n" . $rest : ''));
        if ($content !== '') {
            $this->c->get(Session::class)->set('_shared_text', mb_substr($content, 0, 8000));
        }
        return Response::redirect('/minha-lista/novo');
    }

    /* ------------------------------------------------------------ utilidades */

    /** @return array<string,mixed> */
    public static function filters(Request $request): array
    {
        $q = $request->query;
        $toCents = static function ($v): ?int {
            $v = trim((string) $v);
            if ($v === '') { return null; }
            return \App\Services\Import\Money::toCents($v, 'BRL');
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

    /**
     * Tela de novo desejo, também usada para devolver um erro sem perder o que foi escrito (U04: o texto
     * fica na própria resposta, nunca na URL) e para avisar que o perfil mudou em outra aba (U01).
     * @param array<string,mixed> $ctx
     * @param array<string,mixed>|null $conflict
     */
    private function renderNew(array $ctx, string $text, ?string $error = null, ?array $conflict = null, bool $hadFile = false, int $status = 200): Response
    {
        $profiles = $this->c->get(\App\Services\ProfileService::class)->managedBy($ctx['account']);
        return $this->page('minha-lista/novo', 'minha-lista', [
            'title' => 'Novo desejo',
            'link' => mb_substr($text, 0, 8000), 'error' => $error, 'conflict' => $conflict, 'hadFile' => $hadFile,
            'profileId' => $ctx['profile'], 'destName' => $this->destinationName($ctx), 'canSwitch' => count($profiles) > 1,
            'idem' => bin2hex(random_bytes(16)), 'aiAvailable' => $this->c->get(\App\Services\Ai\AiGateway::class)->available(),
        ], $status);
    }

    /** Foto escolhida junto de um link: vira a foto principal do mesmo rascunho. */
    private function attachUpload(int $account, int $wishId, string $bytes): void
    {
        $media = $this->c->get(\App\Services\MediaService::class);
        $m = $media->store($account, $bytes);
        $hasMain = (bool) $this->c->get(\App\Core\Database::class)->scalar('SELECT main_media_id FROM wishes WHERE id = ?', [$wishId]);
        $media->attach($m['id'], $wishId, $account, $hasMain ? 'gallery' : 'main', count($media->forWish($wishId)));
        if (!$hasMain) {
            $this->c->get(\App\Core\Database::class)->run('UPDATE wishes SET main_media_id = ? WHERE id = ?', [$m['id'], $wishId]);
        }
    }
}

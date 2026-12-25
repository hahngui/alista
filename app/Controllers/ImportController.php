<?php
declare(strict_types=1);

namespace App\Controllers;

use App\Controllers\Concerns\ActsForProfile;
use App\Core\Request;
use App\Core\Response;
use App\Services\Auth;
use App\Services\Import\ImportService;

/** Etapas da importação chamadas pela revisão e pelo lote (JSON ou formulário sem JS). */
final class ImportController extends Controller
{
    use ActsForProfile;

    public function process(Request $request): Response
    {
        $account = $this->account($request);
        $svc = $this->c->get(ImportService::class);
        $job = $svc->job($account, (int) $request->param('id'));
        $svc->process((int) $job['id'], $request->param('acao') === 'tentar');
        return $this->reply($request, $svc->job($account, (int) $job['id']));
    }

    public function enrich(Request $request): Response
    {
        $account = $this->account($request);
        $svc = $this->c->get(ImportService::class);
        $r = $svc->enrich($account, (int) $request->param('id'));
        $job = $svc->job($account, (int) $request->param('id'));
        if (!$request->wantsJson() && $r['error'] !== null) {
            $this->flash(self::aiMessage($r['error']), 'error');
        }
        return $this->reply($request, $job, $r['error']);
    }

    public function choose(Request $request): Response
    {
        $account = $this->account($request);
        $svc = $this->c->get(ImportService::class);
        $svc->choose($account, (int) $request->param('id'), (int) $request->input('candidato', -1));
        return $this->reply($request, $svc->job($account, (int) $request->param('id')));
    }

    public function cancel(Request $request): Response
    {
        $account = $this->account($request);
        $svc = $this->c->get(ImportService::class);
        $svc->cancel($account, (int) $request->param('id'));
        $job = $svc->job($account, (int) $request->param('id'));
        $this->flash('Busca cancelada. O que você já digitou continua no rascunho.');
        return $this->reply($request, $job);
    }

    private function reply(Request $request, array $job, ?string $error = null): Response
    {
        if ($request->wantsJson()) {
            $title = $job['wish_id'] !== null ? (string) $this->c->get(\App\Core\Database::class)->scalar('SELECT title FROM wishes WHERE id = ?', [(int) $job['wish_id']]) : '';
            return $this->json(['title' => $title !== 'Novo desejo' ? $title : '', 'id' => (int) $job['id'], 'status' => $job['status'], 'error' => $error ?? $job['error_code'], 'wish' => $job['wish_id'] !== null ? (int) $job['wish_id'] : null]);
        }
        return Response::redirect($job['wish_id'] !== null ? '/desejos/' . (int) $job['wish_id'] . '/editar?importacao=' . (int) $job['id'] : '/minha-lista');
    }

    public static function aiMessage(string $code): string
    {
        return match ($code) {
            'ai_disabled', 'disabled' => 'A ajuda automática não está disponível agora. Complete os campos à mão.',
            'user_limit' => 'Você usou a ajuda automática muitas vezes hoje. Complete os campos à mão ou tente amanhã.',
            'budget' => 'A ajuda automática está pausada por hoje. Complete os campos à mão.',
            'no_text' => 'A página não tinha texto suficiente para completar. Preencha o que faltou.',
            default => 'Não conseguimos completar automaticamente. O que já foi encontrado continua aqui.',
        };
    }

    public static function statusMessage(?string $code): string
    {
        return match (true) {
            $code === null => 'Não conseguimos ler essa página. Confira o link ou preencha à mão.',
            $code === 'url_dns' => 'Não achamos esse site. Confira se o endereço está certo ou preencha à mão.',
            str_starts_with($code, 'url_') => 'Esse link não pode ser aberto por segurança. Use o link público da loja, começando com https://',
            $code === 'blocked' => 'A loja não deixou a gente ler a página. Guardamos o link; complete nome e preço à mão.',
            $code === 'timeout' => 'A loja demorou para responder. Tente de novo ou preencha à mão.',
            $code === 'too_large' => 'A página é grande demais para ler. Guardamos o link; complete à mão.',
            $code === 'content_type' => 'Esse link não é uma página de produto. Confira o endereço.',
            $code === 'no_data' => 'Abrimos a página, mas não encontramos dados do produto. Complete à mão.',
            str_starts_with($code, 'http_') => 'A loja respondeu com erro. Confira se o link está certo ou tente de novo.',
            str_starts_with($code, 'ai_') => self::aiMessage(substr($code, 3)),
            default => 'Não conseguimos ler essa página agora. Tente de novo ou preencha à mão.',
        };
    }
}

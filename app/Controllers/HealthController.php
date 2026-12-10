<?php
declare(strict_types=1);

namespace App\Controllers;

use App\Core\Config;
use App\Core\Request;
use App\Core\Response;
use App\Services\DiagnosticsService;

final class HealthController extends Controller
{
    /** Saúde pública: só ok/indisponível, sem versões nem detalhes (PRD 18.4). */
    public function health(Request $request): Response
    {
        $ok = $this->c->get(DiagnosticsService::class)->healthy();
        return $this->json(['status' => $ok ? 'ok' : 'unavailable'], $ok ? 200 : 503);
    }

    /** Diagnóstico restrito: exige o token do arquivo de configuração no cabeçalho X-Diag-Token. */
    public function diagnostics(Request $request): Response
    {
        $expected = (string) $this->c->get(Config::class)->get('diagnostics.token', '');
        $given = (string) ($request->header('x-diag-token') ?? '');
        if ($expected === '' || strlen($expected) < 24 || !hash_equals($expected, $given)) {
            return $this->json(['error' => 404, 'message' => 'Página não encontrada.'], 404);
        }
        $report = $this->c->get(DiagnosticsService::class)->report();
        return $this->json($report, $report['ok'] ? 200 : 503);
    }
}

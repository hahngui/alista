<?php
declare(strict_types=1);

namespace App\Services;

use App\Core\Config;
use App\Core\Database;
use App\Core\Migrator;
use Throwable;

/** Verifica banco, schema, assets, pastas e configuração sem expor segredos. */
final class DiagnosticsService
{
    public function __construct(private Config $config, private Database $db, private Migrator $migrator)
    {
    }

    public function healthy(): bool
    {
        try {
            $this->db->scalar('SELECT 1');
            return $this->migrator->isCompatible();
        } catch (Throwable) {
            return false;
        }
    }

    /** @return array{ok:bool, checks:array<string,array{ok:bool,detail:string}>} */
    public function report(): array
    {
        $checks = [];
        try {
            $version = (string) $this->db->scalar('SELECT VERSION()');
            $checks['database'] = ['ok' => true, 'detail' => $version];
        } catch (Throwable $e) {
            $checks['database'] = ['ok' => false, 'detail' => 'sem conexão'];
        }
        try {
            $cur = $this->migrator->currentVersion();
            $want = $this->migrator->latestVersion();
            $checks['schema'] = ['ok' => $cur === $want && $this->migrator->pending() === [], 'detail' => "banco $cur, código $want"];
        } catch (Throwable) {
            $checks['schema'] = ['ok' => false, 'detail' => 'não verificado'];
        }
        $assets = ['tokens.css', 'alista.css', 'alista.js', 'fonts/inter-latin-opsz-normal.woff2', 'assets/favicon.svg'];
        $missing = array_values(array_filter($assets, static fn ($a) => !is_file(ALISTA_ROOT . '/public/alista/' . $a)));
        $checks['assets'] = ['ok' => $missing === [], 'detail' => $missing === [] ? 'completos' : 'faltando: ' . implode(', ', $missing)];
        foreach (['logs', 'private', 'cache'] as $p) {
            $dir = $this->config->path($p);
            $checks["path_$p"] = ['ok' => is_writable($dir), 'detail' => is_writable($dir) ? 'gravável' : 'sem escrita'];
        }
        $checks['config_resend'] = ['ok' => $this->config->get('resend.api_key') !== '', 'detail' => 'chave ' . ($this->config->get('resend.api_key') !== '' ? 'presente' : 'ausente')];
        $checks['config_ai'] = ['ok' => $this->config->get('ai.openai_key') !== '' || $this->config->get('ai.anthropic_key') !== '', 'detail' => 'chaves de IA ' . ($this->config->get('ai.openai_key') !== '' || $this->config->get('ai.anthropic_key') !== '' ? 'presentes' : 'ausentes')];
        $checks['config_push'] = ['ok' => true, 'detail' => 'notificações no aparelho ' . ($this->config->get('push.public_key', '') !== '' ? 'configuradas' : 'desligadas (opcional)')];
        $checks['php'] = ['ok' => PHP_VERSION_ID >= 80300, 'detail' => PHP_VERSION];

        $ok = $checks['database']['ok'] && $checks['schema']['ok'] && $checks['assets']['ok'];
        return ['ok' => $ok, 'checks' => $checks];
    }
}

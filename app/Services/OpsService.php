<?php
declare(strict_types=1);

namespace App\Services;

use App\Core\Database;

/**
 * Painel de operação (PRD 21 Observabilidade, CA-69): só contagens, tempos e estados técnicos.
 * Nunca mostra presentes, reservas, pares de sorteio, nomes, e-mails ou textos de perguntas.
 */
final class OpsService
{
    /** Tarefas registradas pelo worker (bin/worker.php) a cada execução. */
    private const WORKER_TASKS = ['importacoes', 'emails', 'resumos', 'push', 'lembretes_reserva', 'lembretes_datas', 'precos', 'limpeza'];

    public function __construct(private Database $db, private DiagnosticsService $diagnostics)
    {
    }

    /** @return array<string,mixed> */
    public function report(): array
    {
        $beat = $this->db->one("SELECT last_run_at, result, TIMESTAMPDIFF(MINUTE, last_run_at, UTC_TIMESTAMP(6)) AS age FROM worker_heartbeat WHERE name = 'worker'");
        $results = $beat !== null ? (json_decode((string) $beat['result'], true) ?: []) : [];
        $age = $beat !== null ? (int) $beat['age'] : null;
        $worker = [];
        foreach (self::WORKER_TASKS as $t) {
            $r = $results[$t] ?? null;
            $worker[] = [
                'task' => $t,
                'ok' => $age !== null && $age <= 15 && $r !== null && $r !== 'erro',
                'result' => $r === null ? 'sem registro' : ($r === 'erro' ? 'falhou (ver log)' : $r . ' item(ns)'),
            ];
        }
        $count = fn (string $sql, array $p = []): int => (int) $this->db->scalar($sql, $p);
        return [
            'diagnostics' => $this->diagnostics->report(),
            'worker' => $worker,
            'worker_age' => $age,
            'queues' => [
                ['label' => 'E-mails aguardando envio', 'value' => $count("SELECT COUNT(*) FROM email_messages WHERE status = 'pending'")],
                ['label' => 'E-mails com falha (24 h)', 'value' => $count("SELECT COUNT(*) FROM email_messages WHERE status = 'failed' AND updated_at > UTC_TIMESTAMP(6) - INTERVAL 1 DAY")],
                ['label' => 'Avisos aguardando e-mail', 'value' => $count("SELECT COUNT(*) FROM notifications WHERE email_state = 'pending'")],
                ['label' => 'Avisos aguardando notificação no aparelho', 'value' => $count("SELECT COUNT(*) FROM notifications WHERE push_state = 'pending'")],
                ['label' => 'Importações em andamento', 'value' => $count("SELECT COUNT(*) FROM import_jobs WHERE status IN ('pending','fetching','enriching')")],
                ['label' => 'Importações com falha (24 h)', 'value' => $count("SELECT COUNT(*) FROM import_jobs WHERE status IN ('failed','blocked') AND updated_at > UTC_TIMESTAMP(6) - INTERVAL 1 DAY")],
                ['label' => 'Verificações de preço atrasadas', 'value' => $count('SELECT COUNT(*) FROM offer_checks WHERE next_check_at < UTC_TIMESTAMP(6) - INTERVAL 1 HOUR')],
                ['label' => 'Páginas de preço falhando (3+ vezes)', 'value' => $count('SELECT COUNT(*) FROM offer_checks WHERE failures >= 3')],
                ['label' => 'Perguntas denunciadas sem análise', 'value' => $count('SELECT COUNT(*) FROM question_reports WHERE resolved_at IS NULL')],
                ['label' => 'Exclusões de conta incompletas', 'value' => $count('SELECT COUNT(*) FROM account_deletions WHERE completed_at IS NULL')],
                ['label' => 'Endereços bloqueados por devolução', 'value' => $count('SELECT COUNT(*) FROM email_suppressions')],
            ],
            'bots' => $this->db->all('SELECT reason, SUM(n) AS n FROM bot_blocks WHERE day >= UTC_DATE() - INTERVAL 6 DAY GROUP BY reason ORDER BY n DESC'),
            'codes' => $this->db->one("SELECT COUNT(*) AS sent, COALESCE(SUM(consumed_at IS NOT NULL), 0) AS used FROM auth_challenges WHERE purpose = 'login' AND created_at > UTC_TIMESTAMP(6) - INTERVAL 1 DAY"),
            'emails' => $this->db->all("SELECT status, COUNT(*) AS n FROM email_messages WHERE created_at > UTC_TIMESTAMP(6) - INTERVAL 1 DAY GROUP BY status ORDER BY status"),
            'providers' => $this->db->all(
                "SELECT provider, operation, COUNT(*) AS calls, SUM(ok = 0) AS errors, ROUND(AVG(duration_ms)) AS avg_ms,
                        COALESCE(SUM(input_tokens), 0) AS tin, COALESCE(SUM(output_tokens), 0) AS tout, COALESCE(SUM(cost_micros), 0) AS cost
                   FROM provider_usage WHERE created_at > UTC_TIMESTAMP(6) - INTERVAL 1 DAY
                  GROUP BY provider, operation ORDER BY provider, operation",
            ),
        ];
    }
}

<?php
declare(strict_types=1);

namespace App\Services;

use App\Core\Container;
use App\Core\Database;
use App\Core\Logger;

/**
 * Tarefas periódicas (PRD 15.1, 18.1): rodadas pelo Agendador de Tarefas do Windows a cada 5 minutos
 * com `php bin/worker.php`. Um lock no banco impede duas execuções simultâneas; cada tarefa é isolada,
 * então a falha de uma não impede as outras. Registra só contagens, nunca conteúdo familiar.
 */
final class WorkerService
{
    public function __construct(private Container $c)
    {
    }

    /** @return array<string,int|string> resultado por tarefa */
    public function runOnce(): array
    {
        $db = $this->c->get(Database::class);
        if ((int) $db->scalar("SELECT GET_LOCK('alista_worker', 0)") !== 1) {
            return ['lock' => 'em uso'];
        }
        $out = [];
        try {
            $tasks = [
                'importacoes' => fn () => $this->c->get(Import\ImportService::class)->processPending(20),
                'emails' => fn () => $this->c->get(CommunicationService::class)->processEmails(100),
                'resumos' => fn () => $this->c->get(CommunicationService::class)->sendDigests(),
                'push' => fn () => $this->c->has(PushService::class) ? $this->c->get(PushService::class)->processPending(100) : 0,
                'lembretes_reserva' => fn () => $this->c->get(ReservationService::class)->sendReminders(),
                'lembretes_datas' => fn () => $this->c->get(OccasionService::class)->sendDue(),
                'precos' => fn () => $this->c->get(PriceService::class)->checkDue(10),
                'limpeza' => fn () => $this->cleanup($db),
            ];
            foreach ($tasks as $name => $fn) {
                try {
                    $out[$name] = (int) $fn();
                } catch (\Throwable $e) {
                    $out[$name] = 'erro';
                    $this->c->get(Logger::class)->error('Tarefa do worker falhou', ['task' => $name, 'type' => $e::class, 'message' => mb_substr($e->getMessage(), 0, 300)]);
                }
            }
            $db->run("REPLACE INTO worker_heartbeat (name, last_run_at, result) VALUES ('worker', UTC_TIMESTAMP(6), ?)", [json_encode($out)]);
        } finally {
            $db->scalar("SELECT RELEASE_LOCK('alista_worker')");
        }
        return $out;
    }

    private function cleanup(Database $db): int
    {
        $n = 0;
        $n += $db->run('DELETE FROM page_cache WHERE expires_at < UTC_TIMESTAMP(6) - INTERVAL 1 DAY LIMIT 1000')->rowCount();
        $n += $db->run('DELETE FROM offer_searches WHERE created_at < UTC_TIMESTAMP(6) - INTERVAL 30 DAY LIMIT 1000')->rowCount();
        $n += $db->run('DELETE FROM reminder_log WHERE occurs_on < UTC_DATE() - INTERVAL 400 DAY LIMIT 1000')->rowCount();
        $n += $db->run('DELETE FROM offer_observations WHERE observed_at < UTC_TIMESTAMP(6) - INTERVAL 400 DAY LIMIT 1000')->rowCount();
        $n += $db->run('DELETE FROM email_events WHERE received_at < UTC_TIMESTAMP(6) - INTERVAL 90 DAY LIMIT 1000')->rowCount();
        return $n;
    }
}

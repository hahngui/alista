<?php
declare(strict_types=1);

namespace App\Services\Ai;

use App\Core\Database;
use App\Core\Logger;

/**
 * Orquestra os provedores (PRD 6.1 e 6.4): primário, depois alternativa, no máximo uma
 * tentativa por provedor, dentro do tempo total; nunca os dois ao mesmo tempo.
 * Aplica teto diário por usuário e orçamento global e registra consumo sem conteúdo.
 */
final class AiGateway
{
    /** @param list<AiProvider> $providers em ordem de preferência */
    public function __construct(
        private array $providers,
        private Database $db,
        private Logger $logger,
        private int $userDailyCalls = 60,
        private int $globalDailyCostMicros = 5_000_000,
        /** @var array<string,array{0:float,1:float}> preço por modelo em US$ por milhão de tokens (entrada, saída) */
        private array $pricing = [],
    ) {
    }

    public function available(): bool
    {
        foreach ($this->providers as $p) {
            if ($p->configured()) {
                return true;
            }
        }
        return false;
    }

    /** @return list<array{name:string,model:string,configured:bool}> */
    public function status(): array
    {
        return array_map(static fn (AiProvider $p) => ['name' => $p->name(), 'model' => $p->model(), 'configured' => $p->configured()], $this->providers);
    }

    /**
     * @param callable(array):bool|null $accept validação de negócio; false = tenta o próximo provedor
     * Lança AiFailed com o último motivo se nenhum provedor entregar.
     */
    public function run(AiRequest $request, ?int $accountId, float $totalSeconds = 20.0, ?callable $accept = null): AiResult
    {
        if (!$this->available()) {
            throw new AiFailed('disabled');
        }
        if ($accountId !== null && $this->callsToday($accountId) >= $this->userDailyCalls) {
            throw new AiFailed('user_limit');
        }
        if ($this->costToday() >= $this->globalDailyCostMicros) {
            throw new AiFailed('budget');
        }
        $deadline = microtime(true) + $totalSeconds;
        $last = new AiFailed('disabled');
        foreach ($this->providers as $p) {
            if (!$p->configured()) {
                continue;
            }
            $left = $deadline - microtime(true);
            if ($left < 2.0) {
                $last = new AiFailed('timeout', $p->name());
                break;
            }
            $t0 = microtime(true);
            try {
                $result = $p->run($request, $left);
                $valid = $accept === null || $accept($result->data);
                $this->record($p, $request->operation, $accountId, $valid, $valid ? null : 'rejected', $result->inputTokens, $result->outputTokens, $t0);
                if ($valid) {
                    return $result;
                }
                $last = new AiFailed('rejected', $p->name());
            } catch (AiFailed $e) {
                $this->record($p, $request->operation, $accountId, false, $e->reason, 0, 0, $t0);
                $this->logger->warning('Provedor de IA falhou', ['provider' => $p->name(), 'reason' => $e->reason, 'operation' => $request->operation]);
                $last = $e;
            }
        }
        throw $last;
    }

    private function record(AiProvider $p, string $op, ?int $accountId, bool $ok, ?string $error, int $in, int $out, float $t0): void
    {
        [$pin, $pout] = $this->pricing[$p->model()] ?? [0.0, 0.0];
        $cost = (int) round($in * $pin + $out * $pout); // US$/MTok * tokens = micro-dólares
        try {
            $this->db->run(
                'INSERT INTO provider_usage (provider, operation, account_id, model, ok, error_code, input_tokens, output_tokens, cost_micros, duration_ms)
                 VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?)',
                [$p->name(), $op, $accountId, $p->model(), $ok ? 1 : 0, $error, $in, $out, $cost, (int) ((microtime(true) - $t0) * 1000)],
            );
        } catch (\Throwable $e) {
            $this->logger->error('Falha ao registrar uso de IA', ['message' => $e->getMessage()]);
        }
    }

    private function callsToday(int $accountId): int
    {
        return (int) $this->db->scalar('SELECT COUNT(*) FROM provider_usage WHERE account_id = ? AND created_at >= UTC_TIMESTAMP(6) - INTERVAL 1 DAY', [$accountId]);
    }

    private function costToday(): int
    {
        return (int) $this->db->scalar('SELECT COALESCE(SUM(cost_micros), 0) FROM provider_usage WHERE created_at >= UTC_TIMESTAMP(6) - INTERVAL 1 DAY');
    }
}

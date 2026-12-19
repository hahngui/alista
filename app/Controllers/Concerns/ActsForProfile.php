<?php
declare(strict_types=1);

namespace App\Controllers\Concerns;

use App\Core\Database;
use App\Core\HttpException;
use App\Core\Request;
use App\Policies\ProfilePolicy;

/**
 * Contexto de quem está atuando (PRD 4.1): conta autenticada e perfil em nome do qual age
 * (pessoal ou administrado). O perfil vem do Auth (E1) e é sempre conferido no ProfilePolicy.
 */
trait ActsForProfile
{
    /** @return array{account:int, profile:int, profileRow:array<string,mixed>} */
    protected function acting(Request $request, ?int $profileId = null): array
    {
        $account = $this->account($request);
        $profile = $profileId ?? $this->auth()->actingProfileId();
        if (!$this->c->get(ProfilePolicy::class)->canManage($account, $profile)) {
            throw new HttpException(404, 'Perfil não encontrado.');
        }
        $row = $this->c->get(Database::class)->one(
            "SELECT id, kind, account_id, display_name FROM profiles WHERE id = ? AND status = 'active'", [$profile],
        ) ?? throw new HttpException(404, 'Perfil não encontrado.');
        return ['account' => $account, 'profile' => (int) $row['id'], 'profileRow' => $row];
    }

    /**
     * U01: compara o perfil que a tela mostrava quando foi aberta (campo "perfil") com o perfil em uso agora.
     * Outra aba pode ter trocado o perfil; nesse caso nada é gravado até a pessoa confirmar o destino
     * (campo "destino"). Devolve o contexto confirmado, ou o conflito para a tela mostrar.
     * @param array{account:int, profile:int, profileRow:array<string,mixed>} $ctx
     * @return array{ctx:array<string,mixed>, conflict:?array{expected:int, expectedName:?string, currentName:string}}
     */
    protected function confirmDestination(Request $request, array $ctx): array
    {
        $expected = (int) ($request->input('perfil') ?? 0);
        $destino = (int) ($request->input('destino') ?? 0);
        $policy = $this->c->get(ProfilePolicy::class);
        if ($destino > 0) {
            // Escolha explícita depois do aviso: o servidor confere a permissão de novo.
            if ($destino !== $ctx['profile']) {
                if (!$policy->canManage($ctx['account'], $destino)) {
                    throw new HttpException(404, 'Perfil não encontrado.');
                }
                $this->auth()->setActingProfile($destino);
                $ctx = $this->acting($request, $destino);
            }
            return ['ctx' => $ctx, 'conflict' => null];
        }
        if ($expected <= 0 || $expected === $ctx['profile']) {
            return ['ctx' => $ctx, 'conflict' => null];
        }
        // Perfil que deixou de ser permitido: não mostra o nome dele.
        $name = $policy->canManage($ctx['account'], $expected)
            ? (string) $this->c->get(Database::class)->scalar("SELECT display_name FROM profiles WHERE id = ? AND status = 'active'", [$expected])
            : null;
        return ['ctx' => $ctx, 'conflict' => [
            'expected' => $expected, 'expectedName' => $name !== '' ? $name : null,
            'currentName' => (string) $ctx['profileRow']['display_name'],
        ]];
    }

    /** Nome curto do destino para títulos ("Novo desejo para João Pedro"); null no perfil pessoal. */
    protected function destinationName(array $ctx): ?string
    {
        return $ctx['profileRow']['kind'] === 'managed' ? (string) $ctx['profileRow']['display_name'] : null;
    }

    protected function idemKey(Request $request): string
    {
        $k = (string) ($request->input('_idem') ?? $request->header('idempotency-key') ?? '');
        return preg_match('/^[A-Za-z0-9_-]{8,80}$/', $k) ? $k : bin2hex(random_bytes(16));
    }
}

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

    protected function idemKey(Request $request): string
    {
        $k = (string) ($request->input('_idem') ?? $request->header('idempotency-key') ?? '');
        return preg_match('/^[A-Za-z0-9_-]{8,80}$/', $k) ? $k : bin2hex(random_bytes(16));
    }
}

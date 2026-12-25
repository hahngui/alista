<?php
declare(strict_types=1);

namespace App\Controllers;

use App\Core\HttpException;
use App\Core\Request;
use App\Core\Response;
use App\Policies\WishPolicy;
use App\Services\Auth;
use App\Services\MediaService;

/** Mídia privada servida por rota autorizada (PRD 20.2); nunca em cache compartilhado. */
final class MediaController extends Controller
{
    public function show(Request $request): Response
    {
        $account = $this->account($request);
        $svc = $this->c->get(MediaService::class);
        $m = $svc->find((int) $request->param('id'));
        if ($m === null) {
            throw new HttpException(404, 'Imagem não encontrada.');
        }
        $ok = (int) $m['owner_account_id'] === $account;
        if (!$ok && $m['wish_id'] !== null) {
            $policy = $this->c->get(WishPolicy::class);
            $wishId = (int) $m['wish_id'];
            $ok = $policy->canManageWish($account, $wishId) || $policy->canViewAsGiver($account, $wishId);
        }
        if (!$ok) {
            // Foto principal de um desejo copiado antes de a cópia duplicar o arquivo: vale o acesso ao desejo que a usa.
            $policy = $this->c->get(WishPolicy::class);
            foreach ($this->c->get(\App\Core\Database::class)->all('SELECT id FROM wishes WHERE main_media_id = ? LIMIT 10', [(int) $m['id']]) as $w) {
                if ($policy->canManageWish($account, (int) $w['id']) || $policy->canViewAsGiver($account, (int) $w['id'])) {
                    $ok = true;
                    break;
                }
            }
        }
        if (!$ok && ($m['idea_id'] ?? null) !== null) {
            try {
                $this->c->get(\App\Services\IdeaService::class)->access($account, (int) $m['idea_id']);
                $ok = true;
            } catch (HttpException) {
                $ok = false;
            }
        }
        if (!$ok) {
            throw new HttpException(404, 'Imagem não encontrada.');
        }
        $path = $svc->path($m);
        if (!is_file($path)) {
            throw new HttpException(404, 'Imagem não encontrada.');
        }
        return new Response((string) file_get_contents($path), 200, [
            'Content-Type' => (string) $m['mime'],
            'Content-Disposition' => 'inline',
            'Cache-Control' => 'private, max-age=3600',
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }
}

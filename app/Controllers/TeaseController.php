<?php
declare(strict_types=1);

namespace App\Controllers;

use App\Core\HttpException;
use App\Core\Request;
use App\Core\Response;
use App\Policies\ProfilePolicy;
use App\Policies\WishPolicy;
use App\Services\MediaService;
use App\Services\TeaseService;

/**
 * Páginas públicas das provocações (links mandados pelo WhatsApp).
 * O WhatsApp busca a página sem login para montar a prévia: aqui só sai o que o dono escolheu mandar
 * (nome, título e foto), nunca reserva, preço ou loja. Quem já tem acesso é levado direto ao desejo.
 */
final class TeaseController extends Controller
{
    public const string FALLBACK_IMAGE = '/alista/assets/app_quadrado_512px.png';

    public function show(Request $request): Response
    {
        $svc = $this->c->get(TeaseService::class);
        $token = (string) $request->param('token');
        [$kind, $id] = $svc->parse($token) ?? throw new HttpException(404, 'Este link não existe.');
        $viewer = $this->auth()->accountId();

        if ($kind === 'd') {
            $wish = $svc->publicWish($id);
            if ($wish === null) {
                return $this->gone();
            }
            $policy = $this->c->get(WishPolicy::class);
            if ($viewer !== null && ($policy->canManageWish($viewer, $id) || $policy->canViewAsGiver($viewer, $id))) {
                return Response::redirect('/desejos/' . $id);
            }
            $first = TeaseService::firstName($wish['profile_name']);
            return $this->publicPage('provocar/desejo', [
                'title' => $wish['title'] . ' · lista de ' . $first,
                'noindex' => true,
                'og' => [
                    'title' => $first . ' quer ganhar: ' . $wish['title'],
                    'description' => 'Veja na lista de ' . $first . ' e combine com a família, sem repetir presente.',
                    'image' => $svc->url($wish['media_id'] !== null ? '/p/' . $token . '/imagem' : self::FALLBACK_IMAGE),
                    'url' => $svc->url('/p/' . $token),
                ],
                'wish' => $wish, 'token' => $token, 'first' => $first, 'loggedIn' => $viewer !== null,
            ]);
        }

        $list = $svc->publicList($id);
        if ($list === null) {
            return $this->gone(true);
        }
        if ($viewer !== null) {
            $profiles = $this->c->get(ProfilePolicy::class);
            if ($profiles->isOwnPersonal($viewer, $id)) {
                return Response::redirect('/minha-lista');
            }
            if ($profiles->canViewAsGiver($viewer, $id) || $profiles->canManage($viewer, $id)) {
                return Response::redirect('/familia/perfis/' . $id);
            }
        }
        $first = TeaseService::firstName($list['profile_name']);
        $cover = $svc->listCoverWish($id);
        return $this->publicPage('provocar/lista', [
            'title' => 'Lista de ' . $first,
            'noindex' => true,
            'og' => [
                'title' => 'A lista de presentes de ' . $first,
                'description' => ($list['total'] === 1 ? '1 desejo' : $list['total'] . ' desejos') . '. Escolha o seu e combine com a família, sem repetir presente.',
                'image' => $svc->url($cover !== null ? '/p/' . $svc->token('d', $cover) . '/imagem' : self::FALLBACK_IMAGE),
                'url' => $svc->url('/p/' . $token),
            ],
            'list' => $list, 'first' => $first, 'loggedIn' => $viewer !== null,
        ]);
    }

    /** Foto do desejo para a prévia: JPEG de até 1200 px, que o WhatsApp aceita sempre. */
    public function image(Request $request): Response
    {
        $svc = $this->c->get(TeaseService::class);
        $parsed = $svc->parse((string) $request->param('token'));
        $wish = $parsed !== null && $parsed[0] === 'd' ? $svc->publicWish($parsed[1]) : null;
        if ($wish === null || $wish['media_id'] === null) {
            throw new HttpException(404, 'Imagem não encontrada.');
        }
        $media = $this->c->get(MediaService::class);
        $m = $media->find($wish['media_id']);
        $path = $m !== null ? $media->path($m) : '';
        $bytes = is_file($path) ? (string) file_get_contents($path) : '';
        $jpeg = $bytes !== '' ? self::jpeg($bytes) : null;
        if ($jpeg === null) {
            throw new HttpException(404, 'Imagem não encontrada.');
        }
        return new Response($jpeg, 200, [
            'Content-Type' => 'image/jpeg',
            'Content-Disposition' => 'inline',
            'Cache-Control' => 'public, max-age=3600',
            'X-Robots-Tag' => 'noindex',
        ]);
    }

    /** Página genérica de quem presenteia: não diz o presente, nem de qual lista. */
    public function surprise(Request $request): Response
    {
        $svc = $this->c->get(TeaseService::class);
        return $this->publicPage('provocar/surpresa', [
            'title' => 'Tem surpresa chegando',
            'og' => [
                'title' => 'Tem surpresa chegando 🎁',
                'description' => 'Alguém já escolheu seu presente. Monte sua lista em A Lista e deixe a família acertar sempre.',
                'image' => $svc->url(self::FALLBACK_IMAGE),
                'url' => $svc->url('/surpresa'),
            ],
            'loggedIn' => $this->auth()->accountId() !== null,
        ]);
    }

    private function gone(bool $list = false): Response
    {
        $title = $list ? 'Esta lista não está mais disponível' : 'Este desejo não está mais na lista';
        return $this->publicPage('provocar/indisponivel', ['title' => $title, 'list' => $list, 'noindex' => true], 404);
    }

    private static function jpeg(string $bytes): ?string
    {
        $img = @imagecreatefromstring($bytes);
        if ($img === false) {
            return null;
        }
        $w = imagesx($img);
        $h = imagesy($img);
        $scale = min(1.0, 1200 / max(1, $w));
        $nw = max(1, (int) round($w * $scale));
        $nh = max(1, (int) round($h * $scale));
        $out = imagecreatetruecolor($nw, $nh);
        imagefill($out, 0, 0, (int) imagecolorallocate($out, 255, 255, 255)); // transparência vira branco
        imagecopyresampled($out, $img, 0, 0, 0, 0, $nw, $nh, $w, $h);
        ob_start();
        imagejpeg($out, null, 82);
        return (string) ob_get_clean();
    }
}

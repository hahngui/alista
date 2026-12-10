<?php
declare(strict_types=1);

namespace App\Services;

use App\Core\Database;
use App\Core\HttpException;
use App\Services\Http\SafeHttpClient;

/**
 * Imagens de desejos (PRD 7.1, 20.2): JPEG, PNG ou WebP até 5 MiB, conteúdo validado,
 * reprocessadas com GD (remove EXIF/metadados e qualquer carga embutida), guardadas fora
 * de public e servidas por rota autorizada.
 */
final class MediaService
{
    public const int MAX_BYTES = 5 * 1024 * 1024;
    public const int MAX_SIDE = 2000;
    public const int MAX_GALLERY = 5;
    private const array TYPES = [IMAGETYPE_JPEG => 'image/jpeg', IMAGETYPE_PNG => 'image/png', IMAGETYPE_WEBP => 'image/webp'];

    public function __construct(private Database $db, private string $dir, private ?SafeHttpClient $http = null)
    {
    }

    /** Valida e grava bytes de imagem. Lança MediaRejected com mensagem para o usuário. */
    public function store(int $accountId, string $bytes, string $role = 'gallery', ?string $sourceUrl = null): array
    {
        if ($bytes === '' || strlen($bytes) > self::MAX_BYTES) {
            throw new MediaRejected('Envie uma imagem de até 5 MB.');
        }
        $info = @getimagesizefromstring($bytes);
        if ($info === false || !isset(self::TYPES[$info[2]])) {
            throw new MediaRejected('Use uma imagem JPEG, PNG ou WebP.');
        }
        $finfo = (new \finfo(FILEINFO_MIME_TYPE))->buffer($bytes);
        if ($finfo !== self::TYPES[$info[2]]) {
            throw new MediaRejected('O arquivo não parece ser uma imagem válida.');
        }
        [$w, $h] = $info;
        if ($w < 16 || $h < 16 || $w > 12000 || $h > 12000 || $w * $h > 40_000_000) {
            throw new MediaRejected('Essa imagem tem um tamanho que não conseguimos usar.');
        }
        $img = @imagecreatefromstring($bytes);
        if ($img === false) {
            throw new MediaRejected('Não conseguimos ler essa imagem. Tente outra.');
        }
        $mime = self::TYPES[$info[2]];
        $scale = min(1, self::MAX_SIDE / max($w, $h));
        if ($scale < 1) {
            $nw = max(1, (int) round($w * $scale));
            $nh = max(1, (int) round($h * $scale));
            $dst = imagecreatetruecolor($nw, $nh);
            imagealphablending($dst, false);
            imagesavealpha($dst, true);
            imagecopyresampled($dst, $img, 0, 0, 0, 0, $nw, $nh, $w, $h);
            imagedestroy($img);
            $img = $dst;
            [$w, $h] = [$nw, $nh];
        } else {
            imagesavealpha($img, true);
        }
        ob_start();
        match ($mime) {
            'image/jpeg' => imagejpeg($img, null, 85),
            'image/png' => imagepng($img, null, 6),
            'image/webp' => imagewebp($img, null, 82),
        };
        $clean = (string) ob_get_clean();
        imagedestroy($img);

        $hash = hash('sha256', $clean, true);
        $ext = ['image/jpeg' => 'jpg', 'image/png' => 'png', 'image/webp' => 'webp'][$mime];
        $key = bin2hex(random_bytes(2)) . '/' . bin2hex(random_bytes(16)) . '.' . $ext;
        $path = $this->dir . '/' . $key;
        if (!is_dir(dirname($path)) && !@mkdir(dirname($path), 0770, true) && !is_dir(dirname($path))) {
            throw new \RuntimeException('Pasta de mídia indisponível');
        }
        if (file_put_contents($path, $clean, LOCK_EX) === false) {
            throw new \RuntimeException('Falha ao gravar mídia');
        }
        $id = $this->db->insert(
            'INSERT INTO media (owner_account_id, role, storage_key, mime, width, height, bytes, sha256, source_url) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)',
            [$accountId, $role, $key, $mime, $w, $h, strlen($clean), $hash, $sourceUrl],
        );
        return ['id' => $id, 'mime' => $mime, 'width' => $w, 'height' => $h];
    }

    /** Baixa uma imagem remota pela mesma proteção de rede das páginas (CA-23). */
    public function storeRemote(int $accountId, string $url): ?array
    {
        if ($this->http === null) {
            return null;
        }
        try {
            $res = $this->http->get($url, ['image/jpeg', 'image/png', 'image/webp'], self::MAX_BYTES);
            return $this->store($accountId, $res['body'], 'import', $url);
        } catch (\Throwable) {
            return null; // imagem bloqueada ou inválida: conserva os outros dados
        }
    }

    public function attach(int $mediaId, int $wishId, int $accountId, string $role, int $position = 0): void
    {
        $this->db->run(
            'UPDATE media SET wish_id = ?, role = ?, position = ? WHERE id = ? AND owner_account_id = ? AND deleted_at IS NULL',
            [$wishId, $role, $position, $mediaId, $accountId],
        );
    }

    public function find(int $id): ?array
    {
        return $this->db->one('SELECT * FROM media WHERE id = ? AND deleted_at IS NULL', [$id]);
    }

    public function path(array $media): string
    {
        $key = (string) $media['storage_key'];
        if (!preg_match('#^[0-9a-f]{4}/[0-9a-f]{32}\.(jpg|png|webp)$#', $key)) {
            throw new HttpException(404, 'Imagem não encontrada.');
        }
        return $this->dir . '/' . $key;
    }

    /** @return list<array> */
    public function forWish(int $wishId): array
    {
        return $this->db->all("SELECT id, role, position, width, height FROM media WHERE wish_id = ? AND deleted_at IS NULL AND role IN ('main','gallery') ORDER BY role = 'main' DESC, position, id", [$wishId]);
    }

    public function softDelete(int $mediaId): void
    {
        $m = $this->find($mediaId);
        if ($m === null) {
            return;
        }
        $this->db->run('UPDATE media SET deleted_at = UTC_TIMESTAMP(6), wish_id = NULL WHERE id = ?', [$mediaId]);
        @unlink($this->path($m));
    }
}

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
        // Foto de celular guarda "vire a imagem" nos metadados, que são apagados aqui: gira os pixels antes.
        $turn = $mime === 'image/jpeg' ? [3 => 180, 6 => -90, 8 => 90][self::jpegOrientation($bytes)] ?? 0 : 0;
        if ($turn !== 0 && ($rotated = imagerotate($img, $turn, 0)) !== false) {
            imagedestroy($img);
            $img = $rotated;
            [$w, $h] = [imagesx($img), imagesy($img)];
        }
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

    /** Orientação EXIF (1 a 8) de um JPEG; 1 quando não há. Leitura própria: a extensão exif pode não estar ligada no servidor. */
    public static function jpegOrientation(string $b): int
    {
        $len = strlen($b);
        for ($p = 2; $p + 4 <= $len && $b[$p] === "\xFF";) {
            $marker = ord($b[$p + 1]);
            if ($marker === 0xDA || $marker === 0xD9) {
                break;
            }
            $size = unpack('n', substr($b, $p + 2, 2))[1];
            if ($marker === 0xE1 && substr($b, $p + 4, 6) === "Exif\0\0") {
                $t = substr($b, $p + 10, $size - 8);
                if (strlen($t) < 8) {
                    return 1;
                }
                [$s, $l] = str_starts_with($t, 'II') ? ['v', 'V'] : ['n', 'N'];
                $ifd = unpack($l, substr($t, 4, 4))[1];
                if ($ifd + 2 > strlen($t)) {
                    return 1;
                }
                $n = unpack($s, substr($t, $ifd, 2))[1];
                for ($i = 0; $i < $n; $i++) {
                    $e = substr($t, $ifd + 2 + $i * 12, 12);
                    if (strlen($e) < 12) {
                        return 1;
                    }
                    if (unpack($s, $e)[1] === 0x0112) {
                        $o = unpack($s, substr($e, 8, 2))[1];
                        return $o >= 1 && $o <= 8 ? $o : 1;
                    }
                }
                return 1;
            }
            $p += 2 + max(2, $size);
        }
        return 1;
    }

    /** Copia uma imagem já guardada para outro desejo da mesma conta. Devolve o id novo, ou null se o arquivo sumiu. */
    public function duplicate(int $mediaId, int $accountId): ?int
    {
        $m = $this->find($mediaId);
        $bytes = $m !== null ? @file_get_contents($this->path($m)) : false;
        if ($bytes === false || $bytes === '') {
            return null;
        }
        $key = bin2hex(random_bytes(2)) . '/' . bin2hex(random_bytes(16)) . '.' . pathinfo((string) $m['storage_key'], PATHINFO_EXTENSION);
        $path = $this->dir . '/' . $key;
        if (!is_dir(dirname($path)) && !@mkdir(dirname($path), 0770, true) && !is_dir(dirname($path))) {
            throw new \RuntimeException('Pasta de mídia indisponível');
        }
        if (file_put_contents($path, $bytes, LOCK_EX) === false) {
            throw new \RuntimeException('Falha ao gravar mídia');
        }
        return $this->db->insert(
            'INSERT INTO media (owner_account_id, role, storage_key, mime, width, height, bytes, sha256, source_url) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)',
            [$accountId, 'gallery', $key, $m['mime'], $m['width'], $m['height'], $m['bytes'], $m['sha256'], $m['source_url']],
        );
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

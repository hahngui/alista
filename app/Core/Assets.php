<?php
declare(strict_types=1);

namespace App\Core;

/**
 * Endereço de CSS e JS com a versão do arquivo (?v=). O navegador e o service worker podem guardar o arquivo
 * por muito tempo e, mesmo assim, uma publicação nova vale na primeira visita, sem HTML novo com CSS antigo.
 */
final class Assets
{
    /** @var array<string,string> */
    private static array $urls = [];

    public static function url(string $path): string
    {
        return self::$urls[$path] ??= self::versioned($path);
    }

    private static function versioned(string $path): string
    {
        $file = ALISTA_ROOT . '/public' . $path;
        return is_file($file) ? $path . '?v=' . hash('crc32b', (string) file_get_contents($file)) : $path;
    }
}

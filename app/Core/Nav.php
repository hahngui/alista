<?php
declare(strict_types=1);

namespace App\Core;

/** As cinco áreas do PRD 4.1, na ordem da navegação principal. */
final class Nav
{
    public const array AREAS = [
        ['key' => 'inicio',         'label' => 'Início',         'icon' => 'house', 'href' => '/inicio'],
        ['key' => 'familia',        'label' => 'Família',        'icon' => 'users', 'href' => '/familia'],
        ['key' => 'minha-lista',    'label' => 'Minha lista',    'icon' => 'list',  'href' => '/minha-lista'],
        ['key' => 'vou-presentear', 'label' => 'Vou presentear', 'icon' => 'gift',  'href' => '/vou-presentear'],
        ['key' => 'meu-perfil',     'label' => 'Meu perfil',     'icon' => 'user',  'href' => '/meu-perfil'],
    ];

    /** @return list<array{label:string,icon:string,href:string,current:bool}> */
    public static function items(?string $current): array
    {
        return array_map(static fn (array $a) => [
            'label' => $a['label'], 'icon' => $a['icon'], 'href' => $a['href'], 'current' => $a['key'] === $current,
        ], self::AREAS);
    }
}

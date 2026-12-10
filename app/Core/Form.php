<?php
declare(strict_types=1);

namespace App\Core;

use ALista\UI;

/** Atalhos de formulário para as views (sempre com CSRF). */
final class Form
{
    public static function csrf(string $token): string
    {
        return '<input type="hidden" name="_csrf" value="' . UI::e($token) . '">';
    }

    /**
     * Botão que envia um POST (ação de uma linha só).
     * @param array<string,mixed> $button props de UI::button
     * @param array<string,scalar> $fields campos ocultos extras
     */
    public static function post(string $action, string $csrf, array $button, array $fields = []): string
    {
        $hidden = self::csrf($csrf);
        foreach ($fields as $k => $v) {
            $hidden .= '<input type="hidden" name="' . UI::e($k) . '" value="' . UI::e((string) $v) . '">';
        }
        return '<form method="post" action="' . UI::e($action) . '" class="al-inline-form">' . $hidden
            . UI::button($button + ['type' => 'submit', 'variant' => 'secondary', 'size' => 'compact']) . '</form>';
    }

    /** Data civil curta (dd/mm) do aniversário. */
    public static function birthday(mixed $day, mixed $month): ?string
    {
        if ($day === null || $month === null) {
            return null;
        }
        $months = ['janeiro', 'fevereiro', 'março', 'abril', 'maio', 'junho', 'julho', 'agosto', 'setembro', 'outubro', 'novembro', 'dezembro'];
        return (int) $day . ' de ' . $months[(int) $month - 1];
    }

    /** Data e hora no fuso do app, a partir de UTC do banco. */
    public static function when(?string $utc, string $tz = 'America/Sao_Paulo'): string
    {
        if ($utc === null) {
            return '';
        }
        $d = new \DateTimeImmutable($utc, new \DateTimeZone('UTC'));
        return $d->setTimezone(new \DateTimeZone($tz))->format('d/m/Y \à\s H:i');
    }
}

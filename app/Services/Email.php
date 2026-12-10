<?php
declare(strict_types=1);

namespace App\Services;

/** Normalização e exibição de e-mails. */
final class Email
{
    public static function normalize(?string $email): ?string
    {
        $email = mb_strtolower(trim((string) $email));
        if ($email === '' || mb_strlen($email) > 254 || filter_var($email, FILTER_VALIDATE_EMAIL) === false) {
            return null;
        }
        return $email;
    }

    /** E-mail parcialmente mascarado para administradores (PRD 3.3): "an***@g***.com". */
    public static function mask(string $email): string
    {
        [$user, $domain] = array_pad(explode('@', $email, 2), 2, '');
        $dot = strrpos($domain, '.');
        $host = $dot === false ? $domain : substr($domain, 0, $dot);
        $tld = $dot === false ? '' : substr($domain, $dot);
        $keep = mb_strlen($user) <= 2 ? 1 : 2;
        return mb_substr($user, 0, $keep) . '***@' . mb_substr($host, 0, 1) . '***' . $tld;
    }
}

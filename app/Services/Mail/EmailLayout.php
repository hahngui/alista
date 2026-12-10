<?php
declare(strict_types=1);

namespace App\Services\Mail;

/**
 * HTML de e-mail com a identidade Afeto (design-system/README.md), adaptado a clientes de e-mail:
 * tabelas, CSS inline, bgcolor como reserva, Inter com fallback de sistema, sem SVG (o Gmail não mostra)
 * e modo escuro por media query (Apple Mail, iOS, Outlook) e [data-ogsc] (Outlook.com).
 *
 * Legibilidade para 18 a 83 anos: corpo 18/28, nada abaixo de 15 px, contraste AA ou mais em claro
 * e escuro, botão com 56 px de altura e o endereço por extenso abaixo do botão.
 *
 * Cabeçalho em faixa ameixa com a marca negativa: o PNG tem fundo transparente e a faixa escura
 * fica legível mesmo quando o cliente inverte as cores por conta própria (Gmail no celular).
 */
final class EmailLayout
{
    // Tokens de public/alista/tokens.css.
    private const PLUM = '#572b49';
    private const CREAM = '#fff5eb';
    private const BLUSH = '#f8d8d4';
    private const ACTION = '#b83b32';
    private const SURFACE = '#ffffff';
    private const TEXT = '#29212a';
    private const TEXT_2 = '#6e6069';
    private const BORDER = '#e5dad9';
    private const NEUTRAL = '#f7f1f0';
    private const DARK = '#351b2d';

    private const FONT = "Inter,'Segoe UI',Roboto,'Helvetica Neue',Helvetica,Arial,sans-serif";
    private const MONO = "'SF Mono',Menlo,Consolas,'Liberation Mono','Courier New',monospace";

    public static function render(EmailContent $c, string $title, string $appUrl): string
    {
        $base = rtrim($appUrl, '/');
        $e = static fn (string $s): string => htmlspecialchars($s, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
        $f = self::FONT;

        $body = '';
        if ($c->heading() !== null) {
            $body .= '<h1 class="al-h1" style="margin:0 0 20px;font-family:' . $f . ';font-size:26px;line-height:32px;font-weight:700;letter-spacing:-0.01em;color:' . self::PLUM . ';">' . $e($c->heading()) . '</h1>';
        }
        foreach ($c->blocks() as $b) {
            $body .= match ($b['type']) {
                'p' => '<p class="al-text" style="margin:0 0 20px;font-family:' . $f . ';font-size:18px;line-height:28px;color:' . self::TEXT . ';">' . self::inline((string) $b['text']) . '</p>',
                'note' => '<p class="al-muted" style="margin:0 0 16px;font-family:' . $f . ';font-size:15px;line-height:22px;color:' . self::TEXT_2 . ';">' . self::inline((string) $b['text']) . '</p>',
                'code' => self::code((string) $b['text']),
                'button' => self::button((string) $b['label'], (string) $b['url']),
                default => '',
            };
        }

        $foot = '';
        if ($c->footerNoteText() !== null) {
            $foot .= '<p class="al-muted" style="margin:0 0 12px;">' . $e((string) $c->footerNoteText()) . '</p>';
        }
        if ($c->footerLinks() !== []) {
            $links = array_map(static fn ($l) => '<a class="al-link" href="' . $e($l['url']) . '" style="color:' . self::PLUM . ';text-decoration:underline;">' . $e($l['label']) . '</a>', $c->footerLinks());
            $foot .= '<p style="margin:0 0 12px;">' . implode(' &nbsp;·&nbsp; ', $links) . '</p>';
        }
        $foot .= '<p class="al-muted" style="margin:0;">A Lista · Seu app de desejos e presentes<br><a class="al-link" href="' . $e($base . '/') . '" style="color:' . self::PLUM . ';text-decoration:underline;">' . $e((string) (parse_url($base, PHP_URL_HOST) ?: $base)) . '</a></p>';

        $pre = $c->preheader() ?? '';
        $preheader = $pre === '' ? '' : '<div style="display:none;max-height:0;overflow:hidden;mso-hide:all;font-size:1px;line-height:1px;color:' . self::CREAM . ';opacity:0;">' . $e($pre) . str_repeat('&#8199;&#847; ', 30) . '</div>';
        $logo = $e($base . '/alista/assets/logo_horizontal_negativa_cor_460px.png');
        $fontUrl = $e($base . '/alista/fonts/inter-latin-opsz-normal.woff2');

        return '<!doctype html>
<html lang="pt-BR" xmlns="http://www.w3.org/1999/xhtml" xmlns:v="urn:schemas-microsoft-com:vml" xmlns:o="urn:schemas-microsoft-com:office:office">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width,initial-scale=1">
<meta http-equiv="X-UA-Compatible" content="IE=edge">
<meta name="x-apple-disable-message-reformatting">
<meta name="format-detection" content="telephone=no,date=no,address=no,email=no,url=no">
<meta name="color-scheme" content="light dark">
<meta name="supported-color-schemes" content="light dark">
<title>' . $e($title) . '</title>
<!--[if mso]><noscript><xml><o:OfficeDocumentSettings><o:PixelsPerInch>96</o:PixelsPerInch></o:OfficeDocumentSettings></xml></noscript><style>td,th,p,a,h1{font-family:Arial,sans-serif!important;}</style><![endif]-->
<style>
@font-face{font-family:Inter;font-style:normal;font-weight:100 900;font-display:swap;src:url(' . $fontUrl . ') format("woff2");}
:root{color-scheme:light dark;supported-color-schemes:light dark;}
body{margin:0;padding:0;width:100%!important;-webkit-text-size-adjust:100%;-ms-text-size-adjust:100%;}
table{border-collapse:collapse;mso-table-lspace:0;mso-table-rspace:0;}
img{border:0;outline:none;text-decoration:none;-ms-interpolation-mode:bicubic;}
a{color:' . self::PLUM . ';}
a[x-apple-data-detectors]{color:inherit!important;text-decoration:none!important;}
.al-btn a:hover{background:#9f3129!important;}
@media (max-width:620px){
  .al-pad{padding-left:20px!important;padding-right:20px!important;}
  .al-outer{padding:12px 8px!important;}
  .al-code{font-size:32px!important;letter-spacing:6px!important;}
}
@media (prefers-color-scheme:dark){
  .al-bg{background:#1f1119!important;}
  .al-card{background:' . self::DARK . '!important;border-color:' . self::PLUM . '!important;}
  .al-h1{color:' . self::BLUSH . '!important;}
  .al-text{color:#ffffff!important;}
  .al-muted,.al-foot{color:#e9d9df!important;}
  .al-link{color:' . self::BLUSH . '!important;}
  .al-codebox{background:' . self::PLUM . '!important;border-color:' . self::PLUM . '!important;}
  .al-code{color:#ffffff!important;}
}
[data-ogsc] .al-h1{color:' . self::BLUSH . '!important;}
[data-ogsc] .al-text{color:#ffffff!important;}
[data-ogsc] .al-muted,[data-ogsc] .al-foot{color:#e9d9df!important;}
[data-ogsc] .al-link{color:' . self::BLUSH . '!important;}
[data-ogsc] .al-code{color:#ffffff!important;}
[data-ogsb] .al-bg{background:#1f1119!important;}
[data-ogsb] .al-card{background:' . self::DARK . '!important;}
[data-ogsb] .al-codebox{background:' . self::PLUM . '!important;}
</style>
</head>
<body class="al-bg" style="margin:0;padding:0;background:' . self::CREAM . ';">
' . $preheader . '
<table role="presentation" class="al-bg" width="100%" cellpadding="0" cellspacing="0" border="0" bgcolor="' . self::CREAM . '" style="background:' . self::CREAM . ';">
<tr><td align="center" class="al-outer" style="padding:32px 16px;">
<!--[if mso]><table role="presentation" width="600" cellpadding="0" cellspacing="0" border="0"><tr><td><![endif]-->
<table role="presentation" width="100%" cellpadding="0" cellspacing="0" border="0" style="max-width:600px;width:100%;border-collapse:separate;">
<tr><td bgcolor="' . self::PLUM . '" class="al-pad" style="background:' . self::PLUM . ';border-radius:20px 20px 0 0;padding:28px 40px;">
<a href="' . $e($base . '/') . '" style="text-decoration:none;"><img src="' . $logo . '" width="164" height="48" alt="A Lista" style="display:block;width:164px;height:48px;font-family:' . $f . ';font-size:24px;line-height:48px;font-weight:700;color:#ffffff;"></a>
</td></tr>
<tr><td bgcolor="' . self::SURFACE . '" class="al-card al-pad" style="background:' . self::SURFACE . ';border:1px solid ' . self::BORDER . ';border-top:0;border-radius:0 0 20px 20px;padding:36px 40px 20px;">
' . $body . '
</td></tr>
<tr><td class="al-pad al-foot" style="padding:24px 40px 8px;font-family:' . $f . ';font-size:15px;line-height:22px;color:' . self::TEXT_2 . ';">
' . $foot . '
</td></tr>
</table>
<!--[if mso]></td></tr></table><![endif]-->
</td></tr>
</table>
</body>
</html>';
    }

    /** Texto escapado, quebras preservadas e endereços soltos como link. */
    private static function inline(string $text): string
    {
        $safe = nl2br(htmlspecialchars($text, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8'), false);
        return (string) preg_replace('~(https?://[^\s<]+)~', '<a class="al-link" href="$1" style="color:' . self::PLUM . ';text-decoration:underline;word-break:break-all;">$1</a>', $safe);
    }

    private static function code(string $code): string
    {
        $e = htmlspecialchars($code, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
        return '<table role="presentation" width="100%" cellpadding="0" cellspacing="0" border="0" style="margin:4px 0 24px;border-collapse:separate;"><tr>'
            . '<td align="center" bgcolor="' . self::NEUTRAL . '" class="al-codebox" style="background:' . self::NEUTRAL . ';border:1px solid ' . self::BORDER . ';border-radius:12px;padding:20px 12px;">'
            . '<div class="al-code" style="font-family:' . self::MONO . ';font-size:40px;line-height:48px;font-weight:700;letter-spacing:10px;color:' . self::PLUM . ';">' . $e . '</div>'
            . '</td></tr></table>';
    }

    /** Botão "à prova de Outlook": cor no td e no link, 56 px de altura, endereço por extenso abaixo. */
    private static function button(string $label, string $url): string
    {
        $e = static fn (string $s): string => htmlspecialchars($s, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
        return '<table role="presentation" cellpadding="0" cellspacing="0" border="0" style="margin:4px 0 12px;border-collapse:separate;"><tr>'
            . '<td class="al-btn" align="center" bgcolor="' . self::ACTION . '" style="background:' . self::ACTION . ';border-radius:12px;">'
            . '<a href="' . $e($url) . '" style="display:inline-block;padding:18px 32px;font-family:' . self::FONT . ';font-size:18px;line-height:20px;font-weight:600;color:#ffffff;text-decoration:none;border-radius:12px;">' . $e($label) . '</a>'
            . '</td></tr></table>'
            . '<p class="al-muted" style="margin:0 0 24px;font-family:' . self::FONT . ';font-size:15px;line-height:22px;color:' . self::TEXT_2 . ';">Se o botão não abrir, copie este endereço no navegador:<br>'
            . '<a class="al-link" href="' . $e($url) . '" style="color:' . self::PLUM . ';text-decoration:underline;word-break:break-all;">' . $e($url) . '</a></p>';
    }
}

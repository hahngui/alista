<?php

declare(strict_types=1);

/**
 * A Lista — biblioteca de componentes do design system em PHP puro.
 *
 * Requisitos: PHP 8.1 ou superior (alvo de produção: 8.3). Sem dependências.
 * Cada método recebe um array de props (as mesmas chaves de components/index.d.ts)
 * e devolve uma string de HTML já escapada. Estilos: tokens.css + alista.css.
 * Comportamento (máscaras, abas, diálogo, copiar, toast): alista.js.
 *
 * Privacidade: WishCard nunca mostra estado de reserva para o dono da lista (role = owner),
 * mas a regra precisa ser garantida também no backend, antes de montar os dados.
 */

namespace ALista;

final class UI
{
    public const VERSION = '1.1.0';

    /** @var array{base:string, assets:?string, map:array<string,string>} */
    private static array $config = [
        'base'   => '/alista',
        'assets' => null,
        'map'    => [],
    ];

    private static int $seq = 0;

    /** Ícones de linha (Lucide 0.460.0, ISC) e ilustrações de produto do kit A Lista. */
    public const ICONS = [
        'house' => '<path d="M15 21v-8a1 1 0 0 0-1-1h-4a1 1 0 0 0-1 1v8"/><path d="M3 10a2 2 0 0 1 .709-1.528l7-5.999a2 2 0 0 1 2.582 0l7 5.999A2 2 0 0 1 21 10v9a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2z"/>',
        'heart' => '<path d="M19 14c1.49-1.46 3-3.21 3-5.5A5.5 5.5 0 0 0 16.5 3c-1.76 0-3 .5-4.5 2-1.5-1.5-2.74-2-4.5-2A5.5 5.5 0 0 0 2 8.5c0 2.3 1.5 4.05 3 5.5l7 7Z"/>',
        'users' => '<path d="M16 21v-2a4 4 0 0 0-4-4H6a4 4 0 0 0-4 4v2"/><circle cx="9" cy="7" r="4"/><path d="M22 21v-2a4 4 0 0 0-3-3.87"/><path d="M16 3.13a4 4 0 0 1 0 7.75"/>',
        'plus' => '<path d="M5 12h14"/><path d="M12 5v14"/>',
        'share-2' => '<circle cx="18" cy="5" r="3"/><circle cx="6" cy="12" r="3"/><circle cx="18" cy="19" r="3"/><line x1="8.59" x2="15.42" y1="13.51" y2="17.49"/><line x1="15.41" x2="8.59" y1="6.51" y2="10.49"/>',
        'gift' => '<rect x="3" y="8" width="18" height="4" rx="1"/><path d="M12 8v13"/><path d="M19 12v7a2 2 0 0 1-2 2H7a2 2 0 0 1-2-2v-7"/><path d="M7.5 8a2.5 2.5 0 0 1 0-5A4.8 8 0 0 1 12 8a4.8 8 0 0 1 4.5-5 2.5 2.5 0 0 1 0 5"/>',
        'link' => '<path d="M10 13a5 5 0 0 0 7.54.54l3-3a5 5 0 0 0-7.07-7.07l-1.72 1.71"/><path d="M14 11a5 5 0 0 0-7.54-.54l-3 3a5 5 0 0 0 7.07 7.07l1.71-1.71"/>',
        'check' => '<path d="M20 6 9 17l-5-5"/>',
        'x' => '<path d="M18 6 6 18"/><path d="m6 6 12 12"/>',
        'chevron-right' => '<path d="m9 18 6-6-6-6"/>',
        'chevron-left' => '<path d="m15 18-6-6 6-6"/>',
        'chevron-down' => '<path d="m6 9 6 6 6-6"/>',
        'search' => '<circle cx="11" cy="11" r="8"/><path d="m21 21-4.3-4.3"/>',
        'lock' => '<rect width="18" height="11" x="3" y="11" rx="2" ry="2"/><path d="M7 11V7a5 5 0 0 1 10 0v4"/>',
        'eye' => '<path d="M2.062 12.348a1 1 0 0 1 0-.696 10.75 10.75 0 0 1 19.876 0 1 1 0 0 1 0 .696 10.75 10.75 0 0 1-19.876 0"/><circle cx="12" cy="12" r="3"/>',
        'eye-off' => '<path d="M10.733 5.076a10.744 10.744 0 0 1 11.205 6.575 1 1 0 0 1 0 .696 10.747 10.747 0 0 1-1.444 2.49"/><path d="M14.084 14.158a3 3 0 0 1-4.242-4.242"/><path d="M17.479 17.499a10.75 10.75 0 0 1-15.417-5.151 1 1 0 0 1 0-.696 10.75 10.75 0 0 1 4.446-5.143"/><path d="m2 2 20 20"/>',
        'pencil' => '<path d="M21.174 6.812a1 1 0 0 0-3.986-3.987L3.842 16.174a2 2 0 0 0-.5.83l-1.321 4.352a.5.5 0 0 0 .623.622l4.353-1.32a2 2 0 0 0 .83-.497z"/><path d="m15 5 4 4"/>',
        'trash-2' => '<path d="M3 6h18"/><path d="M19 6v14c0 1-1 2-2 2H7c-1 0-2-1-2-2V6"/><path d="M8 6V4c0-1 1-2 2-2h4c1 0 2 1 2 2v2"/><line x1="10" x2="10" y1="11" y2="17"/><line x1="14" x2="14" y1="11" y2="17"/>',
        'bell' => '<path d="M6 8a6 6 0 0 1 12 0c0 7 3 9 3 9H3s3-2 3-9"/><path d="M10.3 21a1.94 1.94 0 0 0 3.4 0"/>',
        'user' => '<path d="M19 21v-2a4 4 0 0 0-4-4H9a4 4 0 0 0-4 4v2"/><circle cx="12" cy="7" r="4"/>',
        'copy' => '<rect width="14" height="14" x="8" y="8" rx="2" ry="2"/><path d="M4 16c-1.1 0-2-.9-2-2V4c0-1.1.9-2 2-2h10c1.1 0 2 .9 2 2"/>',
        'calendar' => '<path d="M8 2v4"/><path d="M16 2v4"/><rect width="18" height="18" x="3" y="4" rx="2"/><path d="M3 10h18"/>',
        'settings' => '<path d="M12.22 2h-.44a2 2 0 0 0-2 2v.18a2 2 0 0 1-1 1.73l-.43.25a2 2 0 0 1-2 0l-.15-.08a2 2 0 0 0-2.73.73l-.22.38a2 2 0 0 0 .73 2.73l.15.1a2 2 0 0 1 1 1.72v.51a2 2 0 0 1-1 1.74l-.15.09a2 2 0 0 0-.73 2.73l.22.38a2 2 0 0 0 2.73.73l.15-.08a2 2 0 0 1 2 0l.43.25a2 2 0 0 1 1 1.73V20a2 2 0 0 0 2 2h.44a2 2 0 0 0 2-2v-.18a2 2 0 0 1 1-1.73l.43-.25a2 2 0 0 1 2 0l.15.08a2 2 0 0 0 2.73-.73l.22-.39a2 2 0 0 0-.73-2.73l-.15-.08a2 2 0 0 1-1-1.74v-.5a2 2 0 0 1 1-1.74l.15-.09a2 2 0 0 0 .73-2.73l-.22-.38a2 2 0 0 0-2.73-.73l-.15.08a2 2 0 0 1-2 0l-.43-.25a2 2 0 0 1-1-1.73V4a2 2 0 0 0-2-2z"/><circle cx="12" cy="12" r="3"/>',
        'log-out' => '<path d="M9 21H5a2 2 0 0 1-2-2V5a2 2 0 0 1 2-2h4"/><polyline points="16 17 21 12 16 7"/><line x1="21" x2="9" y1="12" y2="12"/>',
        'external-link' => '<path d="M15 3h6v6"/><path d="M10 14 21 3"/><path d="M18 13v6a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2V8a2 2 0 0 1 2-2h6"/>',
        'info' => '<circle cx="12" cy="12" r="10"/><path d="M12 16v-4"/><path d="M12 8h.01"/>',
        'circle-check' => '<circle cx="12" cy="12" r="10"/><path d="m9 12 2 2 4-4"/>',
        'triangle-alert' => '<path d="m21.73 18-8-14a2 2 0 0 0-3.48 0l-8 14A2 2 0 0 0 4 21h16a2 2 0 0 0 1.73-3"/><path d="M12 9v4"/><path d="M12 17h.01"/>',
        'circle-alert' => '<circle cx="12" cy="12" r="10"/><line x1="12" x2="12" y1="8" y2="12"/><line x1="12" x2="12.01" y1="16" y2="16"/>',
        'mail' => '<rect width="20" height="16" x="2" y="4" rx="2"/><path d="m22 7-8.97 5.7a1.94 1.94 0 0 1-2.06 0L2 7"/>',
        'message-circle' => '<path d="M7.9 20A9 9 0 1 0 4 16.1L2 22Z"/>',
        'ellipsis' => '<circle cx="12" cy="12" r="1"/><circle cx="19" cy="12" r="1"/><circle cx="5" cy="12" r="1"/>',
        'list' => '<path d="M3 12h.01"/><path d="M3 18h.01"/><path d="M3 6h.01"/><path d="M8 12h13"/><path d="M8 18h13"/><path d="M8 6h13"/>',
        'image' => '<rect width="18" height="18" x="3" y="3" rx="2" ry="2"/><circle cx="9" cy="9" r="2"/><path d="m21 15-3.086-3.086a2 2 0 0 0-2.828 0L6 21"/>',
        'shopping-bag' => '<path d="M6 2 3 6v14a2 2 0 0 0 2 2h14a2 2 0 0 0 2-2V6l-3-4Z"/><path d="M3 6h18"/><path d="M16 10a4 4 0 0 1-8 0"/>',
        'arrow-left' => '<path d="m12 19-7-7 7-7"/><path d="M19 12H5"/>',
        'filter' => '<polygon points="22 3 2 3 10 12.46 10 19 14 21 14 12.46 22 3"/>',
        'minus' => '<path d="M5 12h14"/>',
        'upload' => '<path d="M21 15v4a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2v-4"/><polyline points="17 8 12 3 7 8"/><line x1="12" x2="12" y1="3" y2="15"/>',
        'trending-down' => '<polyline points="22 17 13.5 8.5 8.5 13.5 2 7"/><polyline points="16 17 22 17 22 11"/>',
        'trending-up' => '<polyline points="22 7 13.5 15.5 8.5 10.5 2 17"/><polyline points="16 7 22 7 22 13"/>',
        'shuffle' => '<path d="m18 14 4 4-4 4"/><path d="m18 2 4 4-4 4"/><path d="M2 18h1.973a4 4 0 0 0 3.3-1.7l5.454-7.6a4 4 0 0 1 3.3-1.7H22"/><path d="M2 6h1.972a4 4 0 0 1 3.6 2.2"/><path d="M22 18h-6.041a4 4 0 0 1-3.3-1.8l-.359-.45"/>',
        'refresh-cw' => '<path d="M3 12a9 9 0 0 1 9-9 9.75 9.75 0 0 1 6.74 2.74L21 8"/><path d="M21 3v5h-5"/><path d="M21 12a9 9 0 0 1-9 9 9.75 9.75 0 0 1-6.74-2.74L3 16"/><path d="M8 16H3v5"/>',
        'clock' => '<circle cx="12" cy="12" r="10"/><polyline points="12 6 12 12 16 14"/>',
        'cloud-off' => '<path d="m2 2 20 20"/><path d="M5.782 5.782A7 7 0 0 0 9 19h8.5a4.5 4.5 0 0 0 1.307-.193"/><path d="M21.532 16.5A4.5 4.5 0 0 0 17.5 10h-1.79A7.008 7.008 0 0 0 10 5.07"/>',
        'users-round' => '<path d="M18 21a8 8 0 0 0-16 0"/><circle cx="10" cy="8" r="5"/><path d="M22 20c0-3.37-2-6.5-4-8a5 5 0 0 0-.45-8.3"/>',
        'message-circle-question' => '<path d="M7.9 20A9 9 0 1 0 4 16.1L2 22Z"/><path d="M9.09 9a3 3 0 0 1 5.83 1c0 2-3 3-3 3"/><path d="M12 17h.01"/>',
        'package-check' => '<path d="m16 16 2 2 4-4"/><path d="M21 10V8a2 2 0 0 0-1-1.73l-7-4a2 2 0 0 0-2 0l-7 4A2 2 0 0 0 3 8v8a2 2 0 0 0 1 1.73l7 4a2 2 0 0 0 2 0l2-1.14"/><path d="m7.5 4.27 9 5.15"/><polyline points="3.29 7 12 12 20.71 7"/><line x1="12" x2="12" y1="22" y2="12"/>',
        'produto-fone' => '<path d="M4 13V10a8 8 0 0 1 16 0v3"/><rect x="3" y="11" width="5" height="9" rx="2"/><rect x="16" y="11" width="5" height="9" rx="2"/>',
        'produto-livro' => '<rect x="5" y="3" width="15" height="18" rx="2"/><path d="M9 3v18m3-12h5m-5 4h5"/>',
        'produto-caneca' => '<path d="M4 8h13v10a3 3 0 0 1-3 3H7a3 3 0 0 1-3-3zM17 10h2a3 3 0 0 1 0 6h-2M8 5V2m5 3V2"/>',
        'produto-presente' => '<rect x="3" y="8" width="18" height="4" rx="1"/><path d="M12 8v13"/><path d="M19 12v7a2 2 0 0 1-2 2H7a2 2 0 0 1-2-2v-7"/><path d="M7.5 8a2.5 2.5 0 0 1 0-5A4.8 8 0 0 1 12 8a4.8 8 0 0 1 4.5-5 2.5 2.5 0 0 1 0 5"/>',
    ];

    /** SVG exatos do brand kit v1.0 (letras em curvas), sem width/height para escalar por CSS. */
    public const LOGOS = [
        'logo_horizontal_cor' => '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 460 135"><g transform="translate(0 0) scale(1)"><g transform="translate(0 0) scale(1)" fill="none" stroke="#E85E50" stroke-width="12" stroke-linecap="round" stroke-linejoin="round"><path d="M24 111 L57 29 Q64 12 71 29 L104 111"/><path d="M64 77 C48 61 31 58 23 68 C9 84 25 99 43 89 C51 85 57 81 64 77 C80 62 97 58 105 68 C119 84 103 99 85 89 C77 85 71 81 64 77"/></g><g fill="#572B49" transform="translate(153 98) scale(0.04345703125 -0.04345703125)"><path d="M9 0H341L449 325H1006L1110 0H1451L928 1490H532ZM532 571 583 725C631 877 677 1029 731 1214C784 1029 830 877 876 725L926 571Z" transform="translate(0 0)"/><path d="" transform="translate(1443 0)"/><path d="M111 0H1096V264H419V1490H111Z" transform="translate(1864 0)"/><path d="M104 0H399V1056H104ZM251 1189C348 1189 419 1256 419 1346C419 1436 348 1503 251 1503C154 1503 83 1436 83 1346C83 1256 154 1189 251 1189Z" transform="translate(2986 0)"/><path d="M543 -26C819 -26 1011 112 1011 323C1011 478 913 570 700 612L500 651C419 668 372 703 372 757C372 820 433 869 534 869C638 869 710 806 712 721H985C979 941 799 1078 526 1078C251 1078 78 946 78 746C78 582 187 478 392 438L577 402C663 385 714 352 714 296C714 231 647 185 538 185C423 185 355 240 344 332H54C72 105 269 -26 543 -26Z" transform="translate(3471 0)"/><path d="M711 1056H495V1344H200V1056H18V825H200V280C200 88 307 0 539 0H711V231H598C518 231 495 254 495 326V825H711Z" transform="translate(4518 0)"/><path d="M427 -18C589 -18 680 46 736 149H740V0H1028V716C1028 942 862 1078 573 1078C283 1078 111 940 98 722H375C382 803 454 859 564 859C672 859 737 805 737 727V720C737 652 669 643 476 624C256 604 64 536 64 298C64 87 216 -18 427 -18ZM509 187C410 187 346 231 346 306C346 390 426 429 527 444C622 459 705 473 739 492V386C739 272 651 187 509 187Z" transform="translate(5255 0)"/></g></g></svg>',
        'logo_horizontal_negativa' => '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 460 135"><g transform="translate(0 0) scale(1)"><g transform="translate(0 0) scale(1)" fill="none" stroke="#FFFFFF" stroke-width="12" stroke-linecap="round" stroke-linejoin="round"><path d="M24 111 L57 29 Q64 12 71 29 L104 111"/><path d="M64 77 C48 61 31 58 23 68 C9 84 25 99 43 89 C51 85 57 81 64 77 C80 62 97 58 105 68 C119 84 103 99 85 89 C77 85 71 81 64 77"/></g><g fill="#FFFFFF" transform="translate(153 98) scale(0.04345703125 -0.04345703125)"><path d="M9 0H341L449 325H1006L1110 0H1451L928 1490H532ZM532 571 583 725C631 877 677 1029 731 1214C784 1029 830 877 876 725L926 571Z" transform="translate(0 0)"/><path d="" transform="translate(1443 0)"/><path d="M111 0H1096V264H419V1490H111Z" transform="translate(1864 0)"/><path d="M104 0H399V1056H104ZM251 1189C348 1189 419 1256 419 1346C419 1436 348 1503 251 1503C154 1503 83 1436 83 1346C83 1256 154 1189 251 1189Z" transform="translate(2986 0)"/><path d="M543 -26C819 -26 1011 112 1011 323C1011 478 913 570 700 612L500 651C419 668 372 703 372 757C372 820 433 869 534 869C638 869 710 806 712 721H985C979 941 799 1078 526 1078C251 1078 78 946 78 746C78 582 187 478 392 438L577 402C663 385 714 352 714 296C714 231 647 185 538 185C423 185 355 240 344 332H54C72 105 269 -26 543 -26Z" transform="translate(3471 0)"/><path d="M711 1056H495V1344H200V1056H18V825H200V280C200 88 307 0 539 0H711V231H598C518 231 495 254 495 326V825H711Z" transform="translate(4518 0)"/><path d="M427 -18C589 -18 680 46 736 149H740V0H1028V716C1028 942 862 1078 573 1078C283 1078 111 940 98 722H375C382 803 454 859 564 859C672 859 737 805 737 727V720C737 652 669 643 476 624C256 604 64 536 64 298C64 87 216 -18 427 -18ZM509 187C410 187 346 231 346 306C346 390 426 429 527 444C622 459 705 473 739 492V386C739 272 651 187 509 187Z" transform="translate(5255 0)"/></g></g></svg>',
        'logo_horizontal_negativa_cor' => '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 460 135"><g transform="translate(0 0) scale(1)"><g transform="translate(0 0) scale(1)" fill="none" stroke="#F8D8D4" stroke-width="12" stroke-linecap="round" stroke-linejoin="round"><path d="M24 111 L57 29 Q64 12 71 29 L104 111"/><path d="M64 77 C48 61 31 58 23 68 C9 84 25 99 43 89 C51 85 57 81 64 77 C80 62 97 58 105 68 C119 84 103 99 85 89 C77 85 71 81 64 77"/></g><g fill="#FFFFFF" transform="translate(153 98) scale(0.04345703125 -0.04345703125)"><path d="M9 0H341L449 325H1006L1110 0H1451L928 1490H532ZM532 571 583 725C631 877 677 1029 731 1214C784 1029 830 877 876 725L926 571Z" transform="translate(0 0)"/><path d="" transform="translate(1443 0)"/><path d="M111 0H1096V264H419V1490H111Z" transform="translate(1864 0)"/><path d="M104 0H399V1056H104ZM251 1189C348 1189 419 1256 419 1346C419 1436 348 1503 251 1503C154 1503 83 1436 83 1346C83 1256 154 1189 251 1189Z" transform="translate(2986 0)"/><path d="M543 -26C819 -26 1011 112 1011 323C1011 478 913 570 700 612L500 651C419 668 372 703 372 757C372 820 433 869 534 869C638 869 710 806 712 721H985C979 941 799 1078 526 1078C251 1078 78 946 78 746C78 582 187 478 392 438L577 402C663 385 714 352 714 296C714 231 647 185 538 185C423 185 355 240 344 332H54C72 105 269 -26 543 -26Z" transform="translate(3471 0)"/><path d="M711 1056H495V1344H200V1056H18V825H200V280C200 88 307 0 539 0H711V231H598C518 231 495 254 495 326V825H711Z" transform="translate(4518 0)"/><path d="M427 -18C589 -18 680 46 736 149H740V0H1028V716C1028 942 862 1078 573 1078C283 1078 111 940 98 722H375C382 803 454 859 564 859C672 859 737 805 737 727V720C737 652 669 643 476 624C256 604 64 536 64 298C64 87 216 -18 427 -18ZM509 187C410 187 346 231 346 306C346 390 426 429 527 444C622 459 705 473 739 492V386C739 272 651 187 509 187Z" transform="translate(5255 0)"/></g></g></svg>',
        'logo_horizontal_mono_ameixa' => '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 460 135"><g transform="translate(0 0) scale(1)"><g transform="translate(0 0) scale(1)" fill="none" stroke="#572B49" stroke-width="12" stroke-linecap="round" stroke-linejoin="round"><path d="M24 111 L57 29 Q64 12 71 29 L104 111"/><path d="M64 77 C48 61 31 58 23 68 C9 84 25 99 43 89 C51 85 57 81 64 77 C80 62 97 58 105 68 C119 84 103 99 85 89 C77 85 71 81 64 77"/></g><g fill="#572B49" transform="translate(153 98) scale(0.04345703125 -0.04345703125)"><path d="M9 0H341L449 325H1006L1110 0H1451L928 1490H532ZM532 571 583 725C631 877 677 1029 731 1214C784 1029 830 877 876 725L926 571Z" transform="translate(0 0)"/><path d="" transform="translate(1443 0)"/><path d="M111 0H1096V264H419V1490H111Z" transform="translate(1864 0)"/><path d="M104 0H399V1056H104ZM251 1189C348 1189 419 1256 419 1346C419 1436 348 1503 251 1503C154 1503 83 1436 83 1346C83 1256 154 1189 251 1189Z" transform="translate(2986 0)"/><path d="M543 -26C819 -26 1011 112 1011 323C1011 478 913 570 700 612L500 651C419 668 372 703 372 757C372 820 433 869 534 869C638 869 710 806 712 721H985C979 941 799 1078 526 1078C251 1078 78 946 78 746C78 582 187 478 392 438L577 402C663 385 714 352 714 296C714 231 647 185 538 185C423 185 355 240 344 332H54C72 105 269 -26 543 -26Z" transform="translate(3471 0)"/><path d="M711 1056H495V1344H200V1056H18V825H200V280C200 88 307 0 539 0H711V231H598C518 231 495 254 495 326V825H711Z" transform="translate(4518 0)"/><path d="M427 -18C589 -18 680 46 736 149H740V0H1028V716C1028 942 862 1078 573 1078C283 1078 111 940 98 722H375C382 803 454 859 564 859C672 859 737 805 737 727V720C737 652 669 643 476 624C256 604 64 536 64 298C64 87 216 -18 427 -18ZM509 187C410 187 346 231 346 306C346 390 426 429 527 444C622 459 705 473 739 492V386C739 272 651 187 509 187Z" transform="translate(5255 0)"/></g></g></svg>',
        'logo_horizontal_mono_preto' => '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 460 135"><g transform="translate(0 0) scale(1)"><g transform="translate(0 0) scale(1)" fill="none" stroke="#161616" stroke-width="12" stroke-linecap="round" stroke-linejoin="round"><path d="M24 111 L57 29 Q64 12 71 29 L104 111"/><path d="M64 77 C48 61 31 58 23 68 C9 84 25 99 43 89 C51 85 57 81 64 77 C80 62 97 58 105 68 C119 84 103 99 85 89 C77 85 71 81 64 77"/></g><g fill="#161616" transform="translate(153 98) scale(0.04345703125 -0.04345703125)"><path d="M9 0H341L449 325H1006L1110 0H1451L928 1490H532ZM532 571 583 725C631 877 677 1029 731 1214C784 1029 830 877 876 725L926 571Z" transform="translate(0 0)"/><path d="" transform="translate(1443 0)"/><path d="M111 0H1096V264H419V1490H111Z" transform="translate(1864 0)"/><path d="M104 0H399V1056H104ZM251 1189C348 1189 419 1256 419 1346C419 1436 348 1503 251 1503C154 1503 83 1436 83 1346C83 1256 154 1189 251 1189Z" transform="translate(2986 0)"/><path d="M543 -26C819 -26 1011 112 1011 323C1011 478 913 570 700 612L500 651C419 668 372 703 372 757C372 820 433 869 534 869C638 869 710 806 712 721H985C979 941 799 1078 526 1078C251 1078 78 946 78 746C78 582 187 478 392 438L577 402C663 385 714 352 714 296C714 231 647 185 538 185C423 185 355 240 344 332H54C72 105 269 -26 543 -26Z" transform="translate(3471 0)"/><path d="M711 1056H495V1344H200V1056H18V825H200V280C200 88 307 0 539 0H711V231H598C518 231 495 254 495 326V825H711Z" transform="translate(4518 0)"/><path d="M427 -18C589 -18 680 46 736 149H740V0H1028V716C1028 942 862 1078 573 1078C283 1078 111 940 98 722H375C382 803 454 859 564 859C672 859 737 805 737 727V720C737 652 669 643 476 624C256 604 64 536 64 298C64 87 216 -18 427 -18ZM509 187C410 187 346 231 346 306C346 390 426 429 527 444C622 459 705 473 739 492V386C739 272 651 187 509 187Z" transform="translate(5255 0)"/></g></g></svg>',
        'logo_vertical_cor' => '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 255 235"><g transform="translate(63 3) scale(1.05)" fill="none" stroke="#E85E50" stroke-width="12" stroke-linecap="round" stroke-linejoin="round"><path d="M24 111 L57 29 Q64 12 71 29 L104 111"/><path d="M64 77 C48 61 31 58 23 68 C9 84 25 99 43 89 C51 85 57 81 64 77 C80 62 97 58 105 68 C119 84 103 99 85 89 C77 85 71 81 64 77"/></g><g fill="#572B49" transform="translate(12 208) scale(0.0341796875 -0.0341796875)"><path d="M9 0H341L449 325H1006L1110 0H1451L928 1490H532ZM532 571 583 725C631 877 677 1029 731 1214C784 1029 830 877 876 725L926 571Z" transform="translate(0 0)"/><path d="" transform="translate(1443 0)"/><path d="M111 0H1096V264H419V1490H111Z" transform="translate(1864 0)"/><path d="M104 0H399V1056H104ZM251 1189C348 1189 419 1256 419 1346C419 1436 348 1503 251 1503C154 1503 83 1436 83 1346C83 1256 154 1189 251 1189Z" transform="translate(2986 0)"/><path d="M543 -26C819 -26 1011 112 1011 323C1011 478 913 570 700 612L500 651C419 668 372 703 372 757C372 820 433 869 534 869C638 869 710 806 712 721H985C979 941 799 1078 526 1078C251 1078 78 946 78 746C78 582 187 478 392 438L577 402C663 385 714 352 714 296C714 231 647 185 538 185C423 185 355 240 344 332H54C72 105 269 -26 543 -26Z" transform="translate(3471 0)"/><path d="M711 1056H495V1344H200V1056H18V825H200V280C200 88 307 0 539 0H711V231H598C518 231 495 254 495 326V825H711Z" transform="translate(4518 0)"/><path d="M427 -18C589 -18 680 46 736 149H740V0H1028V716C1028 942 862 1078 573 1078C283 1078 111 940 98 722H375C382 803 454 859 564 859C672 859 737 805 737 727V720C737 652 669 643 476 624C256 604 64 536 64 298C64 87 216 -18 427 -18ZM509 187C410 187 346 231 346 306C346 390 426 429 527 444C622 459 705 473 739 492V386C739 272 651 187 509 187Z" transform="translate(5255 0)"/></g></svg>',
        'logo_com_descritor' => '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 560 160"><g transform="translate(0 0) scale(1)"><g transform="translate(0 0) scale(1)" fill="none" stroke="#E85E50" stroke-width="12" stroke-linecap="round" stroke-linejoin="round"><path d="M24 111 L57 29 Q64 12 71 29 L104 111"/><path d="M64 77 C48 61 31 58 23 68 C9 84 25 99 43 89 C51 85 57 81 64 77 C80 62 97 58 105 68 C119 84 103 99 85 89 C77 85 71 81 64 77"/></g><g fill="#572B49" transform="translate(153 98) scale(0.04345703125 -0.04345703125)"><path d="M9 0H341L449 325H1006L1110 0H1451L928 1490H532ZM532 571 583 725C631 877 677 1029 731 1214C784 1029 830 877 876 725L926 571Z" transform="translate(0 0)"/><path d="" transform="translate(1443 0)"/><path d="M111 0H1096V264H419V1490H111Z" transform="translate(1864 0)"/><path d="M104 0H399V1056H104ZM251 1189C348 1189 419 1256 419 1346C419 1436 348 1503 251 1503C154 1503 83 1436 83 1346C83 1256 154 1189 251 1189Z" transform="translate(2986 0)"/><path d="M543 -26C819 -26 1011 112 1011 323C1011 478 913 570 700 612L500 651C419 668 372 703 372 757C372 820 433 869 534 869C638 869 710 806 712 721H985C979 941 799 1078 526 1078C251 1078 78 946 78 746C78 582 187 478 392 438L577 402C663 385 714 352 714 296C714 231 647 185 538 185C423 185 355 240 344 332H54C72 105 269 -26 543 -26Z" transform="translate(3471 0)"/><path d="M711 1056H495V1344H200V1056H18V825H200V280C200 88 307 0 539 0H711V231H598C518 231 495 254 495 326V825H711Z" transform="translate(4518 0)"/><path d="M427 -18C589 -18 680 46 736 149H740V0H1028V716C1028 942 862 1078 573 1078C283 1078 111 940 98 722H375C382 803 454 859 564 859C672 859 737 805 737 727V720C737 652 669 643 476 624C256 604 64 536 64 298C64 87 216 -18 427 -18ZM509 187C410 187 346 231 346 306C346 390 426 429 527 444C622 459 705 473 739 492V386C739 272 651 187 509 187Z" transform="translate(5255 0)"/></g><text x="155" y="132" font-family="Inter, Arial, sans-serif" font-weight="500" font-size="22" fill="#572B49">Seu app de desejos e presentes.</text></g></svg>',
        'simbolo_cor' => '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 128 128"><g transform="translate(0 0) scale(1)" fill="none" stroke="#E85E50" stroke-width="12" stroke-linecap="round" stroke-linejoin="round"><path d="M24 111 L57 29 Q64 12 71 29 L104 111"/><path d="M64 77 C48 61 31 58 23 68 C9 84 25 99 43 89 C51 85 57 81 64 77 C80 62 97 58 105 68 C119 84 103 99 85 89 C77 85 71 81 64 77"/></g></svg>',
        'simbolo_negativa' => '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 128 128"><g transform="translate(0 0) scale(1)" fill="none" stroke="#FFFFFF" stroke-width="12" stroke-linecap="round" stroke-linejoin="round"><path d="M24 111 L57 29 Q64 12 71 29 L104 111"/><path d="M64 77 C48 61 31 58 23 68 C9 84 25 99 43 89 C51 85 57 81 64 77 C80 62 97 58 105 68 C119 84 103 99 85 89 C77 85 71 81 64 77"/></g></svg>',
        'simbolo_negativa_cor' => '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 128 128"><g transform="translate(0 0) scale(1)" fill="none" stroke="#F8D8D4" stroke-width="12" stroke-linecap="round" stroke-linejoin="round"><path d="M24 111 L57 29 Q64 12 71 29 L104 111"/><path d="M64 77 C48 61 31 58 23 68 C9 84 25 99 43 89 C51 85 57 81 64 77 C80 62 97 58 105 68 C119 84 103 99 85 89 C77 85 71 81 64 77"/></g></svg>',
        'simbolo_mono_ameixa' => '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 128 128"><g transform="translate(0 0) scale(1)" fill="none" stroke="#572B49" stroke-width="12" stroke-linecap="round" stroke-linejoin="round"><path d="M24 111 L57 29 Q64 12 71 29 L104 111"/><path d="M64 77 C48 61 31 58 23 68 C9 84 25 99 43 89 C51 85 57 81 64 77 C80 62 97 58 105 68 C119 84 103 99 85 89 C77 85 71 81 64 77"/></g></svg>',
        'simbolo_mono_preto' => '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 128 128"><g transform="translate(0 0) scale(1)" fill="none" stroke="#161616" stroke-width="12" stroke-linecap="round" stroke-linejoin="round"><path d="M24 111 L57 29 Q64 12 71 29 L104 111"/><path d="M64 77 C48 61 31 58 23 68 C9 84 25 99 43 89 C51 85 57 81 64 77 C80 62 97 58 105 68 C119 84 103 99 85 89 C77 85 71 81 64 77"/></g></svg>',
        'simbolo_micro' => '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 128 128"><g transform="translate(0 0) scale(1)" fill="none" stroke="#572B49" stroke-width="15" stroke-linecap="round" stroke-linejoin="round"><path d="M24 111 L57 29 Q64 12 71 29 L104 111"/><path d="M25 78 Q43 61 64 78 Q85 95 103 78 M25 78 Q43 95 64 78 Q85 61 103 78"/></g></svg>',
    ];

    private const LOGO_FILES = [
        'horizontal' => ['cor' => 'logo_horizontal_cor', 'negativa' => 'logo_horizontal_negativa', 'negativa-cor' => 'logo_horizontal_negativa_cor', 'mono-ameixa' => 'logo_horizontal_mono_ameixa', 'mono-preto' => 'logo_horizontal_mono_preto'],
        'vertical'   => ['cor' => 'logo_vertical_cor'],
        'descritor'  => ['cor' => 'logo_com_descritor'],
        'simbolo'    => ['cor' => 'simbolo_cor', 'negativa' => 'simbolo_negativa', 'negativa-cor' => 'simbolo_negativa_cor', 'mono-ameixa' => 'simbolo_mono_ameixa', 'mono-preto' => 'simbolo_mono_preto'],
        'micro'      => ['cor' => 'simbolo_micro', 'mono-ameixa' => 'simbolo_micro'],
    ];

    /* ================================================================ base */

    /**
     * base:   URL pública da pasta com tokens.css, alista.css, alista.js e fonts/
     * assets: URL pública da pasta de arquivos de marca (padrão: base/assets)
     * map:    nome de arquivo => URL, para casos específicos (CDN, blob)
     */
    public static function configure(array $config): void
    {
        self::$config = array_replace(self::$config, $config);
    }

    public static function e(string|int|float|null $value): string
    {
        return htmlspecialchars((string) ($value ?? ''), ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
    }

    /** Monta atributos; null/false omitem, true vira atributo booleano. */
    public static function attrs(array $attrs): string
    {
        $out = '';
        foreach ($attrs as $name => $value) {
            if ($value === null || $value === false) {
                continue;
            }
            $out .= $value === true
                ? ' ' . self::e($name)
                : ' ' . self::e($name) . '="' . self::e(is_bool($value) ? ($value ? 'true' : 'false') : $value) . '"';
        }
        return $out;
    }

    public static function asset(string $file): string
    {
        if (isset(self::$config['map'][$file])) {
            return self::$config['map'][$file];
        }
        $dir = self::$config['assets'] ?? rtrim(self::$config['base'], '/') . '/assets';
        return rtrim($dir, '/') . '/' . rawurlencode($file);
    }

    public static function id(string $prefix = 'al'): string
    {
        return $prefix . '-' . (++self::$seq);
    }

    private static function cls(?string ...$classes): string
    {
        return implode(' ', array_filter($classes, static fn ($c) => $c !== null && $c !== ''));
    }

    private static function extra(array $p): array
    {
        return is_array($p['attrs'] ?? null) ? $p['attrs'] : [];
    }

    /** Tags do <head>: fonte, CSS, favicons, cor do navegador e o JS (defer). */
    public static function head(array $p = []): string
    {
        $b = rtrim(self::$config['base'], '/');
        // version: função opcional que devolve o endereço com a versão do arquivo (App\Core\Assets).
        $v = self::$config['version'] ?? static fn (string $url): string => $url;
        $tags = [
            '<link rel="preload" href="' . self::e($b . '/fonts/inter-latin-opsz-normal.woff2') . '" as="font" type="font/woff2" crossorigin>',
            '<link rel="stylesheet" href="' . self::e($v($b . '/tokens.css')) . '">',
            '<link rel="stylesheet" href="' . self::e($v($b . '/alista.css')) . '">',
            '<link rel="icon" href="' . self::e(self::asset('favicon.svg')) . '" type="image/svg+xml">',
            '<link rel="icon" href="' . self::e(self::asset('favicon_32px.png')) . '" sizes="32x32" type="image/png">',
            '<link rel="apple-touch-icon" href="' . self::e(self::asset('app_quadrado_180px.png')) . '">',
            '<meta name="theme-color" content="#572B49">',
            '<meta name="apple-mobile-web-app-title" content="A Lista">',
        ];
        if ($p['script'] ?? true) {
            $tags[] = '<script src="' . self::e($v($b . '/alista.js')) . '" defer></script>';
        }
        return implode("\n", $tags) . "\n";
    }

    /* ================================================================ marca e ícones */

    /** Ícone de linha 24 px. Sem label = decorativo (aria-hidden). */
    public static function icon(string $name, array $p = []): string
    {
        $inner = self::ICONS[$name] ?? throw new \InvalidArgumentException('Ícone desconhecido: ' . $name);
        $size = (int) ($p['size'] ?? 24);
        $label = $p['label'] ?? null;
        $a = [
            'class' => self::cls('al-icon', $p['class'] ?? null),
            'width' => $size, 'height' => $size, 'viewBox' => '0 0 24 24',
            'fill' => 'none', 'stroke' => 'currentColor', 'stroke-width' => $p['stroke'] ?? 2,
            'stroke-linecap' => 'round', 'stroke-linejoin' => 'round',
        ];
        $a += $label !== null ? ['role' => 'img', 'aria-label' => $label] : ['aria-hidden' => 'true', 'focusable' => 'false'];
        return '<svg' . self::attrs($a) . '>' . $inner . '</svg>';
    }

    /**
     * Marca A Lista. layout: horizontal | vertical | descritor | simbolo | micro.
     * tone: cor | negativa | negativa-cor | mono-ameixa | mono-preto (nem todo layout tem todos).
     */
    public static function logo(array $p = []): string
    {
        $layout = $p['layout'] ?? 'horizontal';
        $tone = $p['tone'] ?? 'cor';
        $file = self::LOGO_FILES[$layout][$tone]
            ?? throw new \InvalidArgumentException("Combinação de marca inexistente: {$layout}/{$tone}");
        $label = array_key_exists('label', $p) ? $p['label'] : 'A Lista';
        $class = self::cls('al-logo', 'al-logo--' . $layout, $p['class'] ?? null);
        $style = isset($p['width']) ? 'width:' . (is_numeric($p['width']) ? $p['width'] . 'px' : $p['width']) : null;

        if (!($p['inline'] ?? true)) {
            return '<img' . self::attrs(['class' => $class, 'src' => self::asset($file . '.svg'), 'alt' => $label ?? '', 'style' => $style]) . '>';
        }
        $a = ['class' => $class, 'style' => $style] + ($label ? ['role' => 'img', 'aria-label' => $label] : ['aria-hidden' => 'true']) + ['focusable' => 'false'];
        return preg_replace('/^<svg\b/', '<svg' . self::attrs($a), self::LOGOS[$file], 1);
    }

    /* ================================================================ ações */

    public static function button(array $p): string
    {
        $variant = $p['variant'] ?? 'primary';
        $class = self::cls('al-btn', 'al-btn--' . $variant, ($p['size'] ?? 'md') === 'compact' ? 'al-btn--compact' : null, !empty($p['block']) ? 'al-btn--block' : null, $p['class'] ?? null);
        $inner = (isset($p['icon']) ? self::icon($p['icon']) : '') . '<span>' . self::e($p['label'] ?? '') . '</span>'
            . (isset($p['iconEnd']) ? self::icon($p['iconEnd']) : '');
        if (isset($p['href'])) {
            $a = ['class' => $class, 'href' => $p['href']] + (!empty($p['disabled']) ? ['aria-disabled' => 'true', 'tabindex' => '-1'] : []);
            return '<a' . self::attrs($a + self::extra($p)) . '>' . $inner . '</a>';
        }
        $a = ['class' => $class, 'type' => $p['type'] ?? 'button', 'name' => $p['name'] ?? null, 'value' => $p['value'] ?? null, 'disabled' => !empty($p['disabled'])];
        return '<button' . self::attrs($a + self::extra($p)) . '>' . $inner . '</button>';
    }

    public static function iconButton(array $p): string
    {
        $variant = $p['variant'] ?? 'plain';
        $a = [
            'class' => self::cls('al-iconbtn', $variant !== 'plain' ? 'al-iconbtn--' . $variant : null, $p['class'] ?? null),
            'type' => $p['type'] ?? 'button',
            'aria-label' => $p['label'] ?? throw new \InvalidArgumentException('iconButton precisa de label'),
            'aria-pressed' => isset($p['pressed']) ? ($p['pressed'] ? 'true' : 'false') : null,
            'data-al-toggle' => isset($p['pressed']) ? 'multi' : null,
        ];
        return '<button' . self::attrs($a + self::extra($p)) . '>' . self::icon($p['icon']) . '</button>';
    }

    public static function link(array $p): string
    {
        $chevron = $p['chevron'] ?? true;
        return '<a' . self::attrs(['class' => self::cls('al-link', $p['class'] ?? null), 'href' => $p['href'] ?? '#'] + self::extra($p)) . '>'
            . self::e($p['label'] ?? '') . ($chevron ? self::icon('chevron-right') : '') . '</a>';
    }

    public static function favoriteButton(array $p): string
    {
        return '<button' . self::attrs([
            'class' => self::cls('al-fav', $p['class'] ?? null), 'type' => 'button',
            'aria-pressed' => !empty($p['pressed']) ? 'true' : 'false',
            'aria-label' => 'Favoritar ' . ($p['itemName'] ?? 'desejo'),
            'data-al-toggle' => 'multi', 'name' => $p['name'] ?? null, 'value' => $p['value'] ?? null,
        ] + self::extra($p)) . '>' . self::icon('heart') . '</button>';
    }

    /* ================================================================ formulários */

    private const MASK_DEFAULTS = [
        'moeda'    => ['inputmode' => 'decimal', 'placeholder' => 'R$ 0,00', 'maxlength' => 20],
        'data'     => ['inputmode' => 'numeric', 'placeholder' => 'dd/mm/aaaa', 'maxlength' => 10],
        'hora'     => ['inputmode' => 'numeric', 'placeholder' => '00:00', 'maxlength' => 5],
        'telefone' => ['inputmode' => 'tel', 'placeholder' => '+55 (00) 00000-0000', 'maxlength' => 20, 'autocomplete' => 'tel'],
        'cep'      => ['inputmode' => 'numeric', 'placeholder' => '00000-000', 'maxlength' => 9, 'autocomplete' => 'postal-code'],
        'cpf-cnpj' => ['inputmode' => 'text', 'placeholder' => 'CPF ou CNPJ', 'maxlength' => 18, 'autocapitalize' => 'characters'],
        'cartao'   => ['inputmode' => 'numeric', 'placeholder' => '0000 0000 0000 0000', 'maxlength' => 23, 'autocomplete' => 'cc-number'],
    ];

    /** Rótulo + ajuda/erro em volta de um controle. */
    private static function field(array $p, string $id, string $control, ?string $after = null): string
    {
        $help = $p['help'] ?? null;
        $error = $p['error'] ?? null;
        $label = self::e($p['label'] ?? '') . (!empty($p['optional']) ? ' <span class="al-label__opt">(opcional)</span>' : '');
        $out = '<div class="' . self::cls('al-field', $error ? 'al-field--error' : null, $p['class'] ?? null) . '">'
            . '<label class="al-label" for="' . self::e($id) . '">' . $label . '</label>' . $control;
        if ($error) {
            $out .= '<p class="al-error" id="' . self::e($id) . '-msg">' . self::icon('circle-alert') . '<span>' . self::e($error) . '</span></p>';
        } elseif ($help || $after) {
            $out .= $after ?? '<p class="al-help" id="' . self::e($id) . '-msg">' . self::e($help) . '</p>';
        }
        return $out . '</div>';
    }

    private static function described(array $p, string $id): ?string
    {
        return (!empty($p['error']) || !empty($p['help']) || !empty($p['maxlength'])) ? $id . '-msg' : null;
    }

    public static function textField(array $p): string
    {
        $id = $p['id'] ?? self::id('campo');
        $mask = $p['mask'] ?? null;
        $defaults = $mask ? (self::MASK_DEFAULTS[$mask] ?? throw new \InvalidArgumentException('Máscara desconhecida: ' . $mask)) : [];
        $value = $p['value'] ?? null;
        if ($mask && $value !== null && $value !== '') {
            $value = Mask::apply($mask, $value);
        }
        $a = [
            'class' => 'al-input', 'id' => $id, 'name' => $p['name'] ?? null, 'type' => $p['type'] ?? 'text',
            'value' => $value, 'placeholder' => $p['placeholder'] ?? ($defaults['placeholder'] ?? null),
            'inputmode' => $p['inputmode'] ?? ($defaults['inputmode'] ?? null),
            'autocomplete' => $p['autocomplete'] ?? ($defaults['autocomplete'] ?? null),
            'autocapitalize' => $defaults['autocapitalize'] ?? null,
            'maxlength' => $p['maxlength'] ?? ($defaults['maxlength'] ?? null),
            'data-mask' => $mask, 'required' => !empty($p['required']), 'disabled' => !empty($p['disabled']), 'readonly' => !empty($p['readonly']),
            'aria-invalid' => !empty($p['error']) ? 'true' : null,
            'aria-describedby' => (!empty($p['error']) || !empty($p['help'])) ? $id . '-msg' : null,
        ];
        return self::field($p, $id, '<input' . self::attrs($a + self::extra($p)) . '>');
    }

    public static function textArea(array $p): string
    {
        $id = $p['id'] ?? self::id('texto');
        $max = $p['maxlength'] ?? null;
        $a = [
            'class' => 'al-textarea', 'id' => $id, 'name' => $p['name'] ?? null, 'rows' => $p['rows'] ?? 4,
            'placeholder' => $p['placeholder'] ?? null, 'maxlength' => $max, 'required' => !empty($p['required']),
            'aria-invalid' => !empty($p['error']) ? 'true' : null, 'aria-describedby' => self::described($p, $id),
            'data-al-count' => $max ? $id . '-count' : null,
        ];
        $after = null;
        if ($max && empty($p['error'])) {
            $after = '<div class="al-field__row" id="' . self::e($id) . '-msg"><p class="al-help">' . self::e($p['help'] ?? '') . '</p>'
                . '<span class="al-count" id="' . self::e($id) . '-count">' . mb_strlen((string) ($p['value'] ?? '')) . '/' . (int) $max . '</span></div>';
        }
        return self::field($p, $id, '<textarea' . self::attrs($a + self::extra($p)) . '>' . self::e($p['value'] ?? '') . '</textarea>', $after);
    }

    /** options: [valor => rótulo] ou lista de rótulos. */
    public static function select(array $p): string
    {
        $id = $p['id'] ?? self::id('opcao');
        $opts = '';
        if (isset($p['placeholder'])) {
            $opts .= '<option value=""' . (($p['value'] ?? '') === '' ? ' selected' : '') . ' disabled>' . self::e($p['placeholder']) . '</option>';
        }
        $isList = array_is_list($p['options'] ?? []);
        foreach ($p['options'] ?? [] as $value => $label) {
            $value = $isList ? $label : $value;
            $opts .= '<option' . self::attrs(['value' => $value, 'selected' => (string) ($p['value'] ?? '') === (string) $value]) . '>' . self::e($label) . '</option>';
        }
        $a = [
            'class' => 'al-select', 'id' => $id, 'name' => $p['name'] ?? null, 'required' => !empty($p['required']), 'disabled' => !empty($p['disabled']),
            'aria-invalid' => !empty($p['error']) ? 'true' : null, 'aria-describedby' => self::described($p, $id),
        ];
        return self::field($p, $id, '<select' . self::attrs($a + self::extra($p)) . '>' . $opts . '</select>');
    }

    public static function checkbox(array $p): string
    {
        $id = $p['id'] ?? self::id('marcar');
        $a = ['type' => 'checkbox', 'id' => $id, 'name' => $p['name'] ?? null, 'value' => $p['value'] ?? '1', 'checked' => !empty($p['checked']),
            'disabled' => !empty($p['disabled']), 'aria-describedby' => !empty($p['help']) ? $id . '-msg' : null];
        return '<label class="' . self::cls('al-check', $p['class'] ?? null) . '"><input' . self::attrs($a + self::extra($p)) . '>'
            . '<span class="al-check__label">' . self::e($p['label'] ?? '') . '</span>'
            . (!empty($p['help']) ? '<span class="al-help" id="' . self::e($id) . '-msg">' . self::e($p['help']) . '</span>' : '') . '</label>';
    }

    public static function switch(array $p): string
    {
        $id = $p['id'] ?? self::id('chave');
        $a = ['type' => 'checkbox', 'role' => 'switch', 'id' => $id, 'name' => $p['name'] ?? null, 'value' => $p['value'] ?? '1',
            'checked' => !empty($p['checked']), 'disabled' => !empty($p['disabled']), 'aria-describedby' => !empty($p['help']) ? $id . '-msg' : null];
        return '<label class="' . self::cls('al-switch', $p['class'] ?? null) . '"><span class="al-switch__text"><span class="al-switch__label">' . self::e($p['label'] ?? '') . '</span>'
            . (!empty($p['help']) ? '<span class="al-help" id="' . self::e($id) . '-msg">' . self::e($p['help']) . '</span>' : '') . '</span>'
            . '<input' . self::attrs($a + self::extra($p)) . '></label>';
    }

    /** Campo somente leitura com botão Copiar (alista.js copia e mostra toast). */
    public static function shareLink(array $p): string
    {
        $id = $p['id'] ?? self::id('link');
        $input = '<div class="al-share"><input' . self::attrs(['class' => 'al-input', 'id' => $id, 'type' => 'text', 'value' => $p['url'] ?? '', 'readonly' => true,
                'aria-describedby' => !empty($p['help']) ? $id . '-msg' : null]) . '>'
            . self::button(['label' => $p['buttonLabel'] ?? 'Copiar', 'variant' => 'secondary', 'icon' => 'copy', 'attrs' => ['data-al-copy' => $id, 'data-al-copied' => $p['copiedMessage'] ?? 'Link copiado.']])
            . '</div>';
        return self::field(['label' => $p['label'] ?? 'Link do convite', 'help' => $p['help'] ?? null, 'class' => $p['class'] ?? null], $id, $input);
    }

    /* ================================================================ seleção */

    /** Chip alternável. Em grupo: chips(). */
    public static function chip(array $p): string
    {
        return '<button' . self::attrs([
            'class' => self::cls('al-chip', $p['class'] ?? null), 'type' => 'button',
            'aria-pressed' => !empty($p['selected']) ? 'true' : 'false',
            'data-al-toggle' => ($p['single'] ?? false) ? 'single' : 'multi',
            'name' => $p['name'] ?? null, 'value' => $p['value'] ?? null,
        ] + self::extra($p)) . '>' . (isset($p['icon']) ? self::icon($p['icon']) : '') . self::e($p['label'] ?? '') . '</button>';
    }

    /** items: lista de props de chip; single = só um selecionado por vez. */
    public static function chips(array $p): string
    {
        $out = '';
        foreach ($p['items'] ?? [] as $item) {
            $out .= self::chip($item + ['single' => $p['single'] ?? false]);
        }
        return '<div class="al-chips" role="group" aria-label="' . self::e($p['label'] ?? 'Filtros') . '">' . $out . '</div>';
    }

    /** items: [['label' => ..., 'content' => html, 'selected' => bool], ...] */
    public static function tabs(array $p): string
    {
        $base = $p['id'] ?? self::id('abas');
        $items = $p['items'] ?? [];
        $sel = 0;
        foreach ($items as $i => $it) {
            if (!empty($it['selected'])) { $sel = $i; }
        }
        $list = $panels = '';
        foreach ($items as $i => $it) {
            $on = $i === $sel;
            $list .= '<button' . self::attrs(['class' => 'al-tab', 'type' => 'button', 'role' => 'tab', 'id' => "$base-tab-$i", 'aria-controls' => "$base-panel-$i", 'aria-selected' => $on ? 'true' : 'false', 'tabindex' => $on ? '0' : '-1']) . '>' . self::e($it['label']) . '</button>';
            $panels .= '<div' . self::attrs(['class' => 'al-tabs__panel', 'role' => 'tabpanel', 'id' => "$base-panel-$i", 'aria-labelledby' => "$base-tab-$i", 'tabindex' => '0', 'hidden' => !$on]) . '>' . ($it['content'] ?? '') . '</div>';
        }
        return '<div class="al-tabs"><div class="al-tabs__list" role="tablist" aria-label="' . self::e($p['label'] ?? 'Seções') . '">' . $list . '</div>' . $panels . '</div>';
    }

    /* ================================================================ feedback */

    private const TONE_ICON = ['info' => 'info', 'success' => 'circle-check', 'warning' => 'triangle-alert', 'error' => 'circle-alert'];

    public static function alert(array $p): string
    {
        $tone = $p['tone'] ?? 'info';
        $role = in_array($tone, ['error', 'warning'], true) ? 'alert' : 'status';
        $out = '<div' . self::attrs(['class' => self::cls('al-alert', $tone !== 'info' ? 'al-alert--' . $tone : null, $p['class'] ?? null), 'role' => $role] + self::extra($p)) . '>'
            . self::icon(self::TONE_ICON[$tone] ?? 'info') . '<div>';
        if (!empty($p['title'])) {
            $out .= '<p class="al-alert__title">' . self::e($p['title']) . '</p>';
        }
        $out .= '<p class="al-alert__text">' . self::e($p['message'] ?? '') . '</p></div>';
        if (!empty($p['dismissible'])) {
            $out .= self::iconButton(['icon' => 'x', 'label' => 'Fechar aviso', 'attrs' => ['data-al-dismiss' => true]]);
        }
        return $out . '</div>';
    }

    /** Toast vindo do servidor (ex.: mensagem flash). Para avisos no navegador: ALista.toast(). */
    public static function toast(array $p): string
    {
        $tone = $p['tone'] ?? 'neutral';
        $icon = ['success' => 'circle-check', 'error' => 'circle-alert'][$tone] ?? null;
        // Aviso com ação fica até a pessoa fechar; erro passa para o topo da página; o resto some sozinho (app.js).
        $autohide = $tone !== 'error' && !isset($p['action']) ? ' data-al-autohide' : '';
        return '<div class="al-toast" role="' . ($tone === 'error' ? 'alert' : 'status') . '"' . $autohide . ($tone === 'error' ? ' data-al-error' : '') . '>' . ($icon ? self::icon($icon) : '') . '<span class="al-toast__text">' . self::e($p['message'] ?? '') . '</span>'
            . (isset($p['action']) ? self::link(['label' => $p['action']['label'], 'href' => $p['action']['href'] ?? '#', 'chevron' => false]) : '')
            . self::iconButton(['icon' => 'x', 'label' => 'Fechar aviso', 'attrs' => ['data-al-dismiss' => true]]) . '</div>';
    }

    /** Região de toasts. inline = dentro do fluxo (para previews); padrão = fixa no rodapé da tela. */
    public static function toastRegion(array $p = []): string
    {
        $items = '';
        foreach ($p['items'] ?? [] as $t) {
            $items .= self::toast($t);
        }
        return '<div class="' . self::cls('al-root', 'al-toasts', !empty($p['inline']) ? 'al-toasts--inline' : null) . '" aria-live="polite">' . $items . '</div>';
    }

    /**
     * Diálogo de confirmação (<dialog> nativo). Abra com data-al-dialog-open="id" ou ALista.open(id).
     * confirm: props de botão (type=submit dentro de form method=dialog quando action ausente).
     */
    public static function dialog(array $p): string
    {
        $id = $p['id'] ?? self::id('dialogo');
        $titleId = $id . '-titulo';
        $confirm = ($p['confirm'] ?? []) + ['label' => 'Confirmar', 'variant' => 'primary'];
        $cancel = $p['cancelLabel'] ?? 'Cancelar';
        $body = '<div class="al-dialog__body"><h2 class="al-dialog__title" id="' . self::e($titleId) . '">' . self::e($p['title'] ?? '') . '</h2>'
            . (isset($p['text']) ? '<p class="al-dialog__text">' . self::e($p['text']) . '</p>' : '') . ($p['content'] ?? '') . '</div>';
        $actions = '<div class="al-dialog__actions">'
            . self::button(['label' => $cancel, 'variant' => 'secondary', 'attrs' => ['data-al-dialog-close' => 'cancel']])
            . self::button($confirm + ['type' => 'submit', 'value' => 'confirm']) . '</div>';
        $form = '<form method="' . (isset($p['action']) ? 'post' : 'dialog') . '"' . (isset($p['action']) ? ' action="' . self::e($p['action']) . '"' : '') . '>'
            . ($p['hidden'] ?? '') . $body . $actions . '</form>';
        $a = ['class' => self::cls('al-dialog', $p['class'] ?? null), 'id' => $id, 'aria-labelledby' => $titleId, 'open' => !empty($p['open']), 'data-al-light-dismiss' => true];
        return '<dialog' . self::attrs($a + self::extra($p)) . '>' . $form . '</dialog>';
    }

    public static function skeletonCard(array $p = []): string
    {
        $one = '<div class="al-card" aria-hidden="true"><span class="al-skeleton al-skeleton--thumb"></span><div class="al-card__body">'
            . '<span class="al-skeleton al-skeleton--line"></span><span class="al-skeleton al-skeleton--line al-skeleton--short"></span><span class="al-skeleton al-skeleton--btn"></span></div></div>';
        return '<div class="al-list" role="status" aria-label="' . self::e($p['label'] ?? 'Carregando desejos') . '">' . str_repeat($one, max(1, (int) ($p['count'] ?? 3))) . '</div>';
    }

    /* ================================================================ privacidade e lista */

    /** Etapa do compromisso de quem reservou (PRD 8.2). Para os outros familiares, todas viram "Já foi escolhido". */
    private const STAGES = [
        'reserved'  => ['Reservado por você', 'gift'],
        'bought'    => ['Você marcou como comprado', 'shopping-bag'],
        'delivered' => ['Você marcou como entregue', 'package-check'],
    ];

    /**
     * state: chosen ("Já foi escolhido") | mine (compromisso de quem vê). Nunca para o dono da lista.
     * stage (só mine): reserved | bought | delivered. units: quantas unidades são suas (mostra "2 unidades").
     */
    public static function reservationState(array $p): string
    {
        $mine = ($p['state'] ?? 'chosen') === 'mine';
        [$text, $icon] = $mine ? (self::STAGES[$p['stage'] ?? 'reserved'] ?? self::STAGES['reserved']) : ['Já foi escolhido', 'check'];
        $units = (int) ($p['units'] ?? 1);
        if ($mine && $units > 1) {
            $text .= ' · ' . $units . ' unidades';
        }
        return '<span class="' . self::cls('al-state', $mine ? 'al-state--mine' : null, $p['class'] ?? null) . '">'
            . (($p['icon'] ?? $mine && isset($p['stage'])) ? self::icon($icon) : '')
            . self::e($text) . '</span>';
    }

    public static function privacyNote(array $p): string
    {
        return '<p class="' . self::cls('al-note', $p['class'] ?? null) . '">' . self::icon('lock') . '<span>' . self::e($p['text'] ?? '') . '</span></p>';
    }

    /**
     * role: owner (dono da lista) | giver (quem presenteia).
     * state (só giver): free | chosen | mine. Para owner o estado é ignorado de propósito.
     */
    public static function wishCard(array $p): string
    {
        $role = $p['role'] ?? 'owner';
        $title = $p['title'] ?? '';
        $href = $p['href'] ?? null;
        $img = isset($p['image'])
            ? '<img src="' . self::e($p['image']) . '" alt="" loading="lazy">'
            : self::icon($p['thumb'] ?? 'produto-presente');
        // U07: foto e nome abrem o detalhe (link nativo). A foto fica fora da ordem do Tab para não repetir o link.
        $thumb = $href !== null
            ? '<a class="al-thumb' . (isset($p['image']) ? '' : ' al-thumb--empty') . '" href="' . self::e($href) . '" tabindex="-1" aria-hidden="true">' . $img . '</a>'
            : '<div class="al-thumb' . (isset($p['image']) ? '' : ' al-thumb--empty') . '">' . $img . '</div>';
        $titleHtml = $href !== null
            ? '<a class="al-card__title" href="' . self::e($href) . '">' . self::e($title) . '</a>'
            : '<span class="al-card__title">' . self::e($title) . '</span>';

        $qty = '';
        $fav = '';
        if ($role === 'owner') {
            // Dono vê só o que ele mesmo registrou: pedido e recebido. Nunca disponibilidade.
            $req = (int) ($p['requested'] ?? 1);
            $rec = (int) ($p['received'] ?? 0);
            if ($req > 1 || $rec > 0) {
                $qty = '<span class="al-card__qty">' . self::e($req . ($req === 1 ? ' pedida' : ' pedidas') . ($rec > 0 ? ' · ' . $rec . ($rec === 1 ? ' recebida' : ' recebidas') : '')) . '</span>';
            }
            if (!empty($p['audience'])) {
                $qty .= '<span class="al-card__audience">' . self::icon($p['audience'] === 'Só você' || $p['audience'] === 'Rascunho' ? 'lock' : 'users') . self::e($p['audience']) . '</span>';
            }
            $footer = self::link(['label' => $more = ($p['audience'] ?? '') === 'Rascunho' ? 'Continuar' : 'Ver detalhes', 'href' => $href ?? '#', 'class' => 'al-card__more', 'attrs' => ['aria-label' => $more . ': ' . $title]]);
            // U06: o coração do dono é um formulário de verdade (grava no servidor, funciona sem JS).
            if (isset($p['favorite']) && !empty($p['favoriteAction']) && isset($p['csrf'])) {
                $on = (bool) $p['favorite'];
                $fav = '<form method="post" action="' . self::e($p['favoriteAction']) . '" class="al-fav-form" data-al-fav>'
                    . '<input type="hidden" name="_csrf" value="' . self::e($p['csrf']) . '">'
                    . '<input type="hidden" name="on" value="' . ($on ? '' : '1') . '">'
                    . '<input type="hidden" name="volta" value="' . self::e($p['favoriteReturn'] ?? '/minha-lista') . '">'
                    . '<button type="submit" class="al-fav" aria-pressed="' . ($on ? 'true' : 'false') . '" aria-label="Quero muito: ' . self::e($title) . '">' . self::icon('heart') . '</button></form>';
            }
        } else {
            $state = $p['state'] ?? 'free';
            $units = (int) ($p['units'] ?? 0);
            $av = isset($p['available']) ? (int) $p['available'] : null;
            if ($state === 'free' && $av !== null && (int) ($p['requested'] ?? 1) > 1) {
                $qty = '<span class="al-card__qty">' . self::e($av === 1 ? 'Resta 1 unidade' : 'Restam ' . $av . ' unidades') . '</span>';
            }
            $link = static fn (string $label) => self::button(['label' => $label, 'variant' => $label === 'Ver e reservar' ? 'primary' : 'secondary', 'size' => 'compact', 'block' => true, 'href' => $href ?? '#', 'attrs' => ['aria-label' => $label . ': ' . $title]]);
            $footer = match ($state) {
                'chosen' => self::reservationState(['state' => 'chosen']) . $link('Ver detalhes'),
                'mine'   => '<span class="al-state al-state--mine">' . self::e(
                        !empty($p['stageMixed']) ? $units . ' unidades com você, em etapas diferentes'
                        : (self::STAGES[$p['stage'] ?? 'reserved'][0] ?? 'Reservado por você') . ($units > 1 ? ' · ' . $units . ' unidades' : '')
                    ) . ($av ? ' · ' . self::e($av === 1 ? 'Resta 1' : 'Restam ' . $av) : '') . '</span>' . $link('Ver meu presente'),
                default  => $link('Ver e reservar'),
            };
            // U06: para quem presenteia o coração é informação, não botão.
            if (!empty($p['favorite'])) {
                $titleHtml = '<span class="al-fav-tag al-card__fav">' . self::icon('heart') . 'Quer muito</span>' . $titleHtml;
            }
        }
        return '<article' . self::attrs(['class' => self::cls('al-card', $fav ? 'al-card--fav' : null, $p['class'] ?? null), 'id' => isset($p['id']) ? 'desejo-' . (int) $p['id'] : null] + self::extra($p)) . '>'
            . $thumb . '<div class="al-card__body">' . $titleHtml
            . (isset($p['description']) && $p['description'] !== '' ? '<span class="al-card__desc">' . self::e($p['description']) . '</span>' : '')
            . $qty . $footer . '</div>' . $fav . '</article>';
    }

    /** Lista de WishCard com o mesmo papel. */
    public static function wishList(array $p): string
    {
        $out = '';
        foreach ($p['items'] ?? [] as $item) {
            $out .= '<li>' . self::wishCard($item + ['role' => $p['role'] ?? 'owner']) . '</li>';
        }
        return '<ul class="al-list">' . $out . '</ul>';
    }

    public static function emptyState(array $p): string
    {
        // U13: nível do título configurável (padrão h2, logo abaixo do título da tela); o estilo não depende da tag.
        $h = 'h' . max(2, min(4, (int) ($p['level'] ?? 2)));
        return '<div class="' . self::cls('al-empty', $p['class'] ?? null) . '">' . self::logo(['layout' => 'simbolo', 'label' => null])
            . '<' . $h . ' class="al-empty__title">' . self::e($p['title'] ?? 'Sua lista começa aqui.') . '</' . $h . '>'
            . '<p>' . self::e($p['text'] ?? 'Adicione ideias do que você gostaria de ganhar.') . '</p>'
            . (isset($p['action']) ? self::button($p['action'] + ['variant' => 'primary']) : '') . '</div>';
    }

    /* ================================================================ pessoas */

    public static function avatar(array $p): string
    {
        $name = (string) ($p['name'] ?? '');
        $size = $p['size'] ?? 'md';
        $class = self::cls('al-avatar', $size !== 'md' ? 'al-avatar--' . $size : null, $p['class'] ?? null);
        $label = !empty($p['decorative']) ? ['aria-hidden' => 'true'] : ['role' => 'img', 'aria-label' => $name];
        $inner = isset($p['image'])
            ? '<img src="' . self::e($p['image']) . '" alt="">'
            : self::e(mb_strtoupper(mb_substr(trim($p['initial'] ?? $name), 0, 1)));
        return '<span' . self::attrs(['class' => $class] + $label) . '>' . $inner . '</span>';
    }

    public static function groupRow(array $p): string
    {
        $tag = isset($p['href']) ? 'a' : 'div';
        return '<' . $tag . self::attrs(['class' => self::cls('al-group', $p['class'] ?? null), 'href' => $p['href'] ?? null]) . '>'
            . (isset($p['icon']) ? '<span class="al-group__icon" aria-hidden="true">' . self::icon($p['icon']) . '</span>'
                : self::avatar(['name' => $p['name'] ?? '', 'image' => $p['image'] ?? null, 'decorative' => true]))
            . '<span class="al-group__text"><strong>' . self::e($p['name'] ?? '') . '</strong>'
            . (isset($p['meta']) ? '<small>' . self::e($p['meta']) . '</small>' : '') . '</span>'
            . (isset($p['href']) ? self::icon('chevron-right') : '') . '</' . $tag . '>';
    }

    /* ================================================================ perfil em uso */

    /**
     * Faixa "em nome de quem" (PRD 4.1): mostra o perfil selecionado e leva à troca.
     * kind: personal | managed. responsible: nome de quem administra (managed).
     * Substitui o seletor de papéis fictício do protótipo: o papel vem da autorização, não de um botão.
     */
    public static function actingAs(array $p): string
    {
        $name = (string) ($p['name'] ?? '');
        $managed = ($p['kind'] ?? 'personal') === 'managed';
        $eyebrow = $p['eyebrow'] ?? ($managed ? 'Você está cuidando da lista de' : 'Você está na sua lista');
        $meta = $managed && isset($p['responsible']) ? '<small>Responsável: ' . self::e($p['responsible']) . '</small>' : '';
        $switch = isset($p['switchHref'])
            ? '<a class="al-acting__switch" href="' . self::e($p['switchHref']) . '">' . self::e($p['switchLabel'] ?? 'Trocar') . self::icon('chevron-down') . '</a>'
            : '';
        return '<div' . self::attrs(['class' => self::cls('al-acting', $managed ? 'al-acting--managed' : null, $p['class'] ?? null), 'role' => 'group', 'aria-label' => 'Perfil em uso'] + self::extra($p)) . '>'
            . self::avatar(['name' => $name, 'image' => $p['image'] ?? null, 'size' => 'sm', 'decorative' => true])
            . '<span class="al-acting__text"><small>' . self::e($eyebrow) . '</small><strong>' . self::e($name) . '</strong>' . $meta . '</span>' . $switch . '</div>';
    }

    /* ================================================================ quantidade */

    /** Campo de quantidade com − e + (1 a 99 por padrão). Sem JS continua um input number. */
    public static function quantityStepper(array $p): string
    {
        $id = $p['id'] ?? self::id('qtd');
        $min = (int) ($p['min'] ?? 1);
        $max = (int) ($p['max'] ?? 99);
        $value = max($min, min($max, (int) ($p['value'] ?? $min)));
        // U13: nome específico ("Aumentar quantidade de Aula de cerâmica") quando houver item.
        $of = isset($p['itemName']) && $p['itemName'] !== '' ? ' quantidade de ' . $p['itemName'] : ' quantidade';
        $input = '<div class="al-stepper" data-al-stepper>'
            . '<button type="button" class="al-iconbtn al-iconbtn--outline" data-al-step="-1" aria-label="' . self::e('Diminuir' . $of) . '" aria-controls="' . self::e($id) . '"' . ($value <= $min ? ' disabled' : '') . '>' . self::icon('minus') . '</button>'
            . '<input' . self::attrs(['class' => 'al-input al-stepper__input', 'id' => $id, 'type' => 'number', 'inputmode' => 'numeric', 'name' => $p['name'] ?? null,
                'value' => $value, 'min' => $min, 'max' => $max, 'step' => 1, 'required' => true, 'disabled' => !empty($p['disabled']),
                'aria-describedby' => self::described($p, $id)] + self::extra($p)) . '>'
            . '<button type="button" class="al-iconbtn al-iconbtn--outline" data-al-step="1" aria-label="' . self::e('Aumentar' . $of) . '" aria-controls="' . self::e($id) . '"' . ($value >= $max ? ' disabled' : '') . '>' . self::icon('plus') . '</button>'
            . '</div>';
        return self::field($p + ['label' => 'Quantidade'], $id, $input);
    }

    /* ================================================================ importação */

    /**
     * Área de entrada do cadastro (PRD 5.1): colar link, soltar ou escolher imagem, ou digitar.
     * action: URL do POST (multipart). manualHref: link para o formulário manual.
     */
    public static function importDropzone(array $p = []): string
    {
        $id = $p['id'] ?? self::id('importar');
        $form = '<form class="' . self::cls('al-import', $p['class'] ?? null) . '" method="post" enctype="multipart/form-data"'
            . (isset($p['action']) ? ' action="' . self::e($p['action']) . '"' : '') . ' data-al-drop>'
            . ($p['hidden'] ?? '')
            . self::textField(['id' => $id . '-link', 'label' => $p['linkLabel'] ?? 'Link do produto', 'name' => $p['linkName'] ?? 'link', 'type' => 'url',
                'placeholder' => 'https://', 'help' => $p['help'] ?? 'Cole o link da loja. A gente preenche o que conseguir e você revisa antes de salvar.',
                'error' => $p['error'] ?? null])
            . '<label class="al-import__drop" for="' . self::e($id) . '-arquivo">' . self::icon('upload')
            . '<span><strong>Solte uma imagem aqui</strong> ou toque para escolher</span>'
            . '<small>Foto do produto, print da loja ou etiqueta. JPG, PNG ou WebP.</small>'
            . '<input class="al-sr" id="' . self::e($id) . '-arquivo" type="file" name="' . self::e($p['fileName'] ?? 'imagem') . '" accept="image/jpeg,image/png,image/webp"></label>'
            . '<div class="al-import__actions">' . self::button(['label' => $p['submitLabel'] ?? 'Buscar informações', 'type' => 'submit', 'icon' => 'search', 'block' => true])
            . (isset($p['manualHref']) ? self::link(['label' => 'Prefiro digitar', 'href' => $p['manualHref']]) : '') . '</div></form>';
        return $form;
    }

    /**
     * Situação de uma importação (PRD 4.2/5.3).
     * state: processing | partial | multiple | blocked | failed | done. retryHref/manualHref opcionais.
     */
    public static function importStatus(array $p): string
    {
        $state = $p['state'] ?? 'processing';
        if ($state === 'processing') {
            return '<div class="al-alert al-import__status" role="status" aria-live="polite"><span class="al-spinner" aria-hidden="true"></span><div>'
                . '<p class="al-alert__title">' . self::e($p['title'] ?? 'Lendo a página da loja') . '</p>'
                . '<p class="al-alert__text">' . self::e($p['message'] ?? 'Pode levar alguns segundos. Você pode sair desta tela; o rascunho fica salvo.') . '</p></div></div>';
        }
        $map = [
            'partial'  => ['warning', 'Encontramos parte das informações', 'Confira os campos marcados e complete o que faltou.'],
            'multiple' => ['info', 'Encontramos mais de um produto', 'Escolha qual deles você quer adicionar.'],
            'blocked'  => ['warning', 'Essa loja não deixou ler a página', 'Preencha os dados à mão ou envie um print do produto.'],
            'failed'   => ['error', 'Não conseguimos ler o link agora', 'Tente de novo em instantes. Se continuar, preencha à mão.'],
            'done'     => ['success', 'Informações encontradas', 'Revise e salve quando estiver tudo certo.'],
        ];
        [$tone, $title, $msg] = $map[$state] ?? $map['failed'];
        $actions = '';
        if (isset($p['retryHref']) && in_array($state, ['failed', 'blocked'], true)) {
            $actions .= self::button(['label' => 'Tentar de novo', 'variant' => 'secondary', 'size' => 'compact', 'icon' => 'refresh-cw', 'href' => $p['retryHref']]);
        }
        if (isset($p['manualHref']) && $state !== 'done') {
            $actions .= self::link(['label' => 'Preencher à mão', 'href' => $p['manualHref']]);
        }
        return '<div class="al-import__status">' . self::alert(['tone' => $tone, 'title' => $p['title'] ?? $title, 'message' => $p['message'] ?? $msg])
            . ($actions ? '<div class="al-import__actions al-import__actions--row">' . $actions . '</div>' : '') . '</div>';
    }

    /**
     * Candidatos de uma importação com vários produtos: rádios em cartão.
     * items: [['value','title','meta','image','thumb','checked']]
     */
    public static function importCandidates(array $p): string
    {
        $name = $p['name'] ?? 'candidato';
        $out = '';
        foreach ($p['items'] ?? [] as $i => $it) {
            $id = self::id('cand');
            $thumb = isset($it['image'])
                ? '<div class="al-thumb"><img src="' . self::e($it['image']) . '" alt="" loading="lazy"></div>'
                : '<div class="al-thumb">' . self::icon($it['thumb'] ?? 'produto-presente') . '</div>';
            $out .= '<li><label class="al-card al-option" for="' . $id . '">'
                . '<input' . self::attrs(['type' => 'radio', 'id' => $id, 'name' => $name, 'value' => $it['value'] ?? $i, 'checked' => !empty($it['checked']), 'required' => true]) . '>'
                . $thumb . '<span class="al-card__body"><span class="al-card__title">' . self::e($it['title'] ?? '') . '</span>'
                . (isset($it['meta']) ? '<span class="al-card__desc">' . self::e($it['meta']) . '</span>' : '') . '</span></label></li>';
        }
        return '<fieldset class="al-fieldset"><legend class="al-label">' . self::e($p['label'] ?? 'Qual destes?') . '</legend><ul class="al-list">' . $out . '</ul></fieldset>';
    }

    /** Selo de origem de um campo preenchido automaticamente: imported | suggested | check. */
    public static function fieldSource(array $p): string
    {
        $map = ['imported' => ['Veio da loja', 'link'], 'suggested' => ['Sugestão, confira', 'info'], 'check' => ['Confira este campo', 'triangle-alert']];
        [$text, $icon] = $map[$p['source'] ?? 'imported'] ?? $map['imported'];
        return '<span class="' . self::cls('al-source', 'al-source--' . ($p['source'] ?? 'imported')) . '">' . self::icon($icon) . self::e($p['label'] ?? $text) . '</span>';
    }

    /** Indicador de rascunho (PRD 4.3). state: saving | saved | offline | error. */
    public static function saveIndicator(array $p = []): string
    {
        $map = [
            'saving'  => ['Salvando…', 'clock'],
            'saved'   => ['Rascunho salvo', 'check'],
            'offline' => ['Sem conexão. Ainda não foi salvo.', 'cloud-off'],
            'error'   => ['Não foi possível salvar. Tente de novo.', 'circle-alert'],
        ];
        $state = $p['state'] ?? 'saved';
        [$text, $icon] = $map[$state] ?? $map['saved'];
        return '<p class="' . self::cls('al-save', 'al-save--' . $state, $p['class'] ?? null) . '" role="status" aria-live="polite" data-al-save>'
            . self::icon($icon) . '<span>' . self::e($p['text'] ?? $text) . '</span></p>';
    }

    /* ================================================================ dinheiro e preço */

    private const CURRENCY = ['BRL' => 'R$', 'USD' => 'US$', 'EUR' => '€', 'GBP' => '£', 'ARS' => 'ARS$'];

    /** Valor em sua moeda de origem, sem conversão (PRD 2 e 5.4). Formato brasileiro de número. */
    public static function money(float|int|string|null $amount, string $currency = 'BRL'): string
    {
        if ($amount === null || $amount === '') {
            return '';
        }
        $n = number_format((float) $amount, 2, ',', '.');
        $sym = self::CURRENCY[strtoupper($currency)] ?? strtoupper($currency);
        return $sym . "\u{00A0}" . $n;
    }

    /**
     * Barra de progresso com texto sempre visível (nunca só a cor).
     * value, max, label (nome acessível), text (o que aparece, ex.: "R$ 300 de R$ 500").
     */
    public static function progress(array $p): string
    {
        $max = max(1, (float) ($p['max'] ?? 100));
        $value = max(0, min($max, (float) ($p['value'] ?? 0)));
        $pct = (int) round($value / $max * 100);
        $id = self::id('prog');
        return '<div class="' . self::cls('al-progress', $p['class'] ?? null) . '">'
            . '<div class="al-progress__head"><span id="' . $id . '">' . self::e($p['label'] ?? 'Progresso') . '</span><span>' . self::e($p['text'] ?? $pct . '%') . '</span></div>'
            . '<div class="al-progress__track" role="progressbar" aria-labelledby="' . $id . '" aria-valuemin="0" aria-valuemax="' . self::e($max) . '" aria-valuenow="' . self::e($value) . '"'
            . (isset($p['text']) ? ' aria-valuetext="' . self::e($p['text']) . '"' : '') . '><span style="width:' . $pct . '%"></span></div></div>';
    }

    /**
     * Histórico de preço observado (PRD 14). Nunca renderize para o destinatário com dados de quem acompanha.
     * points: [['date' => 'dd/mm', 'amount' => float|null (null = falha de leitura)]], do mais antigo ao mais novo.
     * currency, target (valor-alvo), stale (bool: última leitura falhou), checkedAt (texto), paused (bool).
     */
    public static function priceHistory(array $p): string
    {
        $cur = $p['currency'] ?? 'BRL';
        $points = $p['points'] ?? [];
        $valid = array_values(array_filter($points, static fn ($pt) => isset($pt['amount'])));
        $last = $valid ? end($valid)['amount'] : null;
        $prev = count($valid) > 1 ? $valid[count($valid) - 2]['amount'] : null;

        $delta = '';
        if ($last !== null && $prev !== null && (float) $prev > 0 && $last != $prev) {
            $down = $last < $prev;
            $pct = abs(round(($last - $prev) / $prev * 100));
            $delta = '<span class="al-price__delta' . ($down ? ' al-price__delta--down' : '') . '">' . self::icon($down ? 'trending-down' : 'trending-up')
                . self::e(($down ? 'Caiu ' : 'Subiu ') . $pct . '%') . '</span>';
        }

        // Linha simples em SVG; a tabela abaixo é a informação acessível.
        $chart = '';
        if (count($valid) > 1) {
            $vals = array_map(static fn ($pt) => (float) $pt['amount'], $valid);
            $min = min($vals); $max = max($vals); $span = $max - $min ?: 1;
            $w = 280; $h = 64; $n = count($vals) - 1;
            $pts = [];
            foreach ($vals as $i => $v) {
                $pts[] = round($i / $n * $w, 1) . ',' . round(4 + ($max - $v) / $span * ($h - 8), 1);
            }
            $chart = '<svg class="al-price__chart" viewBox="0 0 ' . $w . ' ' . $h . '" preserveAspectRatio="none" aria-hidden="true" focusable="false"><polyline points="' . implode(' ', $pts) . '"/></svg>';
        }

        $rows = '';
        foreach (array_reverse($points) as $pt) {
            $rows .= '<tr><th scope="row">' . self::e($pt['date'] ?? '') . '</th><td>'
                . (isset($pt['amount']) ? self::e(self::money($pt['amount'], $cur)) : '<span class="al-price__fail">Não foi possível ler</span>') . '</td></tr>';
        }

        $status = '';
        if (!empty($p['paused'])) {
            $status = self::alert(['tone' => 'info', 'message' => 'Acompanhamento pausado. O último preço lido continua aqui.']);
        } elseif (!empty($p['stale'])) {
            $status = self::alert(['tone' => 'warning', 'message' => 'A última consulta falhou. Mostrando o último preço lido' . (isset($p['checkedAt']) ? ' em ' . $p['checkedAt'] : '') . '.']);
        } elseif (!empty($p['unavailable'])) {
            $status = self::alert(['tone' => 'warning', 'message' => 'Indisponível na loja na última consulta.']);
        }

        return '<section class="' . self::cls('al-price', $p['class'] ?? null) . '" aria-label="' . self::e($p['label'] ?? 'Histórico de preço') . '">'
            . '<div class="al-price__now"><span class="al-price__value">' . self::e($last !== null ? self::money($last, $cur) : 'Sem preço') . '</span>' . $delta . '</div>'
            . '<p class="al-price__meta">' . self::e(implode(' · ', array_filter([
                isset($p['store']) ? $p['store'] : null,
                isset($p['checkedAt']) ? 'Consultado ' . $p['checkedAt'] : null,
                isset($p['target']) ? 'Avisar em até ' . self::money($p['target'], $cur) : null,
            ]))) . '</p>'
            . $status . $chart
            . '<details class="al-price__table"><summary>Ver histórico</summary><table><thead><tr><th scope="col">Data</th><th scope="col">Preço</th></tr></thead><tbody>' . $rows . '</tbody></table></details>'
            . '<p class="al-note">' . self::icon('lock') . '<span>Só você vê este acompanhamento. Preços são de referência; não monitoramos em tempo real.</span></p>'
            . '</section>';
    }

    /* ================================================================ coletivo */

    private const COLLECTIVE_STATUS = [
        'open' => 'Aberto', 'committed' => 'Meta alcançada', 'buying' => 'Em compra', 'bought' => 'Comprado',
        'delivered' => 'Entregue', 'cancelled' => 'Cancelado', 'closed' => 'Encerrado',
    ];

    /**
     * Presente coletivo (PRD 11). Nunca renderize para o destinatário.
     * role: coordinator | participant | member (não participa: vê só disponibilidade e o convite).
     * goal, committed (valores em BRL), deadline (texto), status (COLLECTIVE_STATUS), mine (contribuição de quem vê),
     * coordinator (nome), participants (int, só coordenador), pending (texto de pendência), href.
     */
    public static function collectiveCard(array $p): string
    {
        $role = $p['role'] ?? 'member';
        $status = $p['status'] ?? 'open';
        $title = $p['title'] ?? '';
        $body = '<div class="al-collective__head"><span class="al-eyebrow">Presente coletivo</span>'
            . '<span class="al-badge">' . self::e(self::COLLECTIVE_STATUS[$status] ?? $status) . '</span></div>'
            . '<h3 class="al-collective__title">' . self::e($title) . '</h3>'
            . (isset($p['recipient']) ? '<p class="al-collective__meta">Para ' . self::e($p['recipient']) . (isset($p['deadline']) ? ' · até ' . self::e($p['deadline']) : '') . '</p>' : '');

        if ($role === 'member') {
            $body .= '<p class="al-collective__meta">Organizado por ' . self::e($p['coordinator'] ?? 'um familiar') . '.</p>';
            if ($status === 'open' && isset($p['joinHref'])) {
                $body .= self::button(['label' => 'Quero participar', 'variant' => 'secondary', 'block' => true, 'href' => $p['joinHref']]);
            }
        } else {
            $goal = (float) ($p['goal'] ?? 0);
            $committed = (float) ($p['committed'] ?? 0);
            $body .= self::progress(['label' => 'Combinado até agora', 'value' => $committed, 'max' => $goal ?: 1,
                'text' => self::money($committed) . ' de ' . self::money($goal)]);
            if ($role === 'coordinator') {
                $body .= '<p class="al-collective__meta">' . self::e(((int) ($p['participants'] ?? 0) === 1 ? '1 participante' : (int) ($p['participants'] ?? 0) . ' participantes') . ' · você coordena') . '</p>';
            } else {
                $body .= '<p class="al-collective__meta">' . (isset($p['mine']) ? 'Sua parte: ' . self::e(self::money($p['mine'])) . ' · ' : '')
                    . 'Coordenação: ' . self::e($p['coordinator'] ?? '') . '</p>';
            }
            if (!empty($p['pending'])) {
                $body .= self::alert(['tone' => 'warning', 'message' => $p['pending']]);
            }
            if (isset($p['href'])) {
                $body .= self::link(['label' => $role === 'coordinator' ? 'Organizar' : 'Ver detalhes', 'href' => $p['href']]);
            }
        }
        $body .= self::privacyNote(['text' => $p['privacy'] ?? (isset($p['recipient']) ? $p['recipient'] . ' não vê este coletivo.' : 'O destinatário não vê este coletivo.')]);
        return '<article' . self::attrs(['class' => self::cls('al-panel', 'al-collective', $p['class'] ?? null)] + self::extra($p)) . '>' . $body . '</article>';
    }

    /* ================================================================ amigo-secreto */

    /**
     * Evento de amigo-secreto (PRD 12) do ponto de vista de quem vê.
     * state: invited | waiting | drawn | redrawn. drawnName: só com drawn/redrawn (o próprio sorteado).
     * organizer (bool): mostra situação (confirmed/total), nunca a relação completa.
     */
    public static function secretSantaCard(array $p): string
    {
        $state = $p['state'] ?? 'waiting';
        $meta = implode(' · ', array_filter([$p['date'] ?? null, isset($p['budgetText']) ? $p['budgetText'] : (isset($p['budget']) ? 'Até ' . $p['budget'] : null)]));
        $body = '<div class="al-collective__head"><span class="al-eyebrow">Amigo-secreto</span>' . self::icon('shuffle') . '</div>'
            . '<h' . ($hl = max(2, min(4, (int) ($p['level'] ?? 2)))) . ' class="al-collective__title">' . self::e($p['title'] ?? '') . '</h' . $hl . '>'
            . ($meta ? '<p class="al-collective__meta">' . self::e($meta) . '</p>' : '');

        switch ($state) {
            case 'invited':
                $body .= '<p>' . self::e(($p['inviteText'] ?? (($p['inviter'] ?? 'O grupo') . ' convidou você.')) . (isset($p['acceptBy']) ? ' Responda até ' . $p['acceptBy'] . '.' : '')) . '</p>'
                    . '<div class="al-row">' . self::button(['label' => 'Participar', 'name' => 'resposta', 'value' => 'sim', 'type' => 'submit'])
                    . self::button(['label' => 'Agora não', 'variant' => 'secondary', 'name' => 'resposta', 'value' => 'nao', 'type' => 'submit']) . '</div>';
                break;
            case 'drawn':
            case 'redrawn':
                if ($state === 'redrawn') {
                    $body .= self::alert(['tone' => 'warning', 'title' => 'O sorteio foi refeito', 'message' => 'O resultado anterior não vale mais. Veja quem você tirou agora.']);
                }
                $body .= '<details class="al-reveal"><summary>' . self::icon('eye') . self::e($p['revealLabel'] ?? 'Ver quem eu tirei') . '</summary>'
                    . '<div class="al-reveal__body">' . self::avatar(['name' => $p['drawnName'] ?? '', 'decorative' => true])
                    . '<strong>' . self::e($p['drawnName'] ?? '') . '</strong>'
                    . (isset($p['drawnHref']) ? self::link(['label' => 'Ver a lista', 'href' => $p['drawnHref']]) : '') . '</div></details>'
                    . self::privacyNote(['text' => $p['privacy'] ?? 'Só você vê quem tirou. Ninguém vê quem tirou você.']);
                break;
            default:
                $body .= '<p class="al-collective__meta">' . self::icon($p['noteIcon'] ?? 'clock') . ' ' . self::e($p['note'] ?? 'Aguardando o sorteio.') . '</p>';
        }
        if (!empty($p['organizer'])) {
            $body .= self::progress(['label' => 'Confirmaram participação', 'value' => (int) ($p['confirmed'] ?? 0), 'max' => max(1, (int) ($p['total'] ?? 0)),
                'text' => (int) ($p['confirmed'] ?? 0) . ' de ' . (int) ($p['total'] ?? 0)]);
        }
        $tag = $state === 'invited' && isset($p['action']) ? 'form' : 'article';
        $attrs = ['class' => self::cls('al-panel', 'al-collective', $p['class'] ?? null)] + ($tag === 'form' ? ['method' => 'post', 'action' => $p['action']] : []);
        return '<' . $tag . self::attrs($attrs + self::extra($p)) . '>' . ($tag === 'form' ? ($p['hidden'] ?? '') : '') . $body . '</' . $tag . '>';
    }

    /* ================================================================ avisos */

    private const NOTICE_ICON = [
        'invite' => 'mail', 'occasion' => 'calendar', 'price' => 'trending-down', 'wish' => 'pencil',
        'collective' => 'users-round', 'secret' => 'shuffle', 'question' => 'message-circle-question', 'reminder' => 'bell', 'system' => 'info',
    ];

    /**
     * Item da central de avisos (PRD 15.2). Texto sempre genérico quando o assunto é reserva:
     * nunca diga ao destinatário quem reservou ou que algo foi reservado.
     * category: chave de NOTICE_ICON. unread (bool), time (texto), href.
     */
    public static function noticeItem(array $p): string
    {
        $tag = isset($p['href']) ? 'a' : 'div';
        $unread = !empty($p['unread']);
        return '<' . $tag . self::attrs(['class' => self::cls('al-notice', $unread ? 'al-notice--unread' : null, $p['class'] ?? null), 'href' => $p['href'] ?? null] + self::extra($p)) . '>'
            . '<span class="al-notice__icon">' . self::icon(self::NOTICE_ICON[$p['category'] ?? 'system'] ?? 'bell') . '</span>'
            . '<span class="al-notice__text"><strong>' . ($unread ? '<span class="al-sr">Novo: </span>' : '') . self::e($p['title'] ?? '') . '</strong>'
            . (isset($p['text']) ? '<span>' . self::e($p['text']) . '</span>' : '')
            . (isset($p['time']) ? '<small>' . self::e($p['time']) . '</small>' : '') . '</span>'
            . ($unread ? '<span class="al-notice__dot" aria-hidden="true"></span>' : '') . '</' . $tag . '>';
    }

    /** Lista de avisos com estado vazio. */
    public static function noticeList(array $p): string
    {
        $items = $p['items'] ?? [];
        if (!$items) {
            return self::emptyState(['title' => $p['emptyTitle'] ?? 'Nenhum aviso por aqui.', 'text' => $p['emptyText'] ?? 'Convites, lembretes e mudanças de preço aparecem nesta central.']);
        }
        $out = '';
        foreach ($items as $it) {
            $out .= '<li>' . self::noticeItem($it) . '</li>';
        }
        return '<ul class="al-notices" aria-label="' . self::e($p['label'] ?? 'Avisos') . '">' . $out . '</ul>';
    }

    /* ================================================================ navegação */

    /** Cabeçalho do app: marca (ou voltar + título) e avatar. */
    public static function appHeader(array $p = []): string
    {
        if (isset($p['title'])) {
            $start = isset($p['backHref'])
                ? '<a class="al-iconbtn" href="' . self::e($p['backHref']) . '" aria-label="Voltar">' . self::icon('arrow-left') . '</a>'
                : self::iconButton(['icon' => 'arrow-left', 'label' => 'Voltar', 'attrs' => ['data-al-back' => true]]);
            $middle = '<h1 class="al-appbar__title">' . self::e($p['title']) . '</h1>';
        } else {
            // A marca sempre leva ao início (convenção que todo mundo conhece).
            $start = '<a class="al-appbar__home" href="' . self::e($p['homeHref'] ?? '/inicio') . '" aria-label="A Lista, ir para o início">'
                . self::logo(['layout' => 'horizontal', 'label' => null]) . '</a>';
            $middle = '';
        }
        $end = $p['end'] ?? (isset($p['user']) ? self::avatar(['name' => $p['user']]) : '');
        return '<header class="al-appbar"><div class="al-appbar__side">' . $start . '</div>' . $middle
            . '<div class="al-appbar__side al-appbar__side--end">' . $end . '</div></header>';
    }

    /** As cinco áreas principais do PRD (seção 4.1), na ordem fixa. Chave = rótulo, valor = ícone. */
    public const NAV_AREAS = [
        'Início' => 'house',
        'Família' => 'users',
        'Minha lista' => 'list',
        'Vou presentear' => 'gift',
        'Meu perfil' => 'user',
    ];

    /**
     * Navegação inferior com as cinco áreas do PRD.
     * hrefs: [rótulo => URL] para as áreas padrão. items: substitui tudo (só para casos especiais).
     * current: rótulo da área atual.
     */
    public static function bottomNav(array $p = []): string
    {
        $items = $p['items'] ?? null;
        if ($items === null) {
            $items = [];
            foreach (self::NAV_AREAS as $label => $icon) {
                $items[] = ['label' => $label, 'icon' => $icon, 'href' => $p['hrefs'][$label] ?? '#'];
            }
        }
        $current = $p['current'] ?? null;
        $out = '';
        foreach ($items as $i => $it) {
            $on = !empty($it['current']) || $current === $it['label'] || ($current === null && $i === 0 && !array_filter(array_column($items, 'current')));
            $out .= '<a' . self::attrs(['href' => $it['href'] ?? '#', 'aria-current' => $on ? 'page' : null]) . '>' . self::icon($it['icon']) . self::e($it['label']) . '</a>';
        }
        return '<nav class="al-nav" aria-label="' . self::e($p['label'] ?? 'Principal') . '">' . $out . '</nav>';
    }

    /* ================================================================ comunicação */

    public static function eyebrow(string $text): string
    {
        return '<p class="al-eyebrow">' . self::e($text) . '</p>';
    }

    public static function stepCard(array $p): string
    {
        return '<article class="al-step"><span class="al-step__num" aria-hidden="true">' . self::e($p['number'] ?? '') . '</span>'
            . '<h3>' . (isset($p['number']) ? '<span class="al-sr">Passo ' . self::e($p['number']) . ': </span>' : '') . self::e($p['title'] ?? '') . '</h3>'
            . '<p>' . self::e($p['text'] ?? '') . '</p></article>';
    }

    public static function landingHero(array $p = []): string
    {
        $cta = $p['cta'] ?? ['label' => 'Conheça A Lista', 'href' => 'https://alista.com.br'];
        return '<section class="al-hero"><div>' . self::eyebrow($p['eyebrow'] ?? 'Seu app de desejos e presentes')
            . '<h1 class="al-hero__title">' . self::e($p['title'] ?? 'Boas ideias para dar e ganhar.') . '</h1>'
            . '<p class="al-hero__text">' . self::e($p['text'] ?? 'Crie sua lista, compartilhe desejos com quem você ama e combine presentes sem estragar a surpresa.') . '</p>'
            . self::button($cta + ['variant' => 'primary']) . '</div>'
            . '<div class="al-hero__visual"><img src="' . self::e(self::asset($p['image'] ?? 'app_arredondado.svg')) . '" alt="' . self::e($p['imageAlt'] ?? 'Símbolo de A Lista') . '"></div></section>';
    }

    /* ================================================================ telas */

    /** Moldura de tela do app (cabeçalho + conteúdo + navegação), para protótipos e páginas reais. */
    public static function screen(array $p): string
    {
        return '<div class="' . self::cls('al-screen', $p['class'] ?? null) . '">' . ($p['header'] ?? self::appHeader(['user' => $p['user'] ?? 'Marina']))
            . '<div class="al-screen__content">'
            . (isset($p['title']) ? '<h2 class="al-screen__title">' . self::e($p['title']) . '</h2>' : '')
            . (isset($p['description']) ? '<p class="al-screen__desc">' . self::e($p['description']) . '</p>' : '')
            . ($p['content'] ?? '') . '</div>' . ($p['nav'] ?? self::bottomNav()) . '</div>';
    }
}

/**
 * Máscaras e validações brasileiras, iguais às do alista.js (data-mask).
 * Tipos: moeda, data, hora, telefone, cep, cpf-cnpj, cartao.
 */
final class Mask
{
    public static function digits(string|int|float|null $v): string
    {
        return preg_replace('/\D+/', '', (string) ($v ?? '')) ?? '';
    }

    public static function apply(string $type, string|int|float|null $value): string
    {
        if ($value === null || $value === '') {
            return '';
        }
        $s = (string) $value;
        $d = self::digits($s);
        return match ($type) {
            'moeda'    => ($f = is_float($value) || is_int($value) ? (float) $value : self::moedaParaFloat($s)) === null ? '' : 'R$ ' . number_format($f, 2, ',', '.'),
            'data'     => self::groups(substr($d, 0, 8), [2, 2, 4], '/'),
            'hora'     => self::groups(substr($d, 0, 4), [2, 2], ':'),
            'cep'      => self::groups(substr($d, 0, 8), [5, 3], '-'),
            'cartao'   => trim(chunk_split(substr($d, 0, 19), 4, ' ')),
            'cpf-cnpj' => self::cpfCnpj($s),
            'telefone' => self::telefone($s),
            default    => throw new \InvalidArgumentException('Máscara desconhecida: ' . $type),
        };
    }

    /** "R$ 1.234,56" -> 1234.56 */
    public static function moedaParaFloat(?string $v): ?float
    {
        $s = preg_replace('/[^\d.,]+/', '', (string) ($v ?? '')) ?? '';
        if (self::digits($s) === '') {
            return null;
        }
        $comma = strrpos($s, ',');
        $dot = strrpos($s, '.');
        $dec = match (true) {
            $comma !== false && $dot !== false => max($comma, $dot),
            $comma !== false => substr_count($s, ',') === 1 ? $comma : null,
            // Só ponto: "1.500" é milhar, "49.90" é decimal.
            $dot !== false => substr_count($s, '.') === 1 && strlen($s) - $dot - 1 !== 3 ? $dot : null,
            default => null,
        };
        return $dec === null
            ? (float) self::digits($s)
            : round((float) (self::digits(substr($s, 0, $dec)) . '.' . self::digits(substr($s, $dec + 1))), 2);
    }

    /** "25/12/2026" -> "2026-12-25" (null se inválida) */
    public static function dataParaIso(?string $v): ?string
    {
        $d = self::digits($v);
        if (strlen($d) !== 8) {
            return null;
        }
        [$dia, $mes, $ano] = [(int) substr($d, 0, 2), (int) substr($d, 2, 2), (int) substr($d, 4)];
        return checkdate($mes, $dia, $ano) ? sprintf('%04d-%02d-%02d', $ano, $mes, $dia) : null;
    }

    public static function cpfValido(?string $v): bool
    {
        $c = self::digits($v);
        if (strlen($c) !== 11 || preg_match('/^(\d)\1{10}$/', $c)) {
            return false;
        }
        for ($t = 9; $t < 11; $t++) {
            $sum = 0;
            for ($i = 0; $i < $t; $i++) {
                $sum += (int) $c[$i] * (($t + 1) - $i);
            }
            if ((int) $c[$t] !== ((10 * $sum) % 11) % 10) {
                return false;
            }
        }
        return true;
    }

    /** CNPJ numérico ou alfanumérico (12 caracteres 0-9/A-Z + 2 dígitos verificadores). */
    public static function cnpjValido(?string $v): bool
    {
        $c = strtoupper(preg_replace('/[^0-9A-Za-z]/', '', (string) $v) ?? '');
        if (!preg_match('/^[0-9A-Z]{12}\d{2}$/', $c) || preg_match('/^(\d)\1{13}$/', $c)) {
            return false;
        }
        $val = static fn (string $ch): int => ord($ch) - 48;
        foreach ([12 => [5, 4, 3, 2, 9, 8, 7, 6, 5, 4, 3, 2], 13 => [6, 5, 4, 3, 2, 9, 8, 7, 6, 5, 4, 3, 2]] as $pos => $weights) {
            $sum = 0;
            foreach ($weights as $i => $w) {
                $sum += $val($c[$i]) * $w;
            }
            $dv = $sum % 11 < 2 ? 0 : 11 - $sum % 11;
            if ((int) $c[$pos] !== $dv) {
                return false;
            }
        }
        return true;
    }

    private static function groups(string $d, array $sizes, string $sep): string
    {
        $parts = [];
        $pos = 0;
        foreach ($sizes as $n) {
            if ($pos >= strlen($d)) {
                break;
            }
            $parts[] = substr($d, $pos, $n);
            $pos += $n;
        }
        return implode($sep, $parts);
    }

    private static function cpfCnpj(string $s): string
    {
        $c = strtoupper(preg_replace('/[^0-9A-Za-z]/', '', $s) ?? '');
        if (!preg_match('/[A-Z]/', $c) && strlen($c) <= 11) {
            $out = substr($c, 0, 3);
            if (strlen($c) > 3) { $out .= '.' . substr($c, 3, 3); }
            if (strlen($c) > 6) { $out .= '.' . substr($c, 6, 3); }
            if (strlen($c) > 9) { $out .= '-' . substr($c, 9, 2); }
            return $out;
        }
        $c = substr($c, 0, 12) . substr(self::digits(substr($c, 12)), 0, 2);
        $out = '';
        foreach (str_split($c) as $i => $ch) {
            $out .= match ($i) { 2, 5 => '.', 8 => '/', 12 => '-', default => '' } . $ch;
        }
        return $out;
    }

    private static function telefone(string $s): string
    {
        if (preg_match('/^\s*\+(\d{1,3})\s+(.*)$/', $s, $m)) {
            [$cc, $rest] = [$m[1], self::digits($m[2])];
        } else {
            $all = self::digits($s);
            if (str_starts_with(ltrim($s), '+')) {
                [$cc, $rest] = [substr($all, 0, 2), substr($all, 2)];
            } elseif (strlen($all) >= 12 && str_starts_with($all, '55')) {
                [$cc, $rest] = ['55', substr($all, 2)];
            } else {
                [$cc, $rest] = ['55', $all];
            }
        }
        if ($cc !== '55') {
            return trim('+' . $cc . ' ' . substr($rest, 0, 15 - strlen($cc)));
        }
        $rest = substr($rest, 0, 11);
        if (strlen($rest) < 3) {
            return '+55 ' . ($rest !== '' ? '(' . $rest : '');
        }
        $n = substr($rest, 2);
        $n = strlen($n) > 8 ? substr($n, 0, 5) . '-' . substr($n, 5) : (strlen($n) > 4 ? substr($n, 0, 4) . '-' . substr($n, 4) : $n);
        return '+55 (' . substr($rest, 0, 2) . ') ' . $n;
    }
}

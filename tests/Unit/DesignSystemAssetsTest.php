<?php
declare(strict_types=1);

namespace Tests\Unit;

use ALista\UI;
use App\Core\Assets;
use App\Core\Nav;
use Tests\TestCase;

final class DesignSystemAssetsTest extends TestCase
{
    public function testHeadReferencesFilesThatExist(): void
    {
        UI::configure(['base' => '/alista', 'version' => null]);
        preg_match_all('/(?:href|src)="([^"]+)"/', UI::head(), $m);
        $this->assertTrue(count($m[1]) >= 5);
        foreach ($m[1] as $url) {
            $this->assertTrue(is_file(ALISTA_ROOT . '/public' . $url), "Arquivo do DS ausente: $url");
        }
    }

    public function testCssAndJsCarryTheFileVersion(): void
    {
        UI::configure(['base' => '/alista', 'version' => Assets::url(...)]);
        foreach (['tokens.css', 'alista.css', 'alista.js'] as $f) {
            $this->assertTrue(preg_match('#"/alista/' . preg_quote($f) . '\?v=[0-9a-f]{8}"#', UI::head()) === 1, "Sem versão: $f");
        }
        $this->assertSame('/nao-existe.css', Assets::url('/nao-existe.css'));
    }

    public function testFontsAndLicensesAreServedLocally(): void
    {
        foreach (['fonts/inter-latin-opsz-normal.woff2', 'fonts/inter-latin-ext-opsz-normal.woff2', 'licenses/Inter-OFL.txt', 'licenses/Lucide-ISC.txt'] as $f) {
            $this->assertTrue(is_file(ALISTA_ROOT . '/public/alista/' . $f), "Ausente: $f");
        }
    }

    public function testNavigationHasTheFivePrdAreas(): void
    {
        $this->assertSame(['Início', 'Família', 'Minha lista', 'Vou presentear', 'Meu perfil'], array_column(Nav::AREAS, 'label'));
    }
}

<?php
declare(strict_types=1);

namespace Tests\Unit;

use ALista\UI;
use App\Core\Nav;
use Tests\TestCase;

final class DesignSystemAssetsTest extends TestCase
{
    public function testHeadReferencesFilesThatExist(): void
    {
        UI::configure(['base' => '/alista']);
        preg_match_all('/(?:href|src)="([^"]+)"/', UI::head(), $m);
        $this->assertTrue(count($m[1]) >= 5);
        foreach ($m[1] as $url) {
            $this->assertTrue(is_file(ALISTA_ROOT . '/public' . $url), "Arquivo do DS ausente: $url");
        }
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

<?php
declare(strict_types=1);

namespace Tests\Unit;

use App\Core\View;
use Tests\TestCase;

/** Botão Voltar: pai lógico da tela, ou ?volta= interno; nunca um destino externo. */
final class BackLinkTest extends TestCase
{
    private function render(array $query): string
    {
        $dir = sys_get_temp_dir() . '/alista-view-' . getmypid();
        @mkdir($dir);
        file_put_contents("$dir/t.php", '<?= $back("/familia") ?>|<?= $backLabel("Família") ?>');
        $v = new View($dir);
        $v->query = $query;
        return $v->render('t', [], null);
    }

    public function testDefaultsToLogicalParent(): void
    {
        $this->assertSame('/familia|Família', $this->render([]));
    }

    public function testUsesInternalReturnPath(): void
    {
        $this->assertSame('/familia/grupos/3|Voltar', $this->render(['volta' => '/familia/grupos/3']));
    }

    public function testRejectsExternalTargets(): void
    {
        foreach (['//evil.example', 'https://evil.example', '/\\evil', "/a\r\nb", ['x']] as $bad) {
            $this->assertSame('/familia|Família', $this->render(['volta' => $bad]));
        }
    }
}

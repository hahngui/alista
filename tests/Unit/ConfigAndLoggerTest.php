<?php
declare(strict_types=1);

namespace Tests\Unit;

use App\Core\Config;
use App\Core\Logger;
use Tests\TestCase;

final class ConfigAndLoggerTest extends TestCase
{
    public function testDottedAccessAndOverride(): void
    {
        $c = Config::fromArray(['db' => ['host' => 'a', 'port' => 1]])->with(['db' => ['port' => 2]]);
        $this->assertSame('a', $c->get('db.host'));
        $this->assertSame(2, $c->get('db.port'));
        $this->assertSame('x', $c->get('nada.aqui', 'x'));
    }

    public function testRepositoryDefaultsHaveNoSecrets(): void
    {
        $defaults = require ALISTA_ROOT . '/config/config.php';
        $this->assertSame('', $defaults['db']['password']);
        $this->assertSame('', $defaults['resend']['api_key']);
        $this->assertSame('', $defaults['ai']['openai_key']);
        $this->assertSame('', $defaults['ai']['anthropic_key']);
    }

    public function testLoggerScrubsSensitiveKeys(): void
    {
        $out = Logger::scrub(['email' => 'a@b', 'code' => '123456', 'nested' => ['api_key' => 'sk', 'ok' => 1]]);
        $this->assertSame('[omitido]', $out['code']);
        $this->assertSame('[omitido]', $out['nested']['api_key']);
        $this->assertSame(1, $out['nested']['ok']);
    }
}

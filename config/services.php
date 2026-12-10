<?php
declare(strict_types=1);

use App\Core\Config;
use App\Core\Container;
use App\Core\Database;
use App\Core\Migrator;
use App\Policies\WishPolicy;
use App\Repositories\WishRepository;
use App\Core\Logger;
use App\Services\Ai\AiGateway;
use App\Services\Ai\AnthropicProvider;
use App\Services\Ai\HttpJson;
use App\Services\Ai\OpenAiProvider;
use App\Services\DiagnosticsService;
use App\Services\Http\SafeHttpClient;
use App\Services\Http\UrlGuard;
use App\Services\Import\AiInterpreter;
use App\Services\Import\ImportService;
use App\Services\Import\PageExtractor;
use App\Services\MediaService;
use App\Services\NotificationService;
use App\Services\UnitService;
use App\Services\WishService;

/** Registro de Services, Repositories e Policies. Cada etapa acrescenta os seus aqui. */
return static function (Container $c): void {
    $c->set(DiagnosticsService::class, static fn (Container $c) => new DiagnosticsService($c->get(Config::class), $c->get(Database::class), $c->get(Migrator::class)));
    $c->set(WishRepository::class, static fn (Container $c) => new WishRepository($c->get(Database::class)));
    $c->set(WishPolicy::class, static fn (Container $c) => new WishPolicy($c->get(Database::class)));

    // E2 — desejos, mídia e importação
    $c->set(UrlGuard::class, static function (Container $c) {
        $own = array_filter([(string) parse_url((string) $c->get(Config::class)->get('app.url'), PHP_URL_HOST), 'alista.com.br', 'www.alista.com.br']);
        return new UrlGuard(array_values($own));
    });
    $c->set(SafeHttpClient::class, static fn (Container $c) => new SafeHttpClient(
        $c->get(UrlGuard::class),
        (int) $c->get(Config::class)->get('limits.http_timeout', 6),
        (int) $c->get(Config::class)->get('limits.http_max_bytes', 3000000),
    ));
    $c->set(HttpJson::class, static fn () => new HttpJson());
    $c->set(AiGateway::class, static function (Container $c) {
        $cfg = $c->get(Config::class);
        $http = $c->get(HttpJson::class);
        return new AiGateway(
            [
                new OpenAiProvider($http, (string) $cfg->get('ai.openai_key', ''), (string) $cfg->get('ai.openai_model', '')),
                new AnthropicProvider($http, (string) $cfg->get('ai.anthropic_key', ''), (string) $cfg->get('ai.anthropic_model', ''), (string) $cfg->get('ai.anthropic_effort', 'low')),
            ],
            $c->get(Database::class),
            $c->get(Logger::class),
            (int) $cfg->get('ai.user_daily_calls', 60),
            (int) round(((float) $cfg->get('ai.global_daily_usd', 5.0)) * 1_000_000),
            (array) $cfg->get('ai.pricing', []),
        );
    });
    $c->set(AiInterpreter::class, static fn (Container $c) => new AiInterpreter($c->get(AiGateway::class)));
    $c->set(NotificationService::class, static fn (Container $c) => new NotificationService($c->get(Database::class)));
    $c->set(MediaService::class, static fn (Container $c) => new MediaService($c->get(Database::class), $c->get(Config::class)->path('private') . '/media', $c->get(SafeHttpClient::class)));
    $c->set(UnitService::class, static fn (Container $c) => new UnitService($c->get(Database::class), $c->get(WishPolicy::class), $c->get(NotificationService::class), (int) $c->get(Config::class)->get('limits.max_quantity', 99)));
    $c->set(WishService::class, static fn (Container $c) => new WishService($c->get(Database::class), $c->get(WishPolicy::class), $c->get(UnitService::class), (int) $c->get(Config::class)->get('limits.max_quantity', 99)));
    $c->set(ImportService::class, static fn (Container $c) => new ImportService(
        $c->get(Database::class), $c->get(WishService::class), $c->get(SafeHttpClient::class), new PageExtractor(),
        $c->get(AiInterpreter::class), $c->get(MediaService::class), $c->get(Logger::class),
    ));
};

<?php
declare(strict_types=1);

use App\Core\Config;
use App\Core\Container;
use App\Core\Database;
use App\Core\Migrator;
use App\Policies\WishPolicy;
use App\Core\Secrets;
use App\Core\Session;
use App\Policies\GroupPolicy;
use App\Policies\ProfilePolicy;
use App\Services\AccountService;
use App\Services\Audit;
use App\Services\Auth;
use App\Services\AuthCodeService;
use App\Services\BotGuard;
use App\Services\GroupService;
use App\Services\Mail\DevMailer;
use App\Services\Mail\EmailService;
use App\Services\Mail\Mailer;
use App\Services\Mail\MemoryMailer;
use App\Services\Mail\ResendMailer;
use App\Services\ProfileService;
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
use App\Services\RecipientExit;
use App\Services\ReservationService;
use App\Services\CollectiveService;
use App\Services\ExchangeService;
use App\Services\IdeaService;
use App\Services\DiscoveryService;
use App\Services\PriceService;
use App\Services\AccountDataService;
use App\Services\CommunicationService;
use App\Services\OpsService;
use App\Services\Push\WebPush;
use App\Services\PushService;
use App\Services\OccasionService;
use App\Services\QuestionService;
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
    $c->set(\App\Services\TeaseService::class, static fn (Container $c) => new \App\Services\TeaseService($c->get(Database::class), $c->get(Secrets::class), $c->get(Config::class)));
    $c->set(UnitService::class, static fn (Container $c) => new UnitService($c->get(Database::class), $c->get(WishPolicy::class), $c->get(NotificationService::class), (int) $c->get(Config::class)->get('limits.max_quantity', 99)));
    $c->set(ReservationService::class, static fn (Container $c) => new ReservationService($c->get(Database::class), $c->get(WishPolicy::class), $c->get(NotificationService::class)));
    $c->set(CollectiveService::class, static fn (Container $c) => new CollectiveService($c->get(Database::class), $c->get(ProfilePolicy::class), $c->get(WishPolicy::class), $c->get(NotificationService::class)));
    $c->set(ExchangeService::class, static fn (Container $c) => new ExchangeService($c->get(Database::class), $c->get(GroupPolicy::class), $c->get(ProfilePolicy::class), $c->get(NotificationService::class)));
    $c->set(QuestionService::class, static fn (Container $c) => new QuestionService($c->get(Database::class), $c->get(ProfilePolicy::class), $c->get(WishPolicy::class), $c->get(NotificationService::class)));
    $c->set(OccasionService::class, static fn (Container $c) => new OccasionService($c->get(Database::class), $c->get(GroupPolicy::class), $c->get(ProfilePolicy::class), $c->get(NotificationService::class)));
    $c->set(PriceService::class, static fn (Container $c) => new PriceService(
        $c->get(Database::class), $c->get(WishPolicy::class), $c->get(SafeHttpClient::class), new PageExtractor(), $c->get(NotificationService::class),
        $c->get(Logger::class), (int) $c->get(Config::class)->get('prices.interval_hours', 24),
    ));
    $c->set(DiscoveryService::class, static fn (Container $c) => new DiscoveryService(
        $c->get(Database::class), $c->get(WishPolicy::class), $c->get(AiGateway::class), $c->get(SafeHttpClient::class), new PageExtractor(), $c->get(UrlGuard::class),
    ));
    $c->set(WebPush::class, static function (Container $c): WebPush {
        $cfg = $c->get(Config::class);
        return new WebPush(
            (string) $cfg->get('push.public_key', ''), (string) $cfg->get('push.private_key', ''), (string) $cfg->get('push.subject', ''),
            null, ($conf = (string) $cfg->get('push.openssl_conf', '')) !== '' ? $conf : null,
        );
    });
    $c->set(PushService::class, static fn (Container $c) => new PushService($c->get(Database::class), $c->get(CommunicationService::class), $c->get(WebPush::class), $c->get(Logger::class)));
    $c->set(AccountDataService::class, static fn (Container $c) => new AccountDataService($c->get(Database::class), $c->get(RecipientExit::class), $c->get(Audit::class)));
    $c->set(RecipientExit::class, static fn (Container $c) => new RecipientExit($c->get(NotificationService::class)));
    $c->set(OpsService::class, static fn (Container $c) => new OpsService($c->get(Database::class), $c->get(DiagnosticsService::class)));
    $c->set(CommunicationService::class, static fn (Container $c) => new CommunicationService(
        $c->get(Database::class), $c->get(EmailService::class), $c->get(Secrets::class), $c->get(ProfilePolicy::class), $c->get(WishPolicy::class), $c->get(GroupPolicy::class), $c->get(Logger::class),
    ));
    $c->set(IdeaService::class, static fn (Container $c) => new IdeaService($c->get(Database::class), $c->get(ProfilePolicy::class), $c->get(WishPolicy::class), $c->get(NotificationService::class)));
    $c->set(WishService::class, static fn (Container $c) => new WishService($c->get(Database::class), $c->get(WishPolicy::class), $c->get(UnitService::class), (int) $c->get(Config::class)->get('limits.max_quantity', 99), $c->get(MediaService::class)));
    $c->set(ImportService::class, static fn (Container $c) => new ImportService(
        $c->get(Database::class), $c->get(WishService::class), $c->get(SafeHttpClient::class), new PageExtractor(),
        $c->get(AiInterpreter::class), $c->get(MediaService::class), $c->get(Logger::class),
    ));

    // MCP: assistentes conectados por OAuth
    $c->set(\App\Services\Mcp\OAuthServer::class, static fn (Container $c) => new \App\Services\Mcp\OAuthServer(
        $c->get(Database::class), $c->get(SafeHttpClient::class), (string) $c->get(Config::class)->get('app.url', ''),
        (int) $c->get(Config::class)->get('mcp.access_ttl', 3600), (int) $c->get(Config::class)->get('mcp.refresh_ttl', 7776000),
    ));
    $c->set(\App\Services\Mcp\McpTools::class, static fn (Container $c) => new \App\Services\Mcp\McpTools($c, (string) $c->get(Config::class)->get('app.url', '')));
    $c->set(\App\Services\Mcp\McpServer::class, static fn (Container $c) => new \App\Services\Mcp\McpServer($c->get(\App\Services\Mcp\McpTools::class)));

    // E1: pessoas, grupos, autenticação e e-mail
    $c->set(Secrets::class, static fn (Container $c) => new Secrets($c->get(Config::class)));
    $c->set(Mailer::class, static function (Container $c): Mailer {
        $cfg = $c->get(Config::class);
        return match ((string) $cfg->get('mail.driver', 'resend')) {
            'memory' => new MemoryMailer(),
            'dev' => new DevMailer($cfg->path('private') . '/dev-mail', (string) $cfg->get('app.env', 'production')),
            default => new ResendMailer((string) $cfg->get('resend.api_key', ''), (string) $cfg->get('resend.from', 'A Lista <ola@alista.com.br>')),
        };
    });
    $c->set(EmailService::class, static fn (Container $c) => new EmailService($c->get(Database::class), $c->get(Mailer::class), $c->get(Logger::class), (string) $c->get(Config::class)->get('app.url', '')));
    $c->set(Audit::class, static fn (Container $c) => new Audit($c->get(Database::class)));
    $c->set(ProfilePolicy::class, static fn (Container $c) => new ProfilePolicy($c->get(Database::class)));
    $c->set(GroupPolicy::class, static fn (Container $c) => new GroupPolicy($c->get(Database::class)));
    $c->set(BotGuard::class, static fn (Container $c) => new BotGuard($c->get(Database::class), $c->get(Secrets::class), $c->get(Session::class)));
    $c->set(AuthCodeService::class, static fn (Container $c) => new AuthCodeService($c->get(Database::class), $c->get(Secrets::class), $c->get(EmailService::class)));
    $c->set(Auth::class, static fn (Container $c) => new Auth($c->get(Database::class), $c->get(Session::class), $c->get(Config::class), $c->get(Secrets::class), $c->get(ProfilePolicy::class), $c->get(\App\Core\Cookies::class)));
    $c->set(AccountService::class, static fn (Container $c) => new AccountService($c->get(Database::class), $c->get(EmailService::class), $c->get(Audit::class)));
    $c->set(GroupService::class, static fn (Container $c) => new GroupService($c->get(Database::class), $c->get(GroupPolicy::class), $c->get(ProfilePolicy::class), $c->get(EmailService::class), $c->get(Audit::class), $c->get(NotificationService::class)));
    $c->set(ProfileService::class, static fn (Container $c) => new ProfileService($c->get(Database::class), $c->get(ProfilePolicy::class), $c->get(EmailService::class), $c->get(Audit::class), $c->get(NotificationService::class), $c->get(RecipientExit::class)));
};

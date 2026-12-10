<?php
declare(strict_types=1);

use App\Core\Config;
use App\Core\Container;
use App\Core\Database;
use App\Core\Migrator;
use App\Policies\WishPolicy;
use App\Repositories\WishRepository;
use App\Services\DiagnosticsService;

/** Registro de Services, Repositories e Policies. Cada etapa acrescenta os seus aqui. */
return static function (Container $c): void {
    $c->set(DiagnosticsService::class, static fn (Container $c) => new DiagnosticsService($c->get(Config::class), $c->get(Database::class), $c->get(Migrator::class)));
    $c->set(WishRepository::class, static fn (Container $c) => new WishRepository($c->get(Database::class)));
    $c->set(WishPolicy::class, static fn (Container $c) => new WishPolicy($c->get(Database::class)));
};

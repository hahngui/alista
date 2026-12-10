<?php
declare(strict_types=1);

/**
 * Executor de testes sem dependências.
 *   php bin/test.php                 todos
 *   php bin/test.php Unit            só uma pasta de tests/
 *   php bin/test.php WishProjection  filtra por nome de classe ou método
 * Sai com código 1 se algum teste falhar.
 */
$config = require dirname(__DIR__) . '/app/bootstrap.php';
$GLOBALS['ALISTA_CONFIG'] = $config;

spl_autoload_register(static function (string $class): void {
    if (str_starts_with($class, 'Tests\\')) {
        $file = ALISTA_ROOT . '/tests/' . str_replace('\\', '/', substr($class, 6)) . '.php';
        if (is_file($file)) {
            require $file;
        }
    }
});
require_once ALISTA_ROOT . '/tests/TestCase.php';

$filter = $argv[1] ?? '';
$files = [];
$it = new RecursiveIteratorIterator(new RecursiveDirectoryIterator(ALISTA_ROOT . '/tests', FilesystemIterator::SKIP_DOTS));
foreach ($it as $f) {
    if (str_ends_with($f->getFilename(), 'Test.php')) {
        $files[] = $f->getPathname();
    }
}
sort($files);

$pass = $fail = $skip = $assertions = 0;
$failures = [];
foreach ($files as $file) {
    $rel = substr($file, strlen(ALISTA_ROOT . '/tests/'), -4);
    $class = 'Tests\\' . str_replace('/', '\\', $rel);
    require_once $file;
    foreach (get_class_methods($class) as $method) {
        if (!str_starts_with($method, 'test')) {
            continue;
        }
        if ($filter !== '' && !str_contains("$rel::$method", $filter)) {
            continue;
        }
        $t = new $class();
        try {
            $t->setUp();
            try {
                $t->$method();
            } finally {
                $t->tearDown();
            }
            $pass++;
            echo '.';
        } catch (Tests\Skipped $e) {
            $skip++;
            echo 'S';
            $failures[] = "PULADO $class::$method — " . $e->getMessage();
        } catch (Throwable $e) {
            $fail++;
            echo 'F';
            $failures[] = "FALHOU $class::$method\n  " . $e::class . ': ' . $e->getMessage() . "\n  em " . $e->getFile() . ':' . $e->getLine();
        }
        $assertions += $t->assertions;
    }
}
echo PHP_EOL . PHP_EOL;
foreach ($failures as $f) {
    echo $f . PHP_EOL;
}
printf("%d passaram, %d falharam, %d pulados, %d asserções.\n", $pass, $fail, $skip, $assertions);
// Em CI (ALISTA_REQUIRE_DB=1), teste pulado por falta de banco conta como falha.
exit($fail > 0 || ($skip > 0 && getenv('ALISTA_REQUIRE_DB')) ? 1 : 0);

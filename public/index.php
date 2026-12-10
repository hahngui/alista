<?php
declare(strict_types=1);

// Único ponto de entrada web. DocumentRoot = public/ (PRD 18.1).
$config = require dirname(__DIR__) . '/app/bootstrap.php';

App\Core\App::boot($config)->handle(App\Core\Request::fromGlobals())->send();

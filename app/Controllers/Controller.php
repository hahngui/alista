<?php
declare(strict_types=1);

namespace App\Controllers;

use App\Core\Container;
use App\Core\Response;
use App\Core\Session;
use App\Core\View;

/** Base dos controllers: só orquestra. Regras ficam em Services; acesso em Policies; SQL em Repositories. */
abstract class Controller
{
    public function __construct(protected Container $c)
    {
    }

    /** @param array<string,mixed> $data */
    protected function view(string $template, array $data = [], int $status = 200, ?string $layout = 'app'): Response
    {
        $session = $this->c->get(Session::class);
        $data += ['csrf' => $session->csrfToken()];
        return Response::html($this->c->get(View::class)->render($template, $data, $layout), $status);
    }

    protected function json(mixed $data, int $status = 200): Response
    {
        return Response::json($data, $status);
    }
}

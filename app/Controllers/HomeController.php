<?php
declare(strict_types=1);

namespace App\Controllers;

use App\Core\Request;
use App\Core\Response;

final class HomeController extends Controller
{
    /** Página pública de entrada. A E1 troca por login/Início conforme a sessão. */
    public function index(Request $request): Response
    {
        return $this->view('pages/landing', ['title' => 'A Lista · Seu app de desejos e presentes'], layout: 'public');
    }
}

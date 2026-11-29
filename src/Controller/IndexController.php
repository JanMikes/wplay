<?php

declare(strict_types=1);

namespace App\Controller;

use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Twig\Environment;

final class IndexController
{
    #[Route('/', methods: ['GET', 'HEAD'])]
    public function index(Environment $twig, #[Autowire('%env(APP_VERSION)%')] string $version): Response
    {
        return new Response($twig->render('index.html.twig', ['v' => substr($version, 0, 12)]), 200, [
            'Cache-Control' => 'no-cache',
            'Content-Security-Policy' => "default-src 'self'; script-src 'self'; style-src 'self' 'unsafe-inline'; img-src 'self' data:; font-src 'self'; connect-src 'self'; frame-ancestors 'none'; base-uri 'none'; form-action 'self'",
        ]);
    }
}

<?php

declare(strict_types=1);

namespace App\Controller;

use Doctrine\DBAL\Connection;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;

final class HealthController
{
    /** Liveness: no dependencies — used by the Docker healthcheck, Traefik LB check and blackbox. */
    #[Route('/-/health-check/liveness', methods: ['GET', 'HEAD'])]
    public function liveness(): Response
    {
        return new Response('OK', 200, ['Cache-Control' => 'no-store', 'Content-Type' => 'text/plain']);
    }

    #[Route('/-/health-check/readiness', methods: ['GET', 'HEAD'])]
    public function readiness(Connection $db): Response
    {
        $db->fetchOne('SELECT 1');

        return new Response('OK', 200, ['Cache-Control' => 'no-store', 'Content-Type' => 'text/plain']);
    }
}

<?php

declare(strict_types=1);

namespace App\Controller;

use App\Auth\User;
use App\Bus\CommandBus;
use App\Bus\CommandRegistry;
use App\Bus\Payload;
use App\Doc\DocumentStore;
use App\Doc\Json;
use App\Doc\StateBuilder;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\CurrentUser;

/** Read model (GET /api/state) and the single write entry point (POST /api/command/{name}). */
final readonly class ApiController
{
    public function __construct(private StateBuilder $state, private CommandBus $bus, private DocumentStore $docs)
    {
    }

    #[Route('/api/state', methods: ['GET'])]
    public function state(Request $request, #[CurrentUser] ?User $user): JsonResponse
    {
        $res = new JsonResponse($this->state->build(max(0, $request->query->getInt('since')), $user));
        $res->headers->set('Cache-Control', 'no-store');

        return $res;
    }

    #[Route('/api/command/{name}', requirements: ['name' => '[A-Za-z]{1,40}'], methods: ['POST'])]
    public function command(string $name, Request $request): JsonResponse
    {
        $payload = Json::decode($request->getContent() ?: '{}');
        $command = CommandRegistry::build($name, Payload::from(\is_array($payload) || $payload instanceof \stdClass ? $payload : []));
        $result = $this->bus->dispatch($command);

        return new JsonResponse(Json::encode(['ok' => true, 'rev' => $this->docs->currentRev(), 'data' => $result]), json: true);
    }
}

<?php

declare(strict_types=1);

namespace App\Controller;

use App\Auth\User;
use App\Doc\AccessDenied;
use App\Doc\DeepMerge;
use App\Doc\DocWriter;
use App\Doc\Json;
use App\Doc\StateBuilder;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\CurrentUser;

final class ApiController
{
    public function __construct(private readonly StateBuilder $state, private readonly DocWriter $writer)
    {
    }

    #[Route('/api/state', methods: ['GET'])]
    public function state(Request $request, #[CurrentUser] ?User $user): JsonResponse
    {
        $since = max(0, $request->query->getInt('since'));
        $res = new JsonResponse($this->state->build($since, $user));
        $res->headers->set('Cache-Control', 'no-store');

        return $res;
    }

    #[Route('/api/doc', methods: ['POST'])]
    public function write(Request $request, #[CurrentUser] ?User $user): JsonResponse
    {
        $body = DeepMerge::toArray(Json::decode($request->getContent() ?: '{}'));
        $op = $body['op'] ?? null;
        $path = $body['path'] ?? null;
        if (!\in_array($op, ['set', 'merge', 'delete'], true) || !\is_string($path)) {
            throw new AccessDenied('Neplatný požadavek.');
        }
        $data = $body['data'] ?? [];
        if (!DeepMerge::isObject($data) && [] !== $data) {
            throw new AccessDenied('Data musí být objekt.');
        }
        $result = $this->writer->write($op, $path, DeepMerge::toArray($data), $user);

        return new JsonResponse(Json::encode(['ok' => true, 'rev' => $result['rev'], 'data' => $result['data']]), json: true);
    }
}

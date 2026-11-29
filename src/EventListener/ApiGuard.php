<?php

declare(strict_types=1);

namespace App\EventListener;

use App\Doc\AccessDenied;
use Symfony\Component\EventDispatcher\Attribute\AsEventListener;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpKernel\Event\ExceptionEvent;
use Symfony\Component\HttpKernel\Event\RequestEvent;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;
use Symfony\Component\HttpKernel\KernelEvents;

/**
 * CSRF defence for the JSON API: every state-changing /api request must carry the custom
 * `X-Requested-With: wplay` header (a cross-site form or simple request cannot set it, and a
 * preflighted one is refused by the browser — no CORS is configured). Runs before the firewall.
 * Also maps API errors to JSON.
 */
final class ApiGuard
{
    #[AsEventListener(event: KernelEvents::REQUEST, priority: 100)]
    public function onRequest(RequestEvent $event): void
    {
        $req = $event->getRequest();
        if (!$event->isMainRequest() || !str_starts_with($req->getPathInfo(), '/api/') || $req->isMethodSafe()) {
            return;
        }
        if ('wplay' !== $req->headers->get('X-Requested-With')) {
            $event->setResponse(new JsonResponse(['code' => 'invalid_argument', 'message' => 'Missing API header.'], 403));
        }
    }

    #[AsEventListener(event: KernelEvents::EXCEPTION)]
    public function onException(ExceptionEvent $event): void
    {
        if (!str_starts_with($event->getRequest()->getPathInfo(), '/api/')) {
            return;
        }
        $e = $event->getThrowable();
        if ($e instanceof AccessDenied) {
            $event->setResponse(new JsonResponse(['code' => 'invalid_argument', 'message' => $e->getMessage() ?: 'Nemáš oprávnění.'], 403));
        } elseif ($e instanceof \JsonException) {
            $event->setResponse(new JsonResponse(['code' => 'invalid_argument', 'message' => 'Neplatný JSON.'], 400));
        } elseif ($e instanceof HttpExceptionInterface) {
            $event->setResponse(new JsonResponse(['code' => 'http_'.$e->getStatusCode(), 'message' => $e->getMessage()], $e->getStatusCode()));
        }
    }
}

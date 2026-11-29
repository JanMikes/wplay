<?php

declare(strict_types=1);

namespace App\EventListener;

use App\Bus\InvalidCommand;
use App\Doc\AccessDenied;
use Symfony\Component\EventDispatcher\Attribute\AsEventListener;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpKernel\Event\ExceptionEvent;
use Symfony\Component\HttpKernel\Event\RequestEvent;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;
use Symfony\Component\HttpKernel\KernelEvents;

/**
 * CSRF defence for the JSON API: EVERY state-changing request (any path — the router decodes
 * `/%61pi/…` to `/api/…`, so no prefix test) must carry the custom
 * `X-Requested-With: wplay` header (a cross-site form or simple request cannot set it, and a
 * preflighted one is refused by the browser — no CORS is configured). Runs before the firewall.
 * Also maps API errors to JSON.
 */
final class ApiGuard
{
    /** Largest accepted request body. No command payload comes anywhere near it. */
    public const int MAX_BODY_BYTES = 393_216;

    #[AsEventListener(event: KernelEvents::REQUEST, priority: 100)]
    public function onRequest(RequestEvent $event): void
    {
        $req = $event->getRequest();
        if (!$event->isMainRequest() || $req->isMethodSafe()) {
            return;
        }
        if ('wplay' !== $req->headers->get('X-Requested-With')) {
            $event->setResponse(new JsonResponse(['code' => 'invalid_argument', 'message' => 'Missing API header.'], 403));

            return;
        }
        // Refuse oversized bodies before anything reads them (Caddy/PHP limits are the outer ring).
        // A body without Content-Length (chunked) is refused too: browsers always send it for fetch().
        $length = $req->headers->get('Content-Length') ?? ('' === (string) $req->server->get('CONTENT_LENGTH', '') ? null : (string) $req->server->get('CONTENT_LENGTH'));
        $chunked = null === $length && str_contains(strtolower((string) $req->headers->get('Transfer-Encoding')), 'chunked');
        if ($chunked || (null !== $length && (!ctype_digit($length) || (int) $length > self::MAX_BODY_BYTES))) {
            $event->setResponse(new JsonResponse(['code' => 'invalid_argument', 'message' => 'Požadavek je příliš velký.'], 413));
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
        } elseif ($e instanceof InvalidCommand) {
            $event->setResponse(new JsonResponse(['code' => 'invalid_argument', 'message' => $e->getMessage()], 400));
        } elseif ($e instanceof \JsonException) {
            $event->setResponse(new JsonResponse(['code' => 'invalid_argument', 'message' => 'Neplatný JSON.'], 400));
        } elseif ($e instanceof HttpExceptionInterface) {
            $event->setResponse(new JsonResponse(['code' => 'http_'.$e->getStatusCode(), 'message' => $e->getMessage()], $e->getStatusCode()));
        }
    }
}

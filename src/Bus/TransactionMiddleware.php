<?php

declare(strict_types=1);

namespace App\Bus;

use App\Doc\DocumentStore;
use Symfony\Component\Messenger\Envelope;
use Symfony\Component\Messenger\Middleware\MiddlewareInterface;
use Symfony\Component\Messenger\Middleware\StackInterface;

/**
 * Runs every command handler inside DocumentStore::transactional(): one Postgres transaction
 * holding the store's advisory write lock, so revisions become visible in commit order.
 * Events dispatched with DispatchAfterCurrentBusStamp are released only after this commits.
 */
final readonly class TransactionMiddleware implements MiddlewareInterface
{
    public function __construct(private DocumentStore $docs)
    {
    }

    public function handle(Envelope $envelope, StackInterface $stack): Envelope
    {
        return $this->docs->transactional(static fn () => $stack->next()->handle($envelope, $stack));
    }
}

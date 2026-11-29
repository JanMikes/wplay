<?php

declare(strict_types=1);

namespace App\Jackpot;

use App\Auth\Actor;
use App\Doc\AccessDenied;
use App\Doc\DocumentStore;
use Symfony\Component\Messenger\Attribute\AsMessageHandler;

#[AsMessageHandler(bus: 'command.bus')]
final readonly class DeleteJackpotPayoutHandler
{
    public function __construct(
        private DocumentStore $docs,
        private Actor $actor,
    ) {
    }

    public function __invoke(DeleteJackpotPayout $c): null
    {
        $this->actor->requireAdmin();
        if (null === $this->docs->get('jackpot', $c->payoutId)) {
            throw new AccessDenied('Výplata nenalezena.');
        }
        $this->docs->delete('jackpot', $c->payoutId);

        return null;
    }
}

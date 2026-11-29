<?php

declare(strict_types=1);

namespace App\Player;

use App\Auth\Actor;
use App\Account\Accounts;
use App\Doc\AccessDenied;
use App\Doc\DocumentStore;
use Symfony\Component\Messenger\Attribute\AsMessageHandler;

#[AsMessageHandler(bus: 'command.bus')]
final readonly class RejectRegistrationHandler
{
    public function __construct(
        private DocumentStore $docs,
        private Actor $actor,
        private PlayerRules $rules,
        private Accounts $accounts,
    ) {
    }

    public function __invoke(RejectRegistration $c): null
    {
        $this->actor->requireAdmin();
        if (empty($this->rules->get($c->playerId)['pending'])) {
            throw new AccessDenied('Hráč nečeká na schválení — použij smazání hráče.');
        }
        $this->accounts->removeForPlayer($c->playerId);
        $this->docs->delete('votes', $c->playerId);
        $this->docs->delete('players', $c->playerId);

        return null;
    }
}

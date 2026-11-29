<?php

declare(strict_types=1);

namespace App\Bus;

use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\Messenger\MessageBusInterface;
use Symfony\Component\Messenger\Stamp\HandledStamp;

/** Dispatches a command synchronously and returns its handler's result. */
final readonly class CommandBus
{
    public function __construct(#[Autowire(service: 'command.bus')] private MessageBusInterface $bus)
    {
    }

    public function dispatch(Command $command): mixed
    {
        return $this->bus->dispatch($command)->last(HandledStamp::class)?->getResult();
    }
}

<?php

declare(strict_types=1);

namespace App\Bus;

use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\Messenger\MessageBusInterface;
use Symfony\Component\Messenger\Stamp\DispatchAfterCurrentBusStamp;

/** Records a domain event; listeners run only after the current command's transaction commits. */
final readonly class EventBus
{
    public function __construct(#[Autowire(service: 'event.bus')] private MessageBusInterface $bus)
    {
    }

    public function record(object $event): void
    {
        $this->bus->dispatch($event, [new DispatchAfterCurrentBusStamp()]);
    }
}

<?php
declare(strict_types=1);

namespace Pereval\Symfony;

use Psr\EventDispatcher\EventDispatcherInterface;

final class EventDispatcherSink implements WebhookSinkInterface
{
    private EventDispatcherInterface $dispatcher;

    public function __construct(EventDispatcherInterface $dispatcher)
    {
        $this->dispatcher = $dispatcher;
    }

    public function deliver(WebhookEvent $event): void
    {
        $this->dispatcher->dispatch($event);
    }
}

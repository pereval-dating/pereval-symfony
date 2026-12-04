<?php
declare(strict_types=1);

namespace Pereval\Symfony;

use Symfony\Component\Messenger\MessageBusInterface;

final class MessengerSink implements WebhookSinkInterface
{
    private MessageBusInterface $dispatcher;

    public function __construct(MessageBusInterface $dispatcher)
    {
        $this->dispatcher = $dispatcher;
    }

    public function deliver(WebhookEvent $event): void
    {
        $this->dispatcher->dispatch($event);
    }
}

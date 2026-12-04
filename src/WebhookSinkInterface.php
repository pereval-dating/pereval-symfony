<?php
declare(strict_types=1);

namespace Pereval\Symfony;

interface WebhookSinkInterface
{
    /** Throw on failure so the sender can retry. */
    public function deliver(WebhookEvent $event): void;
}

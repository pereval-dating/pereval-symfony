<?php
declare(strict_types=1);

namespace Pereval\Symfony;

/** The complete verified envelope, including fields added by newer protocol versions. */
final class WebhookEvent
{
    public array $payload;

    public function __construct(array $payload)
    {
        $this->payload = $payload;
    }
}

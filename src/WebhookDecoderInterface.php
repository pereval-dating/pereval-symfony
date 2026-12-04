<?php
declare(strict_types=1);

namespace Pereval\Symfony;

interface WebhookDecoderInterface
{
    /**
     * @throws InvalidSignature on authentication failure
     * @throws \UnexpectedValueException for malformed authenticated events
     */
    public function decode(string $body, string $signature): WebhookEvent;
}

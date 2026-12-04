<?php
declare(strict_types=1);

namespace Pereval\Symfony;

use Pereval\Webhooks;

final class SdkWebhookDecoder implements WebhookDecoderInterface
{
    private Webhooks $webhooks;

    public function __construct(string $secret)
    {
        if (trim($secret) === '') {
            throw new \InvalidArgumentException('Webhook secret is required');
        }
        $this->webhooks = new Webhooks($secret);
    }

    public function decode(string $body, string $signature): WebhookEvent
    {
        try {
            return new WebhookEvent($this->webhooks->parse($body, $signature));
        } catch (\JsonException $e) {
            throw new \UnexpectedValueException('Invalid JSON', 0, $e);
        } catch (\UnexpectedValueException $e) {
            if (!$this->webhooks->verify($body, $signature)) {
                throw new InvalidSignature('Invalid webhook signature', 0, $e);
            }
            throw $e;
        }
    }
}

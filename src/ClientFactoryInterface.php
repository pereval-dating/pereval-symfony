<?php
declare(strict_types=1);

namespace Pereval\Symfony;

use Pereval\Client;

interface ClientFactoryInterface
{
    public function create(string $apiKey, string $origin, string $webhookSecret, string $commerceKey): Client;
}

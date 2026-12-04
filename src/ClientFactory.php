<?php
declare(strict_types=1);

namespace Pereval\Symfony;

use Pereval\Client;
use Pereval\Logger;
use Pereval\Middleware;
use Pereval\Transport;

final class ClientFactory implements ClientFactoryInterface
{
    private Transport $transport;
    private ?Logger $logger;
    private array $middleware = [];

    /** @param iterable<Middleware> $middleware */
    public function __construct(Transport $transport, ?Logger $logger = null, iterable $middleware = [])
    {
        $this->transport = $transport;
        $this->logger = $logger;
        foreach ($middleware as $layer) {
            if (!$layer instanceof Middleware) {
                throw new \InvalidArgumentException('Expected Pereval middleware');
            }
            $this->middleware[] = $layer;
        }
    }

    public function create(
        string $apiKey,
        string $origin = 'https://api.pereval.dating',
        string $webhookSecret = '',
        string $commerceKey = ''
    ): Client {
        return new Client($apiKey, $origin, $webhookSecret, $commerceKey,
            $this->transport, $this->logger, $this->middleware);
    }
}

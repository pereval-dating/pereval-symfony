<?php
declare(strict_types=1);

use GuzzleHttp\Handler\MockHandler;
use GuzzleHttp\HandlerStack;
use GuzzleHttp\Psr7\HttpFactory;
use GuzzleHttp\Psr7\Response;
use Monolog\Handler\TestHandler;
use Monolog\Logger;
use Pereval\CallableMiddleware;
use Pereval\Client;
use Pereval\Symfony\PerevalServices;
use Pereval\Symfony\WebhookController;
use Pereval\Symfony\WebhookEvent;
use Pereval\Symfony\WebhookSinkInterface;
use Pereval\Transport;
use Symfony\Component\DependencyInjection\ContainerBuilder;
use Symfony\Component\HttpClient\MockHttpClient;
use Symfony\Component\HttpClient\Response\MockResponse;

require __DIR__.'/component.php';

foreach (['symfony', 'guzzle', 'custom'] as $driver) {
    $c = new ContainerBuilder();
    $order = [];
    if ($driver === 'symfony') {
        $c->set('http_client', new MockHttpClient(static function ($method, $url) {
            check($method === 'GET' && $url === 'https://example.org/v2/capabilities', 'Endpoint');
            return new MockResponse('{"ok":true}');
        }));
    } elseif ($driver === 'guzzle') {
        $stack = HandlerStack::create(new MockHandler([new Response(200, [], '{"ok":true}')]));
        $history = [];
        $stack->push(GuzzleHttp\Middleware::history($history));
        $c->set('guzzle', new GuzzleHttp\Client(['handler' => $stack]));
        $c->set('factory', new HttpFactory());
        PerevalServices::psr18($c, 'guzzle', 'factory', 'factory');
    } else {
        $c->set(Transport::class, new class implements Transport {
            public function send(string $method, string $url, array $headers, ?string $body): array
            {
                return [200, 'application/json', '{"ok":true}'];
            }
        });
    }
    foreach ([5, 20] as $priority) {
        $c->set('fn'.$priority, new class($order, $priority) {
            private array $order;
            private int $priority;
            public function __construct(array &$order, int $priority)
            {
                $this->order = &$order;
                $this->priority = $priority;
            }
            public function __invoke(Transport $next, ...$args): array
            {
                $this->order[] = $this->priority;
                return $next->send(...$args);
            }
        });
        $c->register('layer'.$priority, CallableMiddleware::class)
            ->addArgument(new Symfony\Component\DependencyInjection\Reference('fn'.$priority))
            ->addTag('pereval.middleware', ['priority' => $priority]);
    }
    $records = new TestHandler();
    $c->set('logger', new Logger('test', [$records]));
    PerevalServices::psr3($c);
    PerevalServices::client($c, 'fixture-key', 'https://example.org');
    $c->setAlias('test.client', Client::class)->setPublic(true);
    $c->compile();
    check($c->get('test.client')->capabilities->get() === ['ok' => true], $driver);
    check($order === [20, 5], 'Middleware priority');
    check(count($records->getRecords()) === 1 && strpos(json_encode($records->getRecords()), 'fixture-key') === false, 'Log');
    if ($driver === 'guzzle') {
        check(count($history) === 1, 'Native Guzzle middleware');
    }
}

$c = new ContainerBuilder();
$sink = new class implements WebhookSinkInterface {
    public array $seen = [];
    public function deliver(WebhookEvent $event): void
    {
        $this->seen[] = $event->payload;
    }
};
$c->set(WebhookSinkInterface::class, $sink);
PerevalServices::webhooks($c, 'demo');
$c->compile();
$controller = $c->get(WebhookController::class);
$body = '{"id":"one","type":"ping","created_at":"2026-01-01T00:00:00Z","data":{},"extra":1}';
$sign = static fn(string $raw): string => 'sha256='.hash_hmac('sha256', $raw, 'demo');
check($controller(post($body.' ', $sign($body)))->getStatusCode() === 401, 'Raw body');
foreach (['{', '{}'] as $bad) {
    check($controller(post($bad, $sign($bad)))->getStatusCode() === 400, 'Signed invalid event');
}
check($controller(post($body, $sign($body)))->getStatusCode() === 204, 'Signed event');
check($sink->seen === [json_decode($body, true)], 'Single complete envelope');
echo "SDK, Symfony HttpClient, Guzzle, custom transport, middleware, Monolog and signed events OK\n";

$c = new ContainerBuilder();
$factory = new class implements Pereval\Symfony\ClientFactoryInterface {
    public bool $called = false;
    public function create(string $apiKey, string $origin, string $webhookSecret, string $commerceKey): Client
    {
        $this->called = true;
        return new Client($apiKey, $origin, $webhookSecret, $commerceKey,
            new Pereval\SymfonyTransport(new MockHttpClient(new MockResponse('{}'))));
    }
};
$c->set(Pereval\Symfony\ClientFactoryInterface::class, $factory);
PerevalServices::client($c, 'fixture-key');
$c->setAlias('test.factory.client', Client::class)->setPublic(true);
$c->compile();
check($c->get('test.factory.client') instanceof Client && $factory->called, 'Replace factory without default services');
check(!$c->has(WebhookController::class), 'No implicit webhook endpoint');
$c = new ContainerBuilder();
$c->set('http_client', new MockHttpClient(new MockResponse('{}')));
PerevalServices::client($c, 'fixture-key');
$c->setAlias('test.plain', Client::class)->setPublic(true);
$c->compile();
check($c->get('test.plain')->capabilities->get() === [], 'No logger or middleware');
echo "Custom factory and minimal client OK\n";

require __DIR__.'/readiness.php';

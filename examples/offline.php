<?php
declare(strict_types=1);

use Pereval\Client;
use Pereval\Symfony\WebhookController;
use Pereval\Symfony\WebhookEvent;
use Psr\Log\NullLogger;
use Symfony\Component\DependencyInjection\ContainerBuilder;
use Symfony\Component\EventDispatcher\EventDispatcher;
use Symfony\Component\HttpClient\MockHttpClient;
use Symfony\Component\HttpClient\Response\MockResponse;
use Symfony\Component\HttpFoundation\Request;

require getcwd().'/vendor/autoload.php';

$_ENV['PEREVAL_API_KEY'] = 'demo';
$_ENV['PEREVAL_WEBHOOK_SECRET'] = 'offline-only';
$dispatcher = new EventDispatcher();
$dispatcher->addListener(WebhookEvent::class, static function (WebhookEvent $event): void {
    echo 'Received ', $event->payload['id'], PHP_EOL;
});

$container = new ContainerBuilder();
$container->set('event_dispatcher', $dispatcher);
$container->set('http_client', new MockHttpClient(new MockResponse('{"mode":"sandbox","protocol_version":"2.0.0"}')));
$container->set('logger', new NullLogger());
(require __DIR__.'/services.php')($container);
$container->setAlias('example.client', Client::class)->setPublic(true);
$container->compile(true);

echo $container->get('example.client')->capabilities->get()['mode'], PHP_EOL;
$body = '{"id":"evt-1","type":"ping","created_at":"2026-01-01T00:00:00Z","data":{}}';
$signature = 'sha256='.hash_hmac('sha256', $body, $_ENV['PEREVAL_WEBHOOK_SECRET']);
$request = Request::create('/webhooks/pereval', 'POST', [], [], [], ['HTTP_X_NETWORK_SIGNATURE' => $signature], $body);
$response = $container->get(WebhookController::class)($request);
echo $response->getStatusCode(), PHP_EOL;
exit($response->getStatusCode() === 204 ? 0 : 1);

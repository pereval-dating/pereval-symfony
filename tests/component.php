<?php
declare(strict_types=1);

use Pereval\Symfony\InvalidSignature;
use Pereval\Symfony\PerevalServices;
use Pereval\Symfony\WebhookController;
use Pereval\Symfony\WebhookDecoderInterface;
use Pereval\Symfony\WebhookEvent;
use Symfony\Component\DependencyInjection\ContainerBuilder;
use Symfony\Component\EventDispatcher\EventDispatcher;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\Messenger\Handler\HandlersLocator;
use Symfony\Component\Messenger\MessageBus;
use Symfony\Component\Messenger\Middleware\HandleMessageMiddleware;

require_once getcwd().'/vendor/autoload.php';

function check(bool $condition, string $message): void
{
    if (!$condition) {
        throw new RuntimeException($message);
    }
}

function post(string $body, string $signature): Request
{
    return Request::create('/webhooks/pereval', 'POST', [], [], [], ['HTTP_X_NETWORK_SIGNATURE' => $signature], $body);
}

foreach ([false, true] as $messenger) {
    $container = new ContainerBuilder();
    $seen = [];
    $handler = static function (WebhookEvent $event) use (&$seen): void {
        if ($event->payload['id'] === 'fail') {
            throw new UnexpectedValueException('Handler failed');
        }
        $seen[] = $event->payload['id'];
    };
    if ($messenger) {
        $locator = new HandlersLocator([WebhookEvent::class => [$handler]]);
        $container->set('bus', new MessageBus([new HandleMessageMiddleware($locator)]));
        PerevalServices::messenger($container, 'bus');
    } else {
        $dispatcher = new EventDispatcher();
        $dispatcher->addListener(WebhookEvent::class, $handler);
        $container->set('event_dispatcher', $dispatcher);
    }
    $container->set(WebhookDecoderInterface::class, new class implements WebhookDecoderInterface {
        public function decode(string $body, string $signature): WebhookEvent
        {
            if ($signature !== 'fixture') {
                throw new InvalidSignature();
            }
            if ($body === '') {
                throw new UnexpectedValueException();
            }
            return new WebhookEvent(['id' => $body]);
        }
    });
    PerevalServices::webhooks($container, 'unused');
    $container->compile();
    $controller = $container->get(WebhookController::class);
    check($controller(Request::create('/'))->getStatusCode() === 405, 'Method');
    check($controller(Request::create('/', 'POST'))->getStatusCode() === 401, 'Missing signature');
    check($controller(post('id', 'bad'))->getStatusCode() === 401, 'Invalid signature');
    check($controller(post('', 'fixture'))->getStatusCode() === 400 && !$seen, 'Invalid event');
    check($controller(post('one', 'fixture'))->getStatusCode() === 204 && $seen === ['one'], 'Single dispatch');
    $failed = false;
    try {
        $controller(post('fail', 'fixture'));
    } catch (Throwable $e) {
        $failed = strpos($e->getMessage(), 'Handler failed') !== false;
    }
    check($failed, 'Handler exceptions must propagate');
}
echo "Compiled DI, HTTP controller, EventDispatcher and Messenger OK\n";

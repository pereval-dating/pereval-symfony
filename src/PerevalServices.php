<?php
declare(strict_types=1);

namespace Pereval\Symfony;

use Pereval\Client;
use Pereval\Logger;
use Pereval\Psr3Logger;
use Pereval\Psr18Transport;
use Pereval\SymfonyTransport;
use Pereval\Transport;
use Symfony\Component\DependencyInjection\Argument\TaggedIteratorArgument;
use Symfony\Component\DependencyInjection\ContainerBuilder;
use Symfony\Component\DependencyInjection\Reference;

/** Optional shortcuts. All services also work with plain constructor injection. */
final class PerevalServices
{
    public static function client(
        ContainerBuilder $container,
        string $apiKey,
        string $origin = 'https://api.pereval.dating',
        string $webhookSecret = '',
        string $commerceKey = ''
    ): void {
        if (!$container->has(ClientFactoryInterface::class)) {
            if (!$container->has(Transport::class)) {
                self::symfonyHttp($container);
            }
            $container->register(ClientFactoryInterface::class, ClientFactory::class)
                ->setArguments([
                    new Reference(Transport::class),
                    new Reference(Logger::class, ContainerBuilder::NULL_ON_INVALID_REFERENCE),
                    new TaggedIteratorArgument('pereval.middleware'),
                ]);
        }
        $container->register(Client::class, Client::class)
            ->setFactory([new Reference(ClientFactoryInterface::class), 'create'])
            ->setArguments([$apiKey, $origin, $webhookSecret, $commerceKey]);
    }

    public static function symfonyHttp(ContainerBuilder $container, string $client = 'http_client'): void
    {
        $container->register(Transport::class, SymfonyTransport::class)
            ->setArguments([new Reference($client)]);
    }

    public static function psr18(ContainerBuilder $container, string $client, string $requests, string $streams): void
    {
        $container->register(Transport::class, Psr18Transport::class)
            ->setArguments([new Reference($client), new Reference($requests), new Reference($streams)]);
    }

    public static function psr3(ContainerBuilder $container, string $logger = 'logger'): void
    {
        $container->register(Logger::class, Psr3Logger::class)->setArguments([new Reference($logger)]);
    }

    public static function messenger(ContainerBuilder $container, string $bus = 'messenger.default_bus'): void
    {
        $container->register(WebhookSinkInterface::class, MessengerSink::class)
            ->setArguments([new Reference($bus)]);
    }

    public static function webhooks(ContainerBuilder $container, string $secret, string $dispatcher = 'event_dispatcher'): void
    {
        if (!$container->has(WebhookDecoderInterface::class)) {
            $container->register(WebhookDecoderInterface::class, SdkWebhookDecoder::class)
                ->setArguments([$secret]);
        }
        if (!$container->has(WebhookSinkInterface::class)) {
            $container->register(WebhookSinkInterface::class, EventDispatcherSink::class)
                ->setArguments([new Reference($dispatcher)]);
        }
        $container->register(WebhookController::class, WebhookController::class)
            ->setArguments([new Reference(WebhookDecoderInterface::class), new Reference(WebhookSinkInterface::class)])
            ->setPublic(true)
            ->addTag('controller.service_arguments');
    }
}

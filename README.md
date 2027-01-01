# Pereval Symfony

[![Version](https://img.shields.io/packagist/v/pereval-dating/pereval-symfony)](https://packagist.org/packages/pereval-dating/pereval-symfony)
[![Tests](https://github.com/pereval-dating/pereval-symfony/actions/workflows/tests.yml/badge.svg?branch=main)](https://github.com/pereval-dating/pereval-symfony/actions/workflows/tests.yml)
[![License: MIT](https://img.shields.io/badge/license-MIT-blue.svg)](https://github.com/pereval-dating/pereval-symfony/blob/main/LICENSE)
[API documentation](https://pereval.dating/en/docs/) · [API reference](https://pereval.dating/en/docs/reference/)

A standalone Symfony integration for the Pereval PHP SDK. You control routes, listeners and service registration. Use the DI shortcuts or construct just the
objects your application needs. Supports PHP 7.4+ subject to Symfony requirements.

## Partner API 2.5.0

The component requires [pereval-php](https://github.com/pereval-dating/pereval-php)
`^2.5`. When upgrading from 1.x, update any explicit constraints on these packages
together. The old integration targets the retired API. Review your
[API migration](https://pereval.dating/en/docs/changelog/) and verify the installed
SDK with `composer show pereval-dating/pereval-php`.

Store a dedicated test key in Symfony secrets. Before testing writes, call
`$client->capabilities->get()` (`GET /v2/capabilities`). Proceed only if
`mode` is `sandbox` and `protocol_version` is `2.0.0`. Keep keys out of
source control, exception output, request logs and agent prompts.

## Install

```sh
composer require 'pereval-dating/pereval-symfony:^2.0'
```

Composer installs [pereval-php](https://github.com/pereval-dating/pereval-php)
automatically. For the default HTTP and synchronous webhook configuration,
install `symfony/http-client` and `symfony/event-dispatcher` if your app does
not already provide them. Messenger, Guzzle and Monolog are optional.
The component supports Symfony 5.4, 6.4, 7.4 and 8.x with the corresponding
PHP requirements. Use maintained versions in production.

## HTTP client

Install symfony/http-client for the default transport. In a PHP service
configuration file imported by your application, register the client as follows.

```php
use Pereval\Symfony\PerevalServices;
use Symfony\Component\DependencyInjection\ContainerBuilder;

return static function (ContainerBuilder $container): void {
    PerevalServices::client($container, '%env(PEREVAL_API_KEY)%');
};
```

Inject `Pereval\Client` into your own services and call e.g.
`$client->capabilities->get()`. All SDK groups are available. The optional
arguments after the key are HTTPS origin, webhook secret and commerce key.
Keep credentials in Symfony secrets or environment variables.

### Replace services independently

Register your choices before calling `client()` or `webhooks()`.
All references below are Symfony service IDs. The helpers use one default client.
For multiple partners define named instances of ClientFactory and WebhookController
with separate credentials, transports and handlers.

| Extension point | How to supply it |
| --- | --- |
| Symfony HttpClient | `PerevalServices::symfonyHttp($container, 'my.scoped_client')` |
| PSR-18 + PSR-17 | `PerevalServices::psr18($container, 'my.guzzle', 'my.requests', 'my.streams')` |
| Custom HTTP transport | Implement `Pereval\Transport` and alias that interface to your service |
| Monolog or any PSR-3 logger | `PerevalServices::psr3($container, 'monolog.logger.pereval')` |
| Custom logger | Alias `Pereval\Logger` to your implementation. Logging is off by default |
| Client construction | Implement and alias `Pereval\Symfony\ClientFactoryInterface` to own the entire SDK construction |
| Webhook verification | Implement and alias `Pereval\Symfony\WebhookDecoderInterface` |
| Delivery | Implement and alias `Pereval\Symfony\WebhookSinkInterface` |

For Guzzle 7 install guzzlehttp/guzzle and register the following services.
A configured Guzzle HandlerStack (including native middleware) works unchanged.

```php
$container->register('my.guzzle', GuzzleHttp\Client::class);
$container->register('my.factory', GuzzleHttp\Psr7\HttpFactory::class);
PerevalServices::psr18($container, 'my.guzzle', 'my.factory', 'my.factory');
```

### Middleware

Tag any number of services implementing `Pereval\Middleware`. The highest
priority wraps the others. SDK middleware works across transports, including
custom ones. Use `Pereval\CallableMiddleware` for a function accepting
`($next, $method, $url, $headers, $body)` and returning the transport tuple.
Avoid recording credentials, request bodies or identifying URLs. Do not blindly
retry non-idempotent operations.

```yaml
services:
  App\Pereval\Metrics:
    tags:
      - { name: pereval.middleware, priority: 100 }
  App\Pereval\Tracing:
    tags:
      - { name: pereval.middleware, priority: 50 }
```

## Check integration progress with MCP

The updated example requires an MCP-enabled server and a PHP SDK that
provides `Client::forMcp()` (unreleased). It stops before sending a request
with older SDKs. Your REST services keep their existing API key.

Copy [SandboxReadiness.php](examples/SandboxReadiness.php) to
`src/Integration/`. Give this check a dedicated TEST key with `read` and
`diagnostics` through the secret store. Register the example separately.

```php
$container->register(\App\Integration\SandboxReadiness::class)
    ->setArguments([
        new \Symfony\Component\DependencyInjection\Reference('http_client'),
        '%env(PEREVAL_MCP_KEY)%',
    ]);
```

For a standalone, in-memory `ContainerBuilder`, resolve environment
placeholders with `$container->compile(true)` as in the offline example.
Do not dump that in-memory container to disk with resolved secrets.
Symfony applications normally let the framework build the container.

Inject `SandboxReadiness` into an operator command and use `$statuses = $readiness->statuses()`.
For example, `$statuses['events']` shows whether Pereval recorded delivery
through polling or a successful webhook. Verify processing in your own system
separately. The eleven network steps record past successes.
Check `delivery_errors` separately and complete the
[platform checks](https://pereval.dating/en/docs/testing/#mcp-readiness) yourself.
An incomplete response raises an exception. Never use this report to authorize a launch.

The example calls `tools/list`, then uses `tools/call` for `capabilities` and
`get_readiness`. It stops on a live key, an
unexpected protocol, a missing tool or an error. Catch `Throwable` at your
command boundary and return a generic failure. HTTP 200 can still carry a
JSON-RPC error or a tool result with `isError: true`.

Run the check manually. A successful TEST capabilities request can mark `auth`.
The diagnostic and readiness tools themselves do not consume events or
advance the checklist. They count against request limits.

### Choose the right endpoint

- Use [`search_docs`](https://pereval.dating/en/docs/agent-kit/#mcp-docs) at
  `https://pereval.dating/mcp/docs` without credentials. Send only public questions.
- Try [fictional profiles](https://pereval.dating/en/docs/agent-kit/#mcp-playground)
  at `https://api.pereval.dating/mcp/playground` without a key. Keep the
  session token private, replace it after reset and close the session when done.
  Use a separate MCP client for these two public endpoints. The SDK's
  `$client->mcp->demo('tools/list')` targets the fixed demo at `/mcp/demo`.
- For your platform, `$client->mcp->call('tools/list')` uses `/mcp` with
  the dedicated key for that environment. Keep the REST key out of the agent.
  On LIVE, the default tools are `capabilities` and `list_languages`.
  Only diagnostics, aggregate analytics and platform settings can be added.
  Member data, actions, events and Commerce are TEST-only over MCP.
  Check the tool list again after changing the key. If the agent previously
  held a REST key, rotate it after migrating the application.

| Task | Tools and access |
| --- | --- |
| [Inspect delivery](https://pereval.dating/en/docs/agent-kit/#mcp-diagnostics) | `get_diagnostics` needs `read` and `diagnostics`. |
| [Review progress](https://pereval.dating/en/docs/agent-kit/#mcp-readiness-call) | `get_readiness` needs the same permissions on a test connection. |
| [Rehearse nine scenarios](https://pereval.dating/en/docs/agent-kit/#mcp-scenarios) | Test only. `run_sandbox_checks` needs `read`, `write` and `delete`. Ask for explicit approval before sending `confirm: true`. Verify `passed` and `rolled_back`. The exercise creates no checklist credit. |
| [Review settings](https://pereval.dating/en/docs/agent-kit/#mcp-settings) | `get_settings` and `preview_settings` need `read` and `settings`. Show the owner the environment, changes and effects. Only after approval, `apply_settings` also requires `write`, `settings_write`, a single-use `preview_id` from the same key within five minutes, `confirm: true` and any required extra confirmations. |
| [Review audience quality](https://pereval.dating/en/docs/agent-kit/#mcp-analytics) | `get_audience_summary` requires `read` and `analytics` on a live connection. Leave suppressed or unavailable values as `null`. Do not infer individual activity. |

[Tool reference](https://pereval.dating/en/docs/mcp/) ·
[Русский](https://pereval.dating/ru/docs/mcp/) ·
[Deutsch](https://pereval.dating/de/docs/mcp/) ·
[Français](https://pereval.dating/fr/docs/mcp/)

## Signed webhooks

See [service configuration](examples/services.php). Register
`PerevalServices::webhooks($container, '%env(PEREVAL_WEBHOOK_SECRET)%')`
and configure a route explicitly:

```yaml
pereval_webhook:
  path: /webhooks/pereval
  controller: Pereval\Symfony\WebhookController
  methods: [POST]
```

With Symfony EventDispatcher, register a listener for
`Pereval\Symfony\WebhookEvent` (PSR-14). Read the full verified envelope from
`$event->payload`. Supply a different dispatcher ID as the third argument
of `webhooks()` if needed. A dispatcher without listeners silently drops events.

To use Messenger instead, install symfony/messenger, call
`PerevalServices::messenger($container, 'messenger.default_bus')` before
`webhooks()`, and register a handler for WebhookEvent. For asynchronous handling
route that class to your configured durable transport:

```yaml
framework:
  messenger:
    routing:
      'Pereval\Symfony\WebhookEvent': async
```

The SDK checks X-Network-Signature against the original request bytes.
Invalid signatures get 401, malformed signed events 400 and accepted events 204.
Handler and queue failures propagate to Symfony. For async delivery the worker
owns retries after enqueue. Deduplicate by partner and event ID in persistent
storage in the same transaction as your business changes. Delivery is at least once.
Custom decoders must authenticate the unmodified request before parsing it.

## Development

From a source checkout run `composer install`, `composer test` and
`composer test:example`. The [offline example](examples/offline.php) uses
a mock HTTP client and local fixtures. No partner account is needed.
For changes spanning both projects, run
`sh tests/install-local.sh ../pereval-php` with a sibling SDK checkout.

MIT licensed. See [LICENSE](LICENSE).

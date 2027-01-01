# Changelog

## Unreleased

- Use a separate TEST key and MCP capabilities for the readiness example. It requires a PHP SDK with `Client::forMcp()`. Existing REST services are unchanged.

## 2.0.0 — 2027-01-01

- Require `pereval-dating/pereval-php:^2.5` for Partner API 2.5.0.
- Add a [sandbox readiness example](examples/SandboxReadiness.php) with a capability check, tool discovery and validation of network steps.
- Document the public MCP endpoints, sandbox checks, settings approvals and permission-gated audience summaries. See [the upgrade instructions](README.md#partner-api-250).

## 1.1.0 — 2026-12-14

- Require the PHP integration packages with support for Partner API 1.3.0.

## 1.0.0

- Register the Pereval client in Symfony DI with configurable transports, loggers and tagged middleware.
- Authenticate incoming webhooks through the PHP SDK.
- Deliver events through PSR-14, Messenger or a custom handler.

<?php
declare(strict_types=1);

namespace App\Integration;

use Pereval\Client;
use Pereval\SymfonyTransport;
use Symfony\Contracts\HttpClient\HttpClientInterface;

/** Read the network checklist for a dedicated TEST connection on explicit request. */
final class SandboxReadiness
{
    private Client $client;

    public function __construct(
        HttpClientInterface $http,
        string $mcpKey,
        string $origin = 'https://api.pereval.dating'
    ) {
        if (!method_exists(Client::class, 'forMcp')) {
            throw new \LogicException('The MCP example requires a PHP SDK with Client::forMcp().');
        }
        $this->client = Client::forMcp($mcpKey, $origin, new SymfonyTransport($http));
    }

    /** @return array<string,string> Network steps and the separate delivery_errors indicator. */
    public function statuses(): array
    {
        $list = $this->client->mcp->call('tools/list');
        $tools = $list['tools'] ?? null;
        if (!is_array($tools) || (array_key_exists('isError', $list) && $list['isError'] !== false)
            || array_diff(['capabilities', 'get_readiness'], array_column($tools, 'name'))) {
            throw new \RuntimeException('Required MCP tools unavailable.');
        }

        // A successful TEST capabilities call can mark the auth step.
        $result = $this->client->mcp->call('tools/call', [
            'name' => 'capabilities',
            'arguments' => (object) [],
        ]);
        $caps = $result['structuredContent'] ?? null;
        if (!is_array($result) || (array_key_exists('isError', $result) && $result['isError'] !== false)
            || ($caps['mode'] ?? null) !== 'sandbox' || ($caps['protocol_version'] ?? null) !== '2.0.0') {
            throw new \RuntimeException('Expected a sandbox connection on network protocol 2.0.0.');
        }

        $reply = $this->client->mcp->call('tools/call', [
            'name' => 'get_readiness',
            'arguments' => ['language' => 'en'],
        ]);
        $report = $reply['structuredContent'] ?? null;
        if (!is_array($reply) || (array_key_exists('isError', $reply) && $reply['isError'] !== false)
            || ($report['mode'] ?? null) !== 'sandbox'
            || !is_array($report['checks'] ?? null)) {
            throw new \RuntimeException('Readiness unavailable.');
        }

        $expected = ['auth', 'profile', 'feed', 'like', 'match', 'message', 'events',
            'block', 'report', 'hide', 'delete', 'delivery_errors'];
        $statuses = [];
        foreach ($report['checks'] as $check) {
            $id = $check['id'] ?? null;
            $status = $check['status'] ?? null;
            $allowed = $id === 'delivery_errors'
                ? ['error', 'not_checked', 'not_required']
                : ['verified', 'not_checked'];
            if (!in_array($id, $expected, true) || isset($statuses[$id])
                || !in_array($status, $allowed, true)) {
                throw new \UnexpectedValueException('Invalid readiness step.');
            }
            $statuses[$id] = $status;
        }
        if (count($statuses) !== count($expected)) {
            throw new \UnexpectedValueException('Incomplete readiness report.');
        }
        return $statuses;
    }
}

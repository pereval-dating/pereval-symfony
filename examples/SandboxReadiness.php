<?php
declare(strict_types=1);

namespace App\Integration;

use Pereval\Client;

/** Read the network checklist for a dedicated TEST connection on explicit request. */
final class SandboxReadiness
{
    private Client $client;

    public function __construct(Client $client)
    {
        $this->client = $client;
    }

    /** @return array<string,string> Network steps and the separate delivery_errors indicator. */
    public function statuses(): array
    {
        // A successful capabilities request can itself verify the auth step.
        $caps = $this->client->capabilities->get();
        if (($caps['mode'] ?? null) !== 'sandbox' || ($caps['protocol_version'] ?? null) !== '2.0.0') {
            throw new \RuntimeException('Expected a sandbox connection on network protocol 2.0.0.');
        }

        $list = $this->client->mcp->call('tools/list');
        $tools = $list['tools'] ?? null;
        if (!is_array($tools) || (array_key_exists('isError', $list) && $list['isError'] !== false)
            || !in_array('get_readiness', array_column($tools, 'name'), true)) {
            throw new \RuntimeException('This key does not advertise get_readiness.');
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

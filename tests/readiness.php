<?php
declare(strict_types=1);

use App\Integration\SandboxReadiness;
use Pereval\Symfony\PerevalServices;
use Symfony\Component\DependencyInjection\ContainerBuilder;
use Symfony\Component\HttpClient\MockHttpClient;
use Symfony\Component\HttpClient\Response\MockResponse;

require_once __DIR__.'/../examples/SandboxReadiness.php';

$http = new MockHttpClient();
$container = new ContainerBuilder();
$container->set('http_client', $http);
$_ENV['PEREVAL_API_KEY'] = 'fixture-key';
PerevalServices::client($container, '%env(PEREVAL_API_KEY)%', 'https://example.org');
$container->register(SandboxReadiness::class)->setAutowired(true)->setPublic(true);
$container->compile(true);
$service = $container->get(SandboxReadiness::class);

foreach (['ok', 'live', 'wrongProtocol', 'hidden', 'listError', 'toolError', 'missing', 'duplicate', 'falseSuccess', 'ignoredStep', 'wrongMode'] as $case) {
    $calls = [];
    $http->setResponseFactory(static function ($method, $url, $options) use (&$calls, $case) {
        check(in_array('Authorization: Bearer fixture-key', $options['headers'], true), 'Resolved key');
        if ($method === 'GET' && $url === 'https://example.org/v2/capabilities') {
            $calls[] = 'capabilities';
            return new MockResponse(json_encode([
                'mode' => $case === 'live' ? 'live' : 'sandbox',
                'protocol_version' => $case === 'wrongProtocol' ? '1.0.0' : '2.0.0',
            ], JSON_THROW_ON_ERROR));
        }
        check($method === 'POST' && $url === 'https://example.org/mcp', 'Authenticated MCP path');
        $req = json_decode($options['body'], true, 512, JSON_THROW_ON_ERROR);
        $calls[] = $req['method'];
        if ($req['method'] === 'tools/list') {
            $result = ['isError' => $case === 'listError', 'tools' => $case === 'hidden' ? [] : [['name' => 'get_readiness']]];
        } else {
            check($req['method'] === 'tools/call' && $req['params'] === [
                'name' => 'get_readiness', 'arguments' => ['language' => 'en'],
            ], 'Only read readiness');
            $rows = [];
            foreach (['auth', 'profile', 'feed', 'like', 'match', 'message', 'events',
                'block', 'report', 'hide', 'delete', 'delivery_errors'] as $id) {
                $rows[] = ['id' => $id, 'status' => $id === 'auth' ? 'verified' : 'not_checked'];
            }
            if ($case === 'missing') {
                array_pop($rows);
            } elseif ($case === 'duplicate') {
                $rows[1] = $rows[0];
            } elseif ($case === 'falseSuccess') {
                $rows[11]['status'] = 'verified';
            } elseif ($case === 'ignoredStep') {
                $rows[1]['status'] = 'not_required';
            }
            $result = ['isError' => $case === 'toolError', 'structuredContent' => [
                'mode' => $case === 'wrongMode' ? 'live' : 'sandbox', 'checks' => $rows,
            ]];
        }
        return new MockResponse(json_encode(['jsonrpc' => '2.0', 'id' => $req['id'], 'result' => $result], JSON_THROW_ON_ERROR));
    });
    $statuses = null;
    try {
        $statuses = $service->statuses();
    } catch (RuntimeException $e) {
        check($case !== 'ok', 'Unexpected readiness failure');
    }
    $expectedCalls = ['capabilities'];
    if (!in_array($case, ['live', 'wrongProtocol'], true)) {
        $expectedCalls[] = 'tools/list';
        if (!in_array($case, ['hidden', 'listError'], true)) {
            $expectedCalls[] = 'tools/call';
        }
    }
    check($calls === $expectedCalls, 'Request sequence: '.$case);
    check($case === 'ok'
        ? count($statuses) === 12 && $statuses['auth'] === 'verified' && $statuses['feed'] === 'not_checked'
        : $statuses === null, 'Readiness result: '.$case);
}
echo "Sandbox readiness example OK\n";

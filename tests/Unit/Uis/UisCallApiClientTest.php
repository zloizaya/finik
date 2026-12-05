<?php

declare(strict_types=1);

/*
 * Finik — система управленческого финансового учёта
 * Copyright (C) 2026 zloizaya (Sergey Demin) <imperka24@yandex.ru>
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace App\Tests\Unit\Uis;

use App\Module\Uis\Application\Service\UisSettingsServiceInterface;
use App\Module\Uis\Domain\Exception\UisApiException;
use App\Module\Uis\Domain\Exception\UisNotConfiguredException;
use App\Module\Uis\Infrastructure\Client\UisCallApiClient;
use ArrayObject;
use Codeception\Test\Unit;
use GuzzleHttp\Psr7\HttpFactory;
use GuzzleHttp\Psr7\Response;
use Psr\Http\Client\ClientInterface;
use Psr\Http\Message\RequestInterface;
use Psr\Http\Message\ResponseInterface;
use RuntimeException;

use function array_shift;
use function json_decode;
use function str_contains;

final class UisCallApiClientTest extends Unit
{
    /** @var ArrayObject<int, RequestInterface> */
    private ArrayObject $requests;

    public function testEmployeeCallUsesJsonRpcTokenAndEndpoint(): void
    {
        $client = $this->client([
            [200, '{"jsonrpc":"2.0","result":{"call_session_id":"call-1"}}'],
        ]);

        $result = $client->startEmployeeCall('sip/1001', '+79991234567');

        $this->assertSame('call-1', $result['call_session_id']);
        $request = $this->requests[0];
        $this->assertSame('POST', $request->getMethod());
        $this->assertStringEndsWith('/call_api/v4/', (string) $request->getUri());
        $body = json_decode((string) $request->getBody(), true);
        $this->assertSame('2.0', $body['jsonrpc']);
        $this->assertSame('start.employee_call', $body['method']);
        $this->assertSame('test-token', $body['params']['access_token']);
        $this->assertSame('sip/1001', $body['params']['employee']);
        $this->assertSame('+79991234567', $body['params']['phone']);
    }

    public function testEndpointWithCallApiSuffixIsNotDuplicated(): void
    {
        $client = $this->client(
            [[200, '{"result":{"employees":[]}}']],
            'https://uis.example.test/call_api/v4',
        );

        $client->checkConnection();

        $uri = (string) $this->requests[0]->getUri();
        $this->assertStringEndsWith('/call_api/v4/', $uri);
        $this->assertSame(1, substr_count($uri, 'call_api/v4'));
    }

    public function testForbiddenIsMappedToAuthenticationError(): void
    {
        $this->expectException(UisApiException::class);
        $this->expectExceptionMessage('access token');

        $this->client([[403, '{"error":"forbidden"}']])->checkConnection();
    }

    public function testServerErrorIsRetried(): void
    {
        $client = $this->client([
            [500, '{}'],
            [200, '{"result":{"employees":[]}}'],
        ]);

        $this->assertSame(['employees' => []], $client->checkConnection());
        $this->assertCount(2, $this->requests);
    }

    public function testJsonRpcErrorIsMapped(): void
    {
        $this->expectException(UisApiException::class);
        $this->expectExceptionMessage('Ошибка UIS API (-32602)');

        $this->client([[
            200,
            '{"jsonrpc":"2.0","error":{"code":-32602,"message":"Invalid params"}}',
        ]])->checkConnection();
    }

    public function testDisabledIntegrationRejectsCall(): void
    {
        $this->expectException(UisNotConfiguredException::class);

        $settings = $this->createMock(UisSettingsServiceInterface::class);
        $settings->method('isEnabled')->willReturn(false);

        (new UisCallApiClient(
            new class implements ClientInterface {
                public function sendRequest(RequestInterface $request): ResponseInterface
                {
                    throw new RuntimeException('HTTP must not be called.');
                }
            },
            new HttpFactory(),
            $settings,
        ))->checkConnection();
    }

    /** @param list<array{0:int,1:string}> $responses */
    private function client(array $responses, string $endpoint = 'https://uis.example.test'): UisCallApiClient
    {
        $this->requests = new ArrayObject();
        $queue = $responses;

        $http = new class ($queue, $this->requests) implements ClientInterface {
            /** @param list<array{0:int,1:string}> $queue */
            public function __construct(
                private array $queue,
                private ArrayObject $requests,
            ) {
            }

            public function sendRequest(RequestInterface $request): ResponseInterface
            {
                $this->requests->append($request);
                $next = array_shift($this->queue);
                if ($next === null) {
                    throw new RuntimeException('No response prepared.');
                }

                return new Response($next[0], [], $next[1]);
            }
        };

        $settings = $this->createMock(UisSettingsServiceInterface::class);
        $settings->method('isEnabled')->willReturn(true);
        $settings->method('getToken')->willReturn('test-token');
        $settings->method('getApiEndpoint')->willReturn($endpoint);

        return new UisCallApiClient($http, new HttpFactory(), $settings);
    }
}

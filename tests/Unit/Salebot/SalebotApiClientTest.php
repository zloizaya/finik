<?php

declare(strict_types=1);

/*
 * Finik — система управленческого финансового учёта
 * Copyright (C) 2026 zloizaya (Sergey Demin) <imperka24@yandex.ru>
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace App\Tests\Unit\Salebot;

use App\Module\Salebot\Domain\Exception\SalebotApiException;
use App\Module\Salebot\Domain\Service\SalebotSettingsServiceInterface;
use App\Module\Salebot\Infrastructure\Client\SalebotApiClient;
use Codeception\Test\Unit;
use GuzzleHttp\Psr7\HttpFactory;
use GuzzleHttp\Psr7\Response;
use Psr\Http\Client\ClientInterface;
use Psr\Http\Message\RequestInterface;
use Psr\Http\Message\ResponseInterface;
use RuntimeException;

use function array_shift;
use function json_decode;

final class SalebotApiClientTest extends Unit
{
    /** @var list<RequestInterface> */
    private array $requests = [];

    public function testSendMessagePostsClientAndMessage(): void
    {
        $client = $this->client([[200, '{"status":"success","id":42}']]);

        $result = $client->sendMessage('777', 'Привет', 12);

        $this->assertSame(42, $result['id']);
        $request = $this->requests[0];
        $this->assertSame('POST', $request->getMethod());
        $this->assertStringContainsString('/api/test-key/message', (string) $request->getUri());
        $this->assertSame(
            ['client_id' => '777', 'message' => 'Привет', 'message_id' => 12],
            json_decode((string) $request->getBody(), true),
        );
    }

    public function testSaveVariablesUsesSaveVariablesEndpoint(): void
    {
        $client = $this->client([[200, '{"status":"success"}']]);

        $client->saveVariable('777', 'client.phone', '+79990000000');

        $request = $this->requests[0];
        $this->assertStringContainsString('/save_variables', (string) $request->getUri());
        $this->assertSame(
            ['client_id' => '777', 'variables' => ['client.phone' => '+79990000000']],
            json_decode((string) $request->getBody(), true),
        );
    }

    public function testGetClientsPageParsesNextAfterId(): void
    {
        $client = $this->client([[200, '{"clients":[{"id":1,"name":"A"}],"next_after_id":10}']]);

        $page = $client->getClientsPage('5', 100);

        $this->assertSame('10', $page->nextAfterId);
        $this->assertCount(1, $page->clients);
        $this->assertStringContainsString('after_id=5', (string) $this->requests[0]->getUri());
        $this->assertStringContainsString('limit=100', (string) $this->requests[0]->getUri());
    }

    public function testInvalidKeyMappedToAuthenticationException(): void
    {
        $this->expectException(SalebotApiException::class);
        $this->expectExceptionMessage('API-ключ');
        $this->client([[401, '{}']])->checkConnection();
    }

    public function testApiErrorStatusMappedToException(): void
    {
        $this->expectException(SalebotApiException::class);
        $this->client([[400, '{"status":"error","message":"bad"}']])->checkConnection();
    }

    /**
     * @param list<array{0:int,1:string}> $responses
     */
    private function client(array $responses): SalebotApiClient
    {
        $this->requests = [];
        $queue = $responses;

        $http = new class ($queue, $this->requests) implements ClientInterface {
            /** @param list<array{0:int,1:string}> $queue */
            public function __construct(private array $queue, private array &$requests)
            {
            }

            public function sendRequest(RequestInterface $request): ResponseInterface
            {
                $this->requests[] = $request;
                $next = array_shift($this->queue);
                if ($next === null) {
                    throw new RuntimeException('No response prepared.');
                }

                return new Response($next[0], [], $next[1]);
            }
        };

        $settings = $this->createMock(SalebotSettingsServiceInterface::class);
        $settings->method('isEnabled')->willReturn(true);
        $settings->method('getApiKey')->willReturn('test-key');

        return new SalebotApiClient($http, new HttpFactory(), $settings);
    }
}

<?php

declare(strict_types=1);

/*
 * Finik — система управленческого финансового учёта
 * Copyright (C) 2026 zloizaya (Sergey Demin) <imperka24@yandex.ru>
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace App\Tests\Unit\Bizon365;

use App\Module\Bizon365\Domain\Enum\BizonWebinarType;
use App\Module\Bizon365\Domain\Exception\Bizon365ApiException;
use App\Module\Bizon365\Domain\Service\Bizon365SettingsServiceInterface;
use App\Module\Bizon365\Infrastructure\Client\Bizon365ApiClient;
use ArrayObject;
use Codeception\Test\Unit;
use GuzzleHttp\Psr7\HttpFactory;
use GuzzleHttp\Psr7\Response;
use Psr\Http\Client\ClientInterface;
use Psr\Http\Message\RequestInterface;
use Psr\Http\Message\ResponseInterface;
use RuntimeException;

use function array_shift;
use function str_contains;

final class Bizon365ApiClientTest extends Unit
{
    /** @var ArrayObject<int, RequestInterface> */
    private ArrayObject $requests;

    public function testReportsUseTokenAndProjectAndParseTotal(): void
    {
        $client = $this->client([[200, '{"reports":[{"webinarId":"web-1"}],"total":"1"}']]);

        $result = $client->getReports(0, 100);

        $this->assertSame('web-1', $result['items'][0]['webinarId']);
        $this->assertSame(1, $result['total']);
        $request = $this->requests[0];
        $this->assertSame('test-token', $request->getHeaderLine('X-Token'));
        $this->assertStringContainsString('/project-1/reports/getlist', (string) $request->getUri());
        $this->assertStringContainsString('skip=0', (string) $request->getUri());
        $this->assertStringContainsString('limit=100', (string) $request->getUri());
    }

    public function testProjectsDoNotRequireProjectId(): void
    {
        $client = $this->client([[200, '{"projects":[{"id":"project-1","name":"Test"}]}']]);

        $projects = $client->getProjects();

        $this->assertSame('project-1', $projects[0]['id']);
        $this->assertFalse(str_contains((string) $this->requests[0]->getUri(), '/project-1/'));
    }

    public function testForbiddenIsMappedToApiException(): void
    {
        $this->expectException(Bizon365ApiException::class);
        $this->client([[403, '{"message":"forbidden"}']])->getReports();
    }

    public function testServerErrorIsRetried(): void
    {
        $client = $this->client([[500, '{}'], [200, '{"reports":[],"total":0}']]);

        $this->assertSame([], $client->getReports()['items']);
        $this->assertCount(2, $this->requests);
    }

    public function testWebinarTypeMapping(): void
    {
        $this->assertSame(BizonWebinarType::LIVE, BizonWebinarType::fromApi('LiveWebinars'));
        $this->assertSame(BizonWebinarType::AUTO, BizonWebinarType::fromApi('AutoWebinars'));
        $this->assertSame(BizonWebinarType::AUTO, BizonWebinarType::fromApi(null));
    }

    /** @param list<array{0:int,1:string}> $responses */
    private function client(array $responses): Bizon365ApiClient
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

        $settings = $this->createMock(Bizon365SettingsServiceInterface::class);
        $settings->method('getToken')->willReturn('test-token');
        $settings->method('getProjectId')->willReturn('project-1');

        return new Bizon365ApiClient($http, new HttpFactory(), $settings);
    }
}

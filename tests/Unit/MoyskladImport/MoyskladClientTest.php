<?php

declare(strict_types=1);

/*
 * Finik — система управленческого финансового учёта
 * Copyright (C) 2026 zloizaya (Sergey Demin) <imperka24@yandex.ru>
 *
 * This program is free software: you can redistribute it and/or modify
 * it under the terms of the GNU Affero General Public License as published
 * by the Free Software Foundation, either version 3 of the License, or
 * (at your option) any later version.
 *
 * This program is distributed in the hope that it will be useful,
 * but WITHOUT ANY WARRANTY; without even the implied warranty of
 * MERCHANTABILITY or FITNESS FOR A PARTICULAR PURPOSE. See the
 * GNU Affero General Public License for more details.
 *
 * You should have received a copy of the GNU Affero General Public License
 * along with this program. If not, see <https://www.gnu.org/licenses/>.
 */

namespace App\Tests\Unit\MoyskladImport;

use App\Module\MoyskladImport\Application\Service\MoyskladFileLogger;
use App\Module\MoyskladImport\Application\Service\MoyskladSettingsServiceInterface;
use App\Module\MoyskladImport\Domain\Exception\MoyskladClientException;
use App\Module\MoyskladImport\Domain\Exception\MoyskladConfigurationException;
use App\Module\MoyskladImport\Infrastructure\Client\MoyskladClient;
use Codeception\Test\Unit;
use HttpSoft\Message\RequestFactory;
use HttpSoft\Message\Response;
use GuzzleHttp\Psr7\Utils;
use Psr\Http\Client\ClientInterface;
use Psr\Http\Message\RequestInterface;
use Psr\Http\Message\ResponseInterface;

use function array_shift;
use function count;
use function gzencode;
use function is_file;
use function iterator_to_array;
use function json_encode;
use function parse_str;
use function parse_url;
use function sys_get_temp_dir;
use function uniqid;
use function unlink;

final class MoyskladClientTest extends Unit
{
    private string $logFile;

    protected function setUp(): void
    {
        parent::setUp();
        $this->logFile = sys_get_temp_dir() . '/moysklad-client-test-' . uniqid('', true) . '.log';
    }

    protected function tearDown(): void
    {
        if (is_file($this->logFile)) {
            unlink($this->logFile);
        }
        parent::tearDown();
    }

    public function testSendsAuthGzipHeadersAndPaginates(): void
    {
        $http = new QueueHttpClient([
            $this->response(200, ['Content-Type' => 'application/json'], json_encode([
                'rows' => [['id' => '1'], ['id' => '2']],
                'meta' => ['size' => 3, 'limit' => 2, 'offset' => 0],
            ], JSON_THROW_ON_ERROR)),
            $this->response(200, ['Content-Type' => 'application/json'], json_encode([
                'rows' => [['id' => '3']],
                'meta' => ['size' => 3, 'limit' => 2, 'offset' => 2],
            ], JSON_THROW_ON_ERROR)),
        ]);
        $client = $this->createClient($http, 'https://8.8.8.8/api/remap/1.2');

        $rows = iterator_to_array($client->fetchAll('counterparty', [
            'filter' => 'isDeleted=false',
            'limit' => 2,
        ]), false);

        $this->assertSame([['id' => '1'], ['id' => '2'], ['id' => '3']], $rows);
        $this->assertCount(2, $http->requests);

        $first = $http->requests[0];
        $this->assertSame('Bearer test-token', $first->getHeaderLine('Authorization'));
        $this->assertSame('application/json;charset=utf-8', $first->getHeaderLine('Accept'));
        $this->assertSame('gzip', $first->getHeaderLine('Accept-Encoding'));
        $this->assertStringContainsString('/api/remap/1.2/entity/counterparty', (string) $first->getUri());
        parse_str($first->getUri()->getQuery(), $firstQuery);
        $this->assertSame('isDeleted=false', $firstQuery['filter'] ?? null);
        $this->assertSame('2', $firstQuery['limit'] ?? null);
        $this->assertSame('0', $firstQuery['offset'] ?? null);

        parse_str($http->requests[1]->getUri()->getQuery(), $secondQuery);
        $this->assertSame('2', $secondQuery['offset'] ?? null);
    }

    public function testClampsPageLimitForExpand(): void
    {
        $http = new QueueHttpClient([
            $this->response(200, ['Content-Type' => 'application/json'], json_encode([
                'rows' => [['id' => '1']],
                'meta' => ['size' => 1, 'limit' => 100, 'offset' => 0],
            ], JSON_THROW_ON_ERROR)),
        ]);
        $client = $this->createClient($http, 'https://8.8.8.8/api/remap/1.2');

        iterator_to_array($client->fetchAll('counterparty', [
            'expand' => 'group',
            'limit' => 500,
        ]), false);

        parse_str($http->requests[0]->getUri()->getQuery(), $query);
        $this->assertSame('100', $query['limit'] ?? null);
    }

    public function testDecodesGzipResponse(): void
    {
        $body = gzencode(json_encode(['rows' => [['id' => '42']]], JSON_THROW_ON_ERROR), 9);
        $http = new QueueHttpClient([
            $this->response(200, ['Content-Encoding' => 'gzip', 'Content-Type' => 'application/json'], $body),
        ]);
        $client = $this->createClient($http, 'https://8.8.8.8/api/remap/1.2');

        $response = $client->get('entity/counterparty');

        $this->assertSame([['id' => '42']], $response['rows']);
    }

    public function testRetries429And5xx(): void
    {
        $http = new QueueHttpClient([
            $this->response(429, ['X-Lognex-Retry-After' => '1'], ''),
            $this->response(500, [], ''),
            $this->response(200, ['Content-Type' => 'application/json'], json_encode([
                'rows' => [['id' => 'ok']],
            ], JSON_THROW_ON_ERROR)),
        ]);
        $client = $this->createClient($http, 'https://8.8.8.8/api/remap/1.2');

        $response = $client->get('entity/counterparty');

        $this->assertSame([['id' => 'ok']], $response['rows']);
        $this->assertCount(3, $http->requests);
        $this->assertFileExists($this->logFile);
        $this->assertStringContainsString('429', (string) file_get_contents($this->logFile));
    }

    public function testFollowsRedirect(): void
    {
        $http = new QueueHttpClient([
            $this->response(302, ['Location' => '/api/remap/1.2/entity/counterparty?foo=bar'], ''),
            $this->response(200, ['Content-Type' => 'application/json'], json_encode([
                'rows' => [['id' => 'redirected']],
            ], JSON_THROW_ON_ERROR)),
        ]);
        $client = $this->createClient($http, 'https://8.8.8.8/api/remap/1.2');

        $response = $client->get('entity/counterparty');

        $this->assertSame([['id' => 'redirected']], $response['rows']);
        $this->assertCount(2, $http->requests);
        $uri = $http->requests[1]->getUri();
        $this->assertSame('https', $uri->getScheme());
        $this->assertSame('8.8.8.8', $uri->getHost());
        $this->assertSame('/api/remap/1.2/entity/counterparty', $uri->getPath());
        $this->assertSame('foo=bar', $uri->getQuery());
    }

    public function testThrowsApiExceptionOnClientError(): void
    {
        $http = new QueueHttpClient([
            $this->response(401, [], '{"errors":[{"code":"401"}]}'),
        ]);
        $client = $this->createClient($http, 'https://8.8.8.8/api/remap/1.2');

        try {
            $client->get('entity/counterparty');
            $this->fail('Ожидалось исключение клиента API');
        } catch (MoyskladClientException $e) {
            $this->assertSame(401, $e->getStatusCode());
            $this->assertCount(1, $http->requests);
        }
    }

    public function testRequiresTokenOrBasicCredentials(): void
    {
        $http = new QueueHttpClient([]);
        $settings = new StubSettings('', 'https://8.8.8.8/api/remap/1.2');
        $client = new MoyskladClient(
            $http,
            new RequestFactory(),
            $settings,
            new MoyskladFileLogger($this->logFile),
        );

        try {
            $client->get('entity/counterparty');
            $this->fail('Ожидалась ошибка конфигурации без токена');
        } catch (MoyskladConfigurationException $e) {
            $this->assertStringContainsString('авторизац', $e->getMessage());
        }
    }

    private function createClient(ClientInterface $http, string $baseUrl): MoyskladClient
    {
        return new MoyskladClient(
            $http,
            new RequestFactory(),
            new StubSettings('test-token', $baseUrl),
            new MoyskladFileLogger($this->logFile),
            maxAttempts: 3,
            retryBaseDelayMs: 0,
            retryMaxDelayMs: 0,
        );
    }
    private function response(int $status, array $headers = [], string $body = ''): Response
    {
        return new Response($status, $headers, Utils::streamFor($body));
    }
}

final class QueueHttpClient implements ClientInterface
{
    /** @var list<RequestInterface> */
    public array $requests = [];

    /** @param list<ResponseInterface> $responses */
    public function __construct(private array $responses)
    {
    }

    public function sendRequest(RequestInterface $request): ResponseInterface
    {
        $this->requests[] = $request;
        $response = array_shift($this->responses);
        if ($response === null) {
            throw new \RuntimeException('Нет заранее подготовленного ответа');
        }

        return $response;
    }
}

final class StubSettings implements MoyskladSettingsServiceInterface
{
    public function __construct(
        private ?string $token,
        private string $baseUrl,
        private ?string $login = null,
        private ?string $password = null,
    ) {
    }

    public function getToken(): ?string
    {
        return $this->token;
    }

    public function setToken(?string $token): void
    {
        $this->token = $token;
    }

    public function getLogin(): ?string
    {
        return $this->login;
    }

    public function setLogin(?string $login): void
    {
        $this->login = $login;
    }

    public function getPassword(): ?string
    {
        return $this->password;
    }

    public function setPassword(?string $password): void
    {
        $this->password = $password;
    }

    public function getBaseUrl(): string
    {
        return $this->baseUrl;
    }

    public function setBaseUrl(?string $baseUrl): void
    {
        if ($baseUrl !== null) {
            $this->baseUrl = $baseUrl;
        }
    }

    public function isConfigured(): bool
    {
        return ($this->token !== null && $this->token !== '')
            || ($this->login !== null && $this->login !== '' && $this->password !== null && $this->password !== '');
    }
}

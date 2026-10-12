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

namespace App\Tests\Unit\Bank;

use App\Module\Bank\Domain\Exception\ModulbankAccountNotFoundException;
use App\Module\Bank\Domain\Exception\ModulbankApiException;
use App\Module\Bank\Domain\Exception\ModulbankInvalidCredentialsException;
use App\Module\Bank\Domain\Exception\ModulbankRateLimitException;
use App\Module\Bank\Domain\Service\BankAccessToken;
use App\Module\Bank\Domain\Service\BankCredentials;
use App\Module\Bank\Infrastructure\Provider\Modulbank\ModulbankApiClient;
use Codeception\Test\Unit;
use DateTimeImmutable;
use GuzzleHttp\Psr7\HttpFactory;
use Psr\Http\Client\ClientExceptionInterface;
use Psr\Http\Message\RequestInterface;
use Psr\Http\Message\ResponseInterface;
use Psr\Log\NullLogger;
use RuntimeException;

use function array_shift;
use function iterator_to_array;
use function json_decode;
use function json_encode;

use const JSON_UNESCAPED_UNICODE;

/**
 * HTTP-клиент Модульбанка: POST-заголовки/тело, пагинация истории
 * и маппинг ошибок API в доменные исключения.
 *
 * Слушатель отправки — замыкание (не PSR-18-мок): клиент шлёт запросы через
 * `AbstractBankProvider::request()` с ретраями и `usleep`, поэтому тесты
 * гоняют их мимо провайдера — без пауз и повторов.
 */
final class ModulbankApiClientTest extends Unit
{
    /** @var list<RequestInterface> */
    private array $requests = [];

    public function testAccountInfoPostsJsonWithBearerAndSandboxHeaders(): void
    {
        $client = $this->client([
            [200, '[{"Inn":"7736207543","bankAccounts":[{"id":"acc-1","number":"40802810070000000001"}]}]'],
        ]);

        $companies = $client->accountInfo($this->credentials('1'), $this->token());

        $this->assertCount(1, $companies);
        $this->assertCount(1, $this->requests);

        $request = $this->requests[0];
        $this->assertSame('POST', $request->getMethod());
        $this->assertSame('https://api.modulbank.ru/v1/account-info', (string) $request->getUri());
        $this->assertSame('Bearer secret-token', $request->getHeaderLine('Authorization'));
        $this->assertSame('application/json', $request->getHeaderLine('Content-Type'));
        $this->assertSame('application/json', $request->getHeaderLine('Accept'));
        $this->assertSame('on', $request->getHeaderLine('sandbox'));
        $this->assertSame([], json_decode((string) $request->getBody(), true));
    }

    public function testAccountInfoOmitsSandboxHeaderWhenDisabled(): void
    {
        $client = $this->client([[200, '[]']]);
        $client->accountInfo($this->credentials('0'), $this->token());

        $this->assertFalse($this->requests[0]->hasHeader('sandbox'));
    }

    public function testRejectedTokenThrowsInvalidCredentials(): void
    {
        $client = $this->client([[401, '{"message":"Unauthorized"}']]);

        $this->expectException(ModulbankInvalidCredentialsException::class);
        $client->accountInfo($this->credentials('0'), $this->token());
    }

    public function testRateLimitThrowsRateLimitException(): void
    {
        $client = $this->client([[429, '{"message":"Too many requests"}']]);

        $this->expectException(ModulbankRateLimitException::class);
        $client->accountInfo($this->credentials('0'), $this->token());
    }

    public function testAccessDeniedThrowsAccountNotFound(): void
    {
        $client = $this->client([[400, '{"exceptionType":"AccessDenied","message":"Нет доступа к счету"}']]);

        $this->expectException(ModulbankAccountNotFoundException::class);
        $client->accountInfo($this->credentials('0'), $this->token());
    }

    public function testServerErrorThrowsApiExceptionWithStatusCode(): void
    {
        $client = $this->client([[500, 'Internal Server Error']]);

        try {
            $client->accountInfo($this->credentials('0'), $this->token());
            $this->fail('Ожидалось исключение ModulbankApiException.');
        } catch (ModulbankApiException $e) {
            $this->assertSame(500, $e->getCode());
        }
    }

    public function testMaintenanceStatusCarries503CodeForControllerMapping(): void
    {
        $client = $this->client([[503, 'Service Unavailable']]);

        try {
            $client->accountInfo($this->credentials('0'), $this->token());
            $this->fail('Ожидалось исключение ModulbankApiException.');
        } catch (ModulbankApiException $e) {
            // Код 503 контроллер мапит в HTTP 503, остальные сбои — в 502.
            $this->assertSame(503, $e->getCode());
        }
    }

    public function testMalformedJsonThrowsApiException(): void
    {
        $client = $this->client([[200, '<html>oops</html>']]);

        $this->expectException(ModulbankApiException::class);
        $client->accountInfo($this->credentials('0'), $this->token());
    }

    public function testTransportErrorThrowsApiException(): void
    {
        $sender = static function (): ResponseInterface {
            throw new class ('connection refused') extends RuntimeException implements ClientExceptionInterface {
            };
        };

        $client = new ModulbankApiClient(new HttpFactory(), $sender, new NullLogger());

        $this->expectException(ModulbankApiException::class);
        $client->accountInfo($this->credentials('0'), $this->token());
    }

    public function testOperationHistoryPaginatesWithSkipAndStopsOnShortPage(): void
    {
        $client = $this->client([
            [200, (string) json_encode($this->operationRows(50, 1), JSON_UNESCAPED_UNICODE)],
            [200, (string) json_encode($this->operationRows(3, 51), JSON_UNESCAPED_UNICODE)],
        ]);

        $rows = iterator_to_array(
            $client->operationHistory(
                $this->credentials('1'),
                $this->token(),
                'acc/uuid',
                new DateTimeImmutable('2026-10-01'),
                new DateTimeImmutable('2026-10-01'),
            ),
            false,
        );

        $this->assertCount(53, $rows);
        $this->assertCount(2, $this->requests);

        $this->assertSame(
            'https://api.modulbank.ru/v1/operation-history/acc%2Fuuid',
            (string) $this->requests[0]->getUri(),
        );

        $firstBody = json_decode((string) $this->requests[0]->getBody(), true);
        $secondBody = json_decode((string) $this->requests[1]->getBody(), true);

        $this->assertSame(50, $firstBody['records']);
        $this->assertSame(0, $firstBody['skip']);
        $this->assertSame('2026-10-01', $firstBody['from']);
        $this->assertSame('2026-10-01', $firstBody['till']);

        $this->assertSame(50, $secondBody['records']);
        $this->assertSame(50, $secondBody['skip']);
    }

    public function testIsSandboxReadsStringFlags(): void
    {
        $this->assertTrue(ModulbankApiClient::isSandbox($this->credentials('1')));
        $this->assertTrue(ModulbankApiClient::isSandbox($this->credentials('true')));
        $this->assertFalse(ModulbankApiClient::isSandbox($this->credentials('0')));
        $this->assertFalse(ModulbankApiClient::isSandbox(BankCredentials::fromArray(['token' => 't'])));
    }

    /**
     * Клиент с очередью ответов; каждый отправленный запрос накапливается
     * в `$this->requests` для проверок URL/заголовков/тела.
     *
     * @param list<array{int, string}> $responses пары «код HTTP, тело»
     */
    private function client(array $responses): ModulbankApiClient
    {
        $this->requests = [];
        $queue = $responses;

        $sender = function (RequestInterface $request) use (&$queue): ResponseInterface {
            $this->requests[] = $request;

            $next = array_shift($queue);
            if ($next === null) {
                throw new RuntimeException('Ответ не подготовлен в тесте.');
            }

            $response = (new HttpFactory())->createResponse($next[0]);
            $response->getBody()->write($next[1]);

            return $response;
        };

        return new ModulbankApiClient(new HttpFactory(), $sender, new NullLogger());
    }

    private function credentials(string $sandbox): BankCredentials
    {
        return BankCredentials::fromArray(['token' => 'secret-token', 'sandbox' => $sandbox]);
    }

    private function token(): BankAccessToken
    {
        return new BankAccessToken('secret-token');
    }

    /**
     * @return list<array<string, mixed>>
     */
    private function operationRows(int $count, int $startIndex): array
    {
        $rows = [];
        for ($i = 0; $i < $count; ++$i) {
            $rows[] = [
                'id' => 'op-' . ($startIndex + $i),
                'status' => 'Received',
                'category' => 'Debet',
                'amount' => 1000.0,
                'executed' => '2026-10-01T00:00:00',
            ];
        }

        return $rows;
    }
}

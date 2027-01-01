<?php

declare(strict_types=1);

/*
 * Finik — система управленческого финансового учёта
 * Copyright (C) 2026 zloizaya (Sergey Demin) <imperka24@yandex.ru>
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace App\Tests\Unit\DaData;

use App\Module\DaData\Domain\Enum\PartyStatus;
use App\Module\DaData\Domain\Exception\DaDataApiException;
use App\Module\DaData\Domain\Exception\DaDataAuthenticationException;
use App\Module\DaData\Domain\Exception\DaDataQuotaException;
use App\Module\DaData\Domain\Exception\DaDataNotConfiguredException;
use App\Module\DaData\Domain\Exception\DaDataRateLimitException;
use App\Module\DaData\Domain\Service\DaDataSettingsServiceInterface;
use App\Module\DaData\Infrastructure\Client\DaDataClient;
use Codeception\Test\Unit;
use GuzzleHttp\Psr7\HttpFactory;
use GuzzleHttp\Psr7\Response;
use Psr\Http\Client\ClientExceptionInterface;
use Psr\Http\Client\ClientInterface;
use Psr\Http\Message\RequestInterface;
use Psr\Http\Message\ResponseInterface;
use RuntimeException;

use function array_shift;
use function json_decode;

final class DaDataClientTest extends Unit
{
    /** @var list<RequestInterface> */
    private array $requests = [];

    public function testSuggestPartyParsesSuggestionAndSendsAuthHeaders(): void
    {
        $client = $this->client([[
            200,
            '{"suggestions":[{"value":"ООО Ромашка","data":{"inn":"7701234567","kpp":"770101001",'
            . '"ogrn":"1027700132195","name":{"short_with_opf":"ООО Ромашка"},"state":{"status":"ACTIVE"},'
            . '"okved":"62.01","address":{"value":"г. Москва"},"management":{"name":"Иванов И.И."}}}]}',
        ]]);

        $suggestions = $client->suggestParty('7701234567', 1);

        $suggestion = $suggestions[0];
        $this->assertSame('ООО Ромашка', $suggestion->name);
        $this->assertSame('7701234567', $suggestion->inn);
        $this->assertSame('770101001', $suggestion->kpp);
        $this->assertSame('1027700132195', $suggestion->ogrn);
        $this->assertSame(PartyStatus::Active, $suggestion->status);
        $this->assertSame('62.01', $suggestion->okved);
        $this->assertSame('г. Москва', $suggestion->legalAddress);
        $this->assertSame('Иванов И.И.', $suggestion->directorName);

        $request = $this->requests[0];
        $this->assertSame('Token test-api-key', $request->getHeaderLine('Authorization'));
        $this->assertSame('test-secret', $request->getHeaderLine('X-Secret'));
        $this->assertSame(['query' => '7701234567', 'count' => 1], json_decode((string) $request->getBody(), true));
    }

    public function testSuggestPartyWorksWithApiKeyOnlyAndOmitsSecretHeader(): void
    {
        $client = $this->client([[200, '{"suggestions":[]}']], secret: null);

        $this->assertSame([], $client->suggestParty('7701234567', 1));
        $request = $this->requests[0];
        $this->assertSame('Token test-api-key', $request->getHeaderLine('Authorization'));
        $this->assertFalse($request->hasHeader('X-Secret'));
    }

    public function testSuggestPartyRequiresApiKey(): void
    {
        $client = $this->client([[200, '{"suggestions":[]}']], apiKey: null);

        $this->expectException(DaDataNotConfiguredException::class);
        $this->expectExceptionMessage('DaData API key is not configured.');
        $client->suggestParty('7701234567');
    }

    public function testCleanerRequiresSecret(): void
    {
        $client = $this->client(
            [[200, '[{"source":"Москва","result":"г. Москва"}]']],
            secret: null,
        );

        $this->expectException(DaDataNotConfiguredException::class);
        $this->expectExceptionMessage('DaData secret is not configured.');
        $client->cleanAddress('Москва');
    }

    public function testFindPartyByInnReturnsNullForEmptyMatch(): void
    {
        $this->assertNull($this->client([[200, '{"suggestions":[]}']])->findPartyByInn('7701234567'));
    }

    public function testUnauthorizedIsMappedToAuthenticationException(): void
    {
        $this->expectException(DaDataAuthenticationException::class);
        $this->client([[401, '{"message":"unauthorized"}']])->suggestParty('test');
    }

    public function testQuotaIsMappedToQuotaException(): void
    {
        $this->expectException(DaDataQuotaException::class);
        $this->client([[402, '{"message":"quota"}']])->suggestParty('test');
    }

    public function testRateLimitIsRetriedOnceThenMappedToRateLimitException(): void
    {
        $client = $this->client([[429, '{}'], [429, '{}']]);

        $this->expectException(DaDataRateLimitException::class);
        $client->suggestParty('test');
    }

    public function testServerErrorIsRetriedOnce(): void
    {
        $client = $this->client([[500, '{}'], [200, '{"suggestions":[]}']]);

        $this->assertSame([], $client->suggestParty('test'));
        $this->assertCount(2, $this->requests);
    }

    public function testTransportFailureIsMappedToApiException(): void
    {
        $client = $this->client([
            new class ('timeout') extends RuntimeException implements ClientExceptionInterface {},
            new class ('timeout') extends RuntimeException implements ClientExceptionInterface {},
        ]);

        $this->expectException(DaDataApiException::class);
        $client->suggestParty('test');
    }

    public function testCleanAddressReturnsNormalizedValue(): void
    {
        $clean = $this->client([[
            200,
            '[{"source":"Москва Ленина 5","result":"г. Москва, ул. Ленина, д. 5"}]',
        ]])->cleanAddress('Москва Ленина 5');

        $this->assertSame('Москва Ленина 5', $clean->source);
        $this->assertSame('г. Москва, ул. Ленина, д. 5', $clean->value);
    }

    /** @param list<array{0:int,1:string}|ClientExceptionInterface> $responses */
    private function client(array $responses, ?string $apiKey = 'test-api-key', ?string $secret = 'test-secret'): DaDataClient
    {
        $this->requests = [];
        $queue = $responses;

        $http = new class ($queue, $this->requests) implements ClientInterface {
            /** @param list<array{0:int,1:string}|ClientExceptionInterface> $queue */
            public function __construct(private array $queue, private array &$requests)
            {
            }

            public function sendRequest(RequestInterface $request): ResponseInterface
            {
                $this->requests[] = $request;
                $next = array_shift($this->queue);
                if ($next instanceof ClientExceptionInterface) {
                    throw $next;
                }
                if ($next === null) {
                    throw new RuntimeException('No response prepared.');
                }

                return new Response($next[0], [], $next[1]);
            }
        };

        $settings = $this->createMock(DaDataSettingsServiceInterface::class);
        $settings->method('isEnabled')->willReturn(true);
        $settings->method('hasApiKey')->willReturn($apiKey !== null);
        $settings->method('isConfigured')->willReturn($apiKey !== null);
        $settings->method('hasSecret')->willReturn($secret !== null);
        $settings->method('getApiKey')->willReturn($apiKey ?? '');
        $settings->method('getSecret')->willReturn($secret ?? '');
        $settings->method('getSuggestionsUrl')->willReturn('https://suggestions.dadata.ru/suggestions/api/4_1/rs');
        $settings->method('getCleanerUrl')->willReturn('https://cleaner.dadata.ru/api/v1/clean');

        return new DaDataClient($http, new HttpFactory(), $settings);
    }
}

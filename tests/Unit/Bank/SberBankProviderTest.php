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

use App\Module\Bank\Domain\Enum\BankPaymentStatus;
use App\Module\Bank\Domain\Exception\BankAuthenticationException;
use App\Module\Bank\Domain\Exception\SberApiException;
use App\Module\Bank\Domain\Service\BankAccessToken;
use App\Module\Bank\Domain\Service\BankCredentials;
use App\Module\Bank\Domain\Service\BankPaymentOrder;
use App\Module\Bank\Infrastructure\Provider\SberBankProvider;
use Codeception\Test\Unit;
use DateTimeImmutable;
use GuzzleHttp\Psr7\HttpFactory;
use Psr\Http\Client\ClientInterface;
use Psr\Http\Message\RequestInterface;
use Psr\Http\Message\ResponseInterface;
use Psr\Log\NullLogger;
use RuntimeException;

use function array_shift;
use function json_decode;
use function json_encode;
use function parse_str;

use const JSON_THROW_ON_ERROR;
use const JSON_UNESCAPED_UNICODE;

/**
 * СберБизнес: создание РПП без подписи, опрос статуса, Bearer-авторизация
 * и однократный refresh при 401.
 *
 * Запросы идут через `AbstractBankProvider::request()` с паузой rate limiting
 * (200 мс на запрос) — в тестах на 401 их три (~0,6 с).
 */
final class SberBankProviderTest extends Unit
{
    public function testSupportsPaymentStatusPoll(): void
    {
        $provider = $this->provider($this->client([]));

        $this->assertTrue($provider->supportsPaymentStatusPoll());
    }

    public function testSubmitPaymentPostsDraftWithoutDigestSignatures(): void
    {
        $client = $this->client([
            [201, (string) json_encode([
                'bankStatus' => 'CREATED',
                'bankComment' => 'Документ создан',
            ], JSON_UNESCAPED_UNICODE)],
        ]);
        $provider = $this->provider($client);

        $result = $provider->submitPayment(
            $this->credentials(),
            new BankAccessToken('access-token'),
            $this->order(),
        );

        $this->assertSame(BankPaymentStatus::PENDING_SIGNATURE, $result->status);
        $this->assertSame('Документ создан', $result->message);
        $this->assertCount(1, $client->requests);

        $request = $client->requests[0];
        $this->assertSame('POST', $request->getMethod());
        $this->assertSame('https://sber.test/fintech/api/v1/payments', (string) $request->getUri());
        $this->assertSame('Bearer access-token', $request->getHeaderLine('Authorization'));
        $this->assertSame('application/json', $request->getHeaderLine('Content-Type'));

        $body = json_decode((string) $request->getBody(), true, 512, JSON_THROW_ON_ERROR);
        $this->assertSame('123.45', $body['amount']);
        $this->assertSame('01', $body['operationCode']);
        $this->assertSame('42', $body['number']);
        $this->assertSame('2026-11-24', $body['date']);
        $this->assertSame('40802810070000000001', $body['payerAccount']);
        $this->assertSame('40702810000000000002', $body['payeeAccount']);
        $this->assertSame('7736207543', $body['payeeInn']);
        $this->assertArrayNotHasKey('digestSignatures', $body);

        $this->assertNotNull($result->externalId);
        $this->assertSame($body['externalId'], $result->externalId);
        $this->assertSame('CREATED', $result->payload['bankStatus'] ?? null);
    }

    public function testPaymentStatusGetsStateAndMapsImplemented(): void
    {
        $client = $this->client([
            [200, '{"bankStatus":"IMPLEMENTED"}'],
        ]);
        $provider = $this->provider($client);

        $status = $provider->paymentStatus(
            $this->credentials(),
            new BankAccessToken('access-token'),
            'a0000000-0000-4000-8000-000000000001',
        );

        $this->assertSame(BankPaymentStatus::EXECUTED, $status);
        $this->assertCount(1, $client->requests);
        $this->assertSame('GET', $client->requests[0]->getMethod());
        $this->assertSame(
            'https://sber.test/fintech/api/v1/payments/a0000000-0000-4000-8000-000000000001/state',
            (string) $client->requests[0]->getUri(),
        );
        $this->assertSame('Bearer access-token', $client->requests[0]->getHeaderLine('Authorization'));
    }

    public function testPaymentStatusMapsFinalNegative(): void
    {
        $client = $this->client([
            [200, '{"bankStatus":"REFUSEDBYBANK","bankComment":"Отклонён банком"}'],
        ]);
        $provider = $this->provider($client);

        $status = $provider->paymentStatus(
            $this->credentials(),
            new BankAccessToken('access-token'),
            'a0000000-0000-4000-8000-000000000001',
        );

        $this->assertSame(BankPaymentStatus::REJECTED, $status);
    }

    public function testPaymentStatusThrowsWhenStateHasNoStatus(): void
    {
        $provider = $this->provider($this->client([[200, '{}']]));

        $this->expectException(SberApiException::class);
        $provider->paymentStatus(
            $this->credentials(),
            new BankAccessToken('access-token'),
            'a0000000-0000-4000-8000-000000000001',
        );
    }

    public function testSubmitPaymentRefreshesTokenOnceOn401(): void
    {
        $client = $this->client([
            [401, '{"message":"accessToken not found"}'],
            [200, '{"access_token":"fresh-token"}'],
            [201, '{"bankStatus":"CREATED"}'],
        ]);
        $provider = $this->provider($client);

        $result = $provider->submitPayment(
            $this->credentialsWithRefreshToken(),
            new BankAccessToken('stale-token'),
            $this->order(),
        );

        $this->assertSame(BankPaymentStatus::PENDING_SIGNATURE, $result->status);
        $this->assertCount(3, $client->requests);

        $this->assertSame('Bearer stale-token', $client->requests[0]->getHeaderLine('Authorization'));
        $this->assertSame('https://sber.test/oauth', (string) $client->requests[1]->getUri());

        parse_str((string) $client->requests[1]->getBody(), $form);
        $this->assertSame('refresh_token', $form['grant_type'] ?? null);
        $this->assertSame('refresh-token', $form['refresh_token'] ?? null);

        $this->assertSame('Bearer fresh-token', $client->requests[2]->getHeaderLine('Authorization'));
    }

    public function testSubmitPaymentWithoutRefreshTokenThrowsAuthenticationException(): void
    {
        $client = $this->client([
            [401, '{"message":"accessToken not found"}'],
        ]);
        $provider = $this->provider($client);

        try {
            $provider->submitPayment(
                $this->credentials(),
                new BankAccessToken('stale-token'),
                $this->order(),
            );
            $this->fail('Ожидалось исключение BankAuthenticationException.');
        } catch (BankAuthenticationException) {
            $this->assertCount(1, $client->requests);
        }
    }

    public function testSubmitPaymentMapsApiErrorToSystemException(): void
    {
        $provider = $this->provider($this->client([
            [400, '{"cause":"VALIDATION_FAULT","message":"Ошибка валидации"}'],
        ]));

        $this->expectException(SberApiException::class);
        $this->expectExceptionMessage('Ошибка валидации');

        $provider->submitPayment(
            $this->credentials(),
            new BankAccessToken('access-token'),
            $this->order(),
        );
    }

    private function provider(ClientInterface $client): SberBankProvider
    {
        return new SberBankProvider($client, new HttpFactory(), new NullLogger());
    }

    private function credentials(): BankCredentials
    {
        return BankCredentials::fromArray([
            'client_id' => 'client-id',
            'client_secret' => 'client-secret',
            'access_token' => 'access-token',
            'base_url' => 'https://sber.test',
            'oauth_url' => 'https://sber.test/oauth',
        ]);
    }

    private function credentialsWithRefreshToken(): BankCredentials
    {
        return BankCredentials::fromArray([
            'client_id' => 'client-id',
            'client_secret' => 'client-secret',
            'access_token' => 'stale-token',
            'refresh_token' => 'refresh-token',
            'base_url' => 'https://sber.test',
            'oauth_url' => 'https://sber.test/oauth',
        ]);
    }

    private function order(): BankPaymentOrder
    {
        return new BankPaymentOrder(
            number: '42',
            date: new DateTimeImmutable('2026-11-24'),
            amountKopecks: 12345,
            payerAccount: '40802810070000000001',
            payerName: 'ООО Плательщик',
            payerInn: '7700000001',
            payerKpp: '770001001',
            payerBankName: 'Банк плательщика',
            payerBik: '044525225',
            payerCorrAccount: '30101810400000000225',
            recipientAccount: '40702810000000000002',
            recipientName: 'ООО Ромашка',
            recipientInn: '7736207543',
            recipientKpp: '773601001',
            recipientBankName: 'Банк получателя',
            recipientBik: '044525092',
            recipientCorrAccount: '30101810645250000092',
            purpose: 'Оплата поставщику, НДС не облагается',
        );
    }

    /**
     * PSR-18 клиент-очередь: HTTP-статус и тело на каждый запрос.
     *
     * @param list<array{0: int, 1: string}> $responses
     */
    private function client(array $responses): ClientInterface
    {
        return new class ($responses) implements ClientInterface {
            /** @var list<array{0: int, 1: string}> */
            private array $queue;

            /** @var list<RequestInterface> */
            public array $requests = [];

            /**
             * @param list<array{0: int, 1: string}> $responses
             */
            public function __construct(array $responses)
            {
                $this->queue = $responses;
            }

            public function sendRequest(RequestInterface $request): ResponseInterface
            {
                $this->requests[] = $request;

                $response = array_shift($this->queue);
                if ($response === null) {
                    throw new RuntimeException('Ответ не подготовлен в тесте.');
                }

                $psrResponse = (new HttpFactory())->createResponse($response[0]);
                $psrResponse->getBody()->write($response[1]);

                return $psrResponse;
            }
        };
    }
}

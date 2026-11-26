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
use App\Module\Bank\Domain\Exception\BankNotSupportedException;
use App\Module\Bank\Domain\Exception\ModulbankAccountNotFoundException;
use App\Module\Bank\Domain\Exception\ModulbankInvalidCredentialsException;
use App\Module\Bank\Domain\Service\BankAccessToken;
use App\Module\Bank\Domain\Service\BankCredentials;
use App\Module\Bank\Domain\Service\BankPaymentOrder;
use App\Module\Bank\Domain\Service\BankSettingField;
use App\Module\Bank\Infrastructure\Provider\Modulbank\ModulbankBankProvider;
use Codeception\Test\Unit;
use DateTimeImmutable;
use GuzzleHttp\Psr7\HttpFactory;
use Psr\Http\Client\ClientInterface;
use Psr\Http\Message\RequestInterface;
use Psr\Http\Message\ResponseInterface;
use Psr\Log\NullLogger;
use RuntimeException;

use function array_shift;
use function iterator_to_array;
use function json_decode;
use function json_encode;

use const JSON_THROW_ON_ERROR;
use const JSON_UNESCAPED_UNICODE;

/**
 * Провайдер Модульбанк: аутентификация живым account-info (прогрев кэша
 * счетов), выписка дня с резолвом accountId и фильтром статусов,
 * контрагенты из истории операций, передача платежа JSON `/operation-upload`;
 * инкремент не поддерживается.
 *
 * Запросы провайдера идут через `AbstractBankProvider::request()` с паузой
 * rate limiting (200 мс на запрос) — их в тесте немного (~1 с).
 */
final class ModulbankBankProviderTest extends Unit
{
    private const ACCOUNT_NUMBER = '40802810070000000001';

    public function testCodeAndDisplayName(): void
    {
        $provider = $this->provider($this->client([]));

        $this->assertSame('modulbank', $provider->getCode());
        $this->assertSame('Модульбанк', $provider->getDisplayName());
    }

    public function testSettingFieldsDeclareTokenAndSandbox(): void
    {
        $provider = $this->provider($this->client([]));
        $fields = $provider->getSettingFields();

        $this->assertCount(2, $fields);

        $this->assertSame('token', $fields[0]->getKey());
        $this->assertSame(BankSettingField::TYPE_PASSWORD, $fields[0]->getType());
        $this->assertTrue($fields[0]->isRequired());
        $this->assertTrue($fields[0]->isSecret());

        $this->assertSame('sandbox', $fields[1]->getKey());
        $this->assertSame(BankSettingField::TYPE_BOOLEAN, $fields[1]->getType());
        $this->assertFalse($fields[1]->isRequired());
        $this->assertSame('0', $fields[1]->getDefault());
    }

    public function testAuthenticateReturnsTokenAndPostsAccountInfo(): void
    {
        $client = $this->client([$this->accountInfoResponse()]);
        $provider = $this->provider($client);

        $token = $provider->authenticate($this->credentials());

        $this->assertSame('secret-token', $token->getValue());
        $this->assertCount(1, $client->requests);
        $this->assertSame(
            'https://api.modulbank.ru/v1/account-info',
            (string) $client->requests[0]->getUri(),
        );
        $this->assertSame('Bearer secret-token', $client->requests[0]->getHeaderLine('Authorization'));
    }

    public function testAuthenticateWithEmptyTokenThrowsWithoutHttpCall(): void
    {
        $client = $this->client([]);
        $provider = $this->provider($client);

        try {
            $provider->authenticate(BankCredentials::fromArray(['token' => '']));
            $this->fail('Ожидалось исключение ModulbankInvalidCredentialsException.');
        } catch (ModulbankInvalidCredentialsException) {
            $this->assertCount(0, $client->requests);
        }
    }

    public function testFetchStatementMapsOperationsAndFiltersPending(): void
    {
        $client = $this->client([
            $this->accountInfoResponse(),
            (string) json_encode([
                [
                    'id' => 'op-in',
                    'status' => 'Received',
                    'category' => 'Debet',
                    'contragentName' => 'ООО Ромашка',
                    'contragentInn' => '7736207543',
                    'currency' => 'RUR',
                    'amount' => 15000.0,
                    'executed' => '2026-10-01T10:00:00',
                    'paymentPurpose' => 'Оплата по договору',
                ],
                [
                    'id' => 'op-out',
                    'status' => 'Executed',
                    'category' => 'Credit',
                    'contragentName' => 'ИП Иванов',
                    'currency' => 'RUR',
                    'amount' => 2500.5,
                    'executed' => '2026-10-01T12:00:00',
                ],
                [
                    'id' => 'op-draft',
                    'status' => 'Draft',
                    'category' => 'Debet',
                    'currency' => 'RUR',
                    'amount' => 999.0,
                    'executed' => '2026-10-01T13:00:00',
                ],
                [
                    'id' => 'op-canceled',
                    'status' => 'Canceled',
                    'category' => 'Credit',
                    'currency' => 'RUR',
                    'amount' => 100.0,
                    'executed' => '2026-10-01T14:00:00',
                ],
            ], JSON_UNESCAPED_UNICODE),
        ]);
        $provider = $this->provider($client);

        $provider->authenticate($this->credentials());
        $operations = iterator_to_array(
            $provider->fetchStatement(
                $this->credentials(),
                new BankAccessToken('secret-token'),
                self::ACCOUNT_NUMBER,
                new DateTimeImmutable('2026-10-01'),
            ),
            false,
        );

        // Draft/Canceled отфильтрованы, кэш account-info из authenticate.
        $this->assertCount(2, $operations);
        $this->assertCount(2, $client->requests);

        $this->assertSame('op-in', $operations[0]->getOperationId());
        $this->assertSame(1500000, $operations[0]->getAmount());
        $this->assertSame('ООО Ромашка', $operations[0]->getPayerName());
        $this->assertSame('RUB', $operations[0]->getCurrency());

        $this->assertSame('op-out', $operations[1]->getOperationId());
        $this->assertSame(-250050, $operations[1]->getAmount());
        $this->assertSame('ИП Иванов', $operations[1]->getRecipientName());
    }

    public function testFetchStatementThrowsWhenAccountIsUnknownToToken(): void
    {
        $client = $this->client([
            // account-info без нужного счёта.
            (string) json_encode([
                ['bankAccounts' => [['id' => 'other', 'number' => '40702810000000000009']]],
            ], JSON_UNESCAPED_UNICODE),
        ]);
        $provider = $this->provider($client);

        $this->expectException(ModulbankAccountNotFoundException::class);
        // fetchStatement — генератор: исключение выскакивает только при итерации.
        iterator_to_array(
            $provider->fetchStatement(
                $this->credentials(),
                new BankAccessToken('secret-token'),
                self::ACCOUNT_NUMBER,
                new DateTimeImmutable('2026-10-01'),
            ),
            false,
        );
    }

    public function testFetchCorrespondentsDerivedFromOperationHistory(): void
    {
        $client = $this->client([
            $this->accountInfoResponse(),
            (string) json_encode([
                ['contragentName' => 'ООО Ромашка', 'contragentInn' => '7736207543'],
                ['contragentName' => 'ООО Ромашка', 'contragentInn' => '7736207543'],
                ['contragentName' => 'ИП Иванов', 'contragentInn' => ''],
            ], JSON_UNESCAPED_UNICODE),
        ]);
        $provider = $this->provider($client);

        $correspondents = iterator_to_array(
            $provider->fetchCorrespondents($this->credentials(), new BankAccessToken('secret-token')),
            false,
        );

        $this->assertCount(2, $correspondents);
        $this->assertSame('ООО Ромашка', $correspondents[0]->getName());
        $this->assertSame('7736207543', $correspondents[0]->getInn());
        $this->assertStringStartsWith(
            'modulbank:contragent:',
            (string) $correspondents[0]->getExternalId(),
        );
        $this->assertSame('ИП Иванов', $correspondents[1]->getName());
        $this->assertNull($correspondents[1]->getInn());
        $this->assertCount(2, $client->requests);
    }

    public function testSubmitPaymentUsesJsonOperationUpload(): void
    {
        $client = $this->client([
            '{"Id":"273213a6-738d-4b06-bdc8-10896bc5c25e"}',
        ]);
        $provider = $this->provider($client);

        $result = $provider->submitPayment(
            $this->credentials(),
            new BankAccessToken('secret-token'),
            new BankPaymentOrder(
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
                purpose: 'Оплата поставщику Без НДС',
            ),
        );

        $this->assertSame(BankPaymentStatus::PENDING_SIGNATURE, $result->status);
        $this->assertSame('273213a6-738d-4b06-bdc8-10896bc5c25e', $result->externalId);
        $this->assertCount(1, $client->requests);

        $request = $client->requests[0];
        $this->assertSame('/v1/operation-upload', $request->getUri()->getPath());

        $body = json_decode((string) $request->getBody(), true, 512, JSON_THROW_ON_ERROR);
        $this->assertSame('InSigning', $body['parameters']['targetStatus']);
        $this->assertSame(42, $body['payment']['Number']);
        $this->assertSame('24.11.2026', $body['payment']['Date']);
        $this->assertSame(123.45, $body['payment']['Sum']);
        $this->assertSame('ООО Ромашка', $body['payment']['RecipientName']);
        $this->assertSame('7736207543', $body['payment']['RecipientINN']);
        $this->assertSame('0', $body['payment']['TypeIndicator']);
    }

    public function testFetchIncrementThrowsNotSupported(): void
    {
        $provider = $this->provider($this->client([]));

        $this->expectException(BankNotSupportedException::class);
        $provider->fetchIncrement(
            $this->credentials(),
            new BankAccessToken('secret-token'),
            self::ACCOUNT_NUMBER,
        );
    }

    private function provider(ClientInterface $client): ModulbankBankProvider
    {
        return new ModulbankBankProvider($client, new HttpFactory(), new NullLogger());
    }

    private function credentials(): BankCredentials
    {
        return BankCredentials::fromArray(['token' => 'secret-token', 'sandbox' => '1']);
    }

    private function accountInfoResponse(): string
    {
        return (string) json_encode([
            [
                'Inn' => '7736207543',
                'bankAccounts' => [
                    ['id' => 'acc-1', 'number' => self::ACCOUNT_NUMBER],
                ],
            ],
        ], JSON_UNESCAPED_UNICODE);
    }

    /**
     * PSR-18 клиент-очередь: по одному готовому телу (HTTP 200) на запрос,
     * все отправленные запросы накапливаются для проверок.
     *
     * @param list<string> $bodies тела ответов по порядку
     */
    private function client(array $bodies): ClientInterface
    {
        return new class ($bodies) implements ClientInterface {
            /** @var list<string> */
            private array $queue;

            /** @var list<RequestInterface> */
            public array $requests = [];

            /**
             * @param list<string> $bodies
             */
            public function __construct(array $bodies)
            {
                $this->queue = $bodies;
            }

            public function sendRequest(RequestInterface $request): ResponseInterface
            {
                $this->requests[] = $request;

                $body = array_shift($this->queue);
                if ($body === null) {
                    throw new RuntimeException('Ответ не подготовлен в тесте.');
                }

                $response = (new HttpFactory())->createResponse(200);
                $response->getBody()->write($body);

                return $response;
            }
        };
    }
}

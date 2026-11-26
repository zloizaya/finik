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

namespace App\Module\Bank\Infrastructure\Provider\Modulbank;

use App\Module\Bank\Domain\Enum\BankPaymentStatus;
use App\Module\Bank\Domain\Exception\BankNotSupportedException;
use App\Module\Bank\Domain\Exception\ModulbankInvalidCredentialsException;
use App\Module\Bank\Domain\Exception\ModulbankUploadRejectedException;
use App\Module\Bank\Domain\Service\BankAccessToken;
use App\Module\Bank\Domain\Service\BankCorrespondentDto;
use App\Module\Bank\Domain\Service\BankCredentials;
use App\Module\Bank\Domain\Service\BankPaymentOrder;
use App\Module\Bank\Domain\Service\BankPaymentSubmissionResult;
use App\Module\Bank\Domain\Service\BankSettingField;
use App\Module\Bank\Infrastructure\Provider\AbstractBankProvider;
use DateTimeImmutable;
use Psr\Http\Client\ClientInterface;
use Psr\Http\Message\RequestFactoryInterface;
use Psr\Http\Message\RequestInterface;
use Psr\Http\Message\ResponseInterface;
use Psr\Log\LoggerInterface;

use function ctype_digit;
use function is_array;
use function is_scalar;
use function is_string;
use function json_encode;
use function mb_strtolower;
use function microtime;
use function sha1;
use function trim;

use const JSON_UNESCAPED_UNICODE;

/**
 * Провайдер Модульбанк (API v1, `https://api.modulbank.ru/v1`).
 *
 * Авторизация — долгоживущий токен из Личного кабинета (`Bearer <token>`),
 * песочница — заголовок `sandbox: on`. Всё взаимодействие собрано в
 * `ModulbankApiClient` (запросы, пагинация, ошибки), маппинг ответов —
 * в `ModulbankResponseMapper` (чистые функции, покрыты unit-тестами).
 *
 * Особенности: все методы API — POST; `/account-info` выступает «живым»
 * тестовым запросом аутентификации; accountId кэшируется на несколько минут
 * (иначе на каждый день периода пришлось бы дёргать account-info).
 */
final class ModulbankBankProvider extends AbstractBankProvider
{
    private const CODE = 'modulbank';

    /** TTL кэша списка счетов (сек). */
    private const COMPANIES_CACHE_TTL = 300.0;

    private readonly ModulbankApiClient $api;

    /** @var array<string, array{companies: list<array<string, mixed>>, expiresAt: float}> */
    private array $companiesCache = [];

    public function __construct(
        ClientInterface $httpClient,
        RequestFactoryInterface $requestFactory,
        LoggerInterface $logger,
    ) {
        parent::__construct($httpClient, $requestFactory, $logger);

        $this->api = new ModulbankApiClient(
            $requestFactory,
            fn (RequestInterface $request): ResponseInterface => $this->request($request),
            $logger,
        );
    }

    public function getCode(): string
    {
        return self::CODE;
    }

    public function getDisplayName(): string
    {
        return 'Модульбанк';
    }

    /**
     * @return list<BankSettingField>
     */
    public function getSettingFields(): array
    {
        return [
            new BankSettingField(
                'token',
                'Токен API',
                BankSettingField::TYPE_PASSWORD,
                required: true,
                secret: true,
                placeholder: 'Токен из Личного кабинета Модульбанка',
            ),
            new BankSettingField(
                'sandbox',
                'Песочница',
                BankSettingField::TYPE_BOOLEAN,
                default: '0',
            ),
        ];
    }

    /**
     * Токен проверяется живым запросом POST /account-info — он же прогревает
     * кэш счетов для `fetchStatement` и используется кнопкой «Проверить
     * подключение».
     *
     * Ошибки API здесь и дальше — `BankProviderSystemException`:422 для
     * пользователя (не 401, чтобы фронт не разлогинивал сессию Finik).
     */
    public function authenticate(BankCredentials $credentials): BankAccessToken
    {
        $token = trim($credentials->get('token') ?? '');
        if ($token === '') {
            throw ModulbankInvalidCredentialsException::forMissingToken();
        }

        $accessToken = new BankAccessToken($token);
        $this->companies($credentials, $accessToken, fresh: true);

        return $accessToken;
    }

    /**
     * Операции одного дня: сначала accountId по номеру счёта из account-info,
     * затем вся история с пагинацией (records/skip).
     *
     * Проводятся только исполненные операции (`Received`/`PayReceived`/
     * `Executed`); черновики, отклонённые и отменённые пропускаются.
     *
     * @return iterable<\App\Module\Bank\Domain\Service\BankOperationDto>
     */
    public function fetchStatement(
        BankCredentials $credentials,
        BankAccessToken $accessToken,
        string $accountNumber,
        DateTimeImmutable $statementDate,
    ): iterable {
        $accountId = ModulbankResponseMapper::findAccountId(
            $this->companies($credentials, $accessToken),
            $accountNumber,
        );

        $history = $this->api->operationHistory(
            $credentials,
            $accessToken,
            $accountId,
            $statementDate,
            $statementDate,
        );

        foreach ($history as $raw) {
            if (!ModulbankResponseMapper::isExecuted($raw)) {
                continue;
            }

            yield ModulbankResponseMapper::mapOperation($raw);
        }
    }

    /**
     * Инкрементальных выписок у Модульбанка нет — только история за период.
     *
     * @return iterable<\App\Module\Bank\Domain\Service\BankOperationDto>
     */
    public function fetchIncrement(
        BankCredentials $credentials,
        BankAccessToken $accessToken,
        string $accountNumber,
        ?string $lastModifyDate = null,
    ): iterable {
        throw BankNotSupportedException::create(
            'Модульбанк: инкрементальная выписка не поддерживается, используйте синхронизацию за период.',
        );
    }

    /**
     * Отдельного справочника контрагентов у API нет. Собираем уникальных
     * контрагентов из истории операций по всем счетам за последний год.
     *
     * ИНН/название приходят в полях `contragentName` и `contragentInn`.
     * `externalId` стабилен, поэтому повторная синхронизация обновляет
     * существующих контрагентов, а не создаёт дубликаты.
     *
     * @return iterable<BankCorrespondentDto>
     */
    public function fetchCorrespondents(
        BankCredentials $credentials,
        BankAccessToken $accessToken,
    ): iterable {
        $till = new DateTimeImmutable();
        $from = new DateTimeImmutable('-365 days');
        $seen = [];

        foreach ($this->companies($credentials, $accessToken) as $company) {
            $accounts = $company['bankAccounts'] ?? null;
            if (!is_array($accounts)) {
                continue;
            }

            foreach ($accounts as $account) {
                if (!is_array($account)) {
                    continue;
                }

                $accountId = $account['id'] ?? null;
                if (!is_scalar($accountId) || (string) $accountId === '') {
                    continue;
                }

                $rows = $this->api->operationHistory(
                    $credentials,
                    $accessToken,
                    (string) $accountId,
                    $from,
                    $till,
                );

                foreach ($rows as $row) {
                    $name = $row['contragentName'] ?? null;
                    $inn = $row['contragentInn'] ?? null;
                    $name = is_scalar($name) ? trim((string) $name) : '';
                    $inn = is_scalar($inn) ? trim((string) $inn) : '';

                    if ($name === '') {
                        continue;
                    }

                    $key = $inn !== '' ? 'inn:' . $inn : 'name:' . mb_strtolower($name);
                    if (isset($seen[$key])) {
                        continue;
                    }
                    $seen[$key] = true;

                    $rawPayload = json_encode(
                        ['name' => $name, 'inn' => $inn],
                        JSON_UNESCAPED_UNICODE,
                    );

                    yield new BankCorrespondentDto(
                        externalId: 'modulbank:contragent:' . sha1($key),
                        name: $name,
                        inn: $inn !== '' ? $inn : null,
                        rawPayload: is_string($rawPayload) ? $rawPayload : null,
                    );
                }
            }
        }
    }

    /**
     * Передача платежа: POST /operation-upload в JSON-формате.
     *
     * `parameters.targetStatus = InSigning` переводит документ в очередь на
     * подписание (официальный пример Модульбанка). Подпись УКЭП ставится
     * в интернет-банке, поэтому результат — `PENDING_SIGNATURE`.
     *
     * JSON-ответ содержит `Id` платежа и `Error`; `Id` сохраняется как
     * `externalId` для корреляции.
     *
     * @throws ModulbankUploadRejectedException банк вернул ошибку
     */
    public function submitPayment(
        BankCredentials $credentials,
        BankAccessToken $accessToken,
        BankPaymentOrder $order,
    ): BankPaymentSubmissionResult {
        $payment = [
            'Number' => ctype_digit($order->number) ? (int) $order->number : $order->number,
            'Date' => $order->date->format('d.m.Y'),
            'Sum' => $order->amountKopecks / 100,
            'PayerAccount' => $order->payerAccount,
            'RecipientName' => $order->recipientName,
            'RecipientAccount' => $order->recipientAccount,
            'RecipientBankBik' => $order->recipientBik,
            'RecipientBankCorrAccount' => $order->recipientCorrAccount,
            'PaymentPurpose' => $order->purpose,
            'TypeIndicator' => '0',
        ];

        foreach (
            [
                'RecipientINN' => $order->recipientInn,
                'RecipientKPP' => $order->recipientKpp,
                'PayerInn' => $order->payerInn,
            ] as $field => $value
        ) {
            if ($value !== '') {
                $payment[$field] = $value;
            }
        }

        $response = $this->api->operationUploadJson($credentials, $accessToken, $payment, 'InSigning');

        $errors = $this->uploadErrors($response);
        if ($errors !== []) {
            throw ModulbankUploadRejectedException::withErrors($errors);
        }

        /** @var array<string, mixed> $payload */
        $payload = $response;

        $externalId = $response['Id'] ?? null;

        return new BankPaymentSubmissionResult(
            status: BankPaymentStatus::PENDING_SIGNATURE,
            externalId: is_string($externalId) && $externalId !== '' ? $externalId : null,
            message: 'Платёж передан в Модульбанк на подписание.',
            payload: $payload,
        );
    }

    /**
     * Одиночного метода «платёж по Id» у API Модульбанка нет: статус
     * поручения виден только в истории операций счёта. Опрос возвращается
     * `null` — статус придёт webhook'ом или будет выставлен вручную.
     */
    public function paymentStatus(
        BankCredentials $credentials,
        BankAccessToken $accessToken,
        string $externalId,
    ): ?BankPaymentStatus {
        return null;
    }

    public function supportsPaymentStatusPoll(): bool
    {
        return false;
    }

    /**
     * Ошибки загрузки: `{Errors: [{...}], TotalLoaded: n}` либо
     * `{errors: [...]}` — нормализуются к списку сообщений.
     *
     * @param array<mixed> $response
     *
     * @return list<string>
     */
    private function uploadErrors(array $response): array
    {
        $errors = [];

        // JSON-импорт (/operation-upload) возвращает одиночную строку Error.
        $error = $response['Error'] ?? null;
        if (is_scalar($error)) {
            $message = trim((string) $error);
            if ($message !== '') {
                $errors[] = $message;
            }
        }

        $raw = $response['Errors'] ?? $response['errors'] ?? null;
        if (!is_array($raw)) {
            return $errors;
        }
        foreach ($raw as $row) {
            if (!is_array($row)) {
                if (is_scalar($row)) {
                    $errors[] = (string) $row;
                }
                continue;
            }

            $message = $row['Message'] ?? $row['message'] ?? null;
            $number = $row['Number'] ?? $row['number'] ?? null;

            if (is_scalar($message)) {
                $errors[] = (is_scalar($number) ? '№ ' . $number . ': ' : '') . (string) $message;
            }
        }

        return $errors;
    }

    /**
     * Список счетов: свежий (кэш обновляется) в authenticate, кэшированный
     * при резолве accountId внутри дня выписки.
     *
     * @return list<array<string, mixed>>
     */
    private function companies(BankCredentials $credentials, BankAccessToken $accessToken, bool $fresh = false): array
    {
        $cacheKey = sha1($accessToken->getValue() . '|' . ($credentials->get('sandbox') ?? ''));

        if (!$fresh) {
            $hit = $this->companiesCache[$cacheKey] ?? null;
            if ($hit !== null && $hit['expiresAt'] > microtime(true)) {
                return $hit['companies'];
            }
        }

        $companies = $this->api->accountInfo($credentials, $accessToken);
        $this->companiesCache[$cacheKey] = [
            'companies' => $companies,
            'expiresAt' => microtime(true) + self::COMPANIES_CACHE_TTL,
        ];

        return $companies;
    }
}

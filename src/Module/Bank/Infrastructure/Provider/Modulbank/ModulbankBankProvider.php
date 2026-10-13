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

use App\Module\Bank\Domain\Exception\BankNotSupportedException;
use App\Module\Bank\Domain\Exception\ModulbankInvalidCredentialsException;
use App\Module\Bank\Domain\Service\BankAccessToken;
use App\Module\Bank\Domain\Service\BankCredentials;
use App\Module\Bank\Domain\Service\BankSettingField;
use App\Module\Bank\Infrastructure\Provider\AbstractBankProvider;
use DateTimeImmutable;
use Psr\Http\Client\ClientInterface;
use Psr\Http\Message\RequestFactoryInterface;
use Psr\Http\Message\RequestInterface;
use Psr\Http\Message\ResponseInterface;
use Psr\Log\LoggerInterface;

use function microtime;
use function sha1;
use function trim;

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
     * Отдельного справочника контрагентов у API нет: контрагенты приходят
     * вместе с операциями (`contragentName`/`contragentInn`) и создаются
     * `BankStatementMappingService` при маппинге.
     *
     * @return iterable<\App\Module\Bank\Domain\Service\BankCorrespondentDto>
     */
    public function fetchCorrespondents(
        BankCredentials $credentials,
        BankAccessToken $accessToken,
    ): iterable {
        return [];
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

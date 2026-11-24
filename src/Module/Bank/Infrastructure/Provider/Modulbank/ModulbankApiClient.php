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

use App\Module\Bank\Domain\Exception\ModulbankAccountNotFoundException;
use App\Module\Bank\Domain\Exception\ModulbankApiException;
use App\Module\Bank\Domain\Exception\ModulbankInvalidCredentialsException;
use App\Module\Bank\Domain\Exception\ModulbankRateLimitException;
use App\Module\Bank\Domain\Service\BankAccessToken;
use App\Module\Bank\Domain\Service\BankCredentials;
use DateTimeImmutable;
use Psr\Http\Client\ClientExceptionInterface;
use Psr\Http\Message\RequestFactoryInterface;
use Psr\Http\Message\RequestInterface;
use Psr\Http\Message\ResponseInterface;
use Psr\Log\LoggerInterface;

use function is_array;
use function json_decode;
use function json_encode;
use function rawurlencode;

use const JSON_UNESCAPED_SLASHES;
use const JSON_UNESCAPED_UNICODE;

/**
 * HTTP-клиент API Модульбанка: сборка POST-запросов, пагинация истории
 * и маппинг ошибок HTTP в доменные исключения.
 *
 * Отправка идёт через `AbstractBankProvider::request()` (ретраи при 429/5xx,
 * пауза rate limiting) — клиент получает готовый `Closure(RequestInterface):
 * ResponseInterface` и не дублирует логику повторов.
 *
 * Все методы API — POST (даже для чтения), авторизация — `Bearer <token>`,
 * для песочницы добавляется заголовок `sandbox: on`.
 */
final class ModulbankApiClient
{
    public const BASE_URL = 'https://api.modulbank.ru/v1';

    /** Максимум записей на страницу истории (`records` 0–50). */
    public const PAGE_SIZE = 50;

    /** Защита от бесконечной пагинации (200 страниц × 50 = 10 000 операций/день). */
    public const MAX_PAGES = 200;

    /** @var \Closure(RequestInterface): ResponseInterface */
    private readonly \Closure $sender;

    /**
     * @param \Closure(RequestInterface): ResponseInterface $sender отправка
     *                                                             через `AbstractBankProvider::request()`
     */
    public function __construct(
        private readonly RequestFactoryInterface $requestFactory,
        \Closure $sender,
        private readonly LoggerInterface $logger,
    ) {
        $this->sender = $sender;
    }

    /**
     * Компании и счета пользователя (POST /account-info).
     *
     * @return list<array<string, mixed>>
     *
     * @throws ModulbankInvalidCredentialsException токен отклонён
     * @throws ModulbankRateLimitException лимит запросов
     * @throws ModulbankApiException сервисная ошибка API
     */
    public function accountInfo(BankCredentials $credentials, BankAccessToken $accessToken): array
    {
        $data = $this->post($credentials, $accessToken, '/account-info', []);

        $companies = [];
        foreach ($data as $row) {
            if (is_array($row)) {
                /** @var array<string, mixed> $row */
                $companies[] = $row;
            }
        }

        return $companies;
    }

    /**
     * Все страницы истории операций (POST /operation-history/{accountId}).
     *
     * Фильтр по датам передаётся, но в песочнице игнорируется API — там
     * работают только `records`/`skip`.
     *
     * @return iterable<array<string, mixed>>
     *
     * @throws ModulbankInvalidCredentialsException токен отклонён
     * @throws ModulbankAccountNotFoundException у пользователя нет доступа к счёту
     * @throws ModulbankRateLimitException лимит запросов
     * @throws ModulbankApiException сервисная ошибка API
     */
    public function operationHistory(
        BankCredentials $credentials,
        BankAccessToken $accessToken,
        string $accountId,
        DateTimeImmutable $from,
        DateTimeImmutable $till,
    ): iterable {
        $skip = 0;
        $pages = 0;

        while (true) {
            $page = $this->post($credentials, $accessToken, '/operation-history/' . rawurlencode($accountId), [
                'from' => $from->format('Y-m-d'),
                'till' => $till->format('Y-m-d'),
                'records' => self::PAGE_SIZE,
                'skip' => $skip,
            ]);

            $count = 0;
            foreach ($page as $row) {
                if (!is_array($row)) {
                    continue;
                }

                ++$count;
                /** @var array<string, mixed> $row */
                yield $row;
            }

            if ($count < self::PAGE_SIZE) {
                break;
            }

            $skip += self::PAGE_SIZE;
            ++$pages;

            if ($this->pageLimitExceeded($pages)) {
                $this->logger->warning('Modulbank statement pagination limit reached.', [
                    'accountId' => $accountId,
                    'skip' => $skip,
                ]);
                break;
            }
        }
    }

    /**
     * Защита от бесконечной пагинации. Отдельный метод, а не сравнение в цикле
     * генератора: PHPStan сворачивает `$pages >= MAX_PAGES` после первого
     * оборота с `yield` в константу и жалуется на always-false.
     */
    private function pageLimitExceeded(int $pages): bool
    {
        return $pages >= self::MAX_PAGES;
    }

    /**
     * Импорт платежных поручений в формате «Клиент-Банк»
     * (POST /operation-upload/1c).
     *
     * Банк принимает документ как черновики: подписание квалифицированной
     * подписью (метод `/operation-upload/sign`) в проекте не используется —
     * подпись ставится в интернет-банке.
     *
     * @return array<mixed> декодированное JSON-тело ответа
     *
     * @throws ModulbankInvalidCredentialsException HTTP 401
     * @throws ModulbankRateLimitException лимит запросов
     * @throws ModulbankApiException прочие ошибки API
     */
    public function operationUpload1c(
        BankCredentials $credentials,
        BankAccessToken $accessToken,
        string $document,
    ): array {
        return $this->post($credentials, $accessToken, '/operation-upload/1c', ['document' => $document]);
    }

    /**
     * Загрузка платежа в JSON-формате: POST /operation-upload.
     *
     * @param array<string, mixed> $payment поля PayformDataContract
     * @param string|null $targetStatus статус документа (`InSigning` —
     *                                   сразу на подписание, как в
     *                                   официальном примере Модульбанка)
     * @return array<mixed>
     */
    public function operationUploadJson(
        BankCredentials $credentials,
        BankAccessToken $accessToken,
        array $payment,
        ?string $targetStatus = null,
    ): array {
        $body = ['payment' => $payment];
        if ($targetStatus !== null) {
            $body['parameters'] = ['targetStatus' => $targetStatus];
        }

        return $this->post($credentials, $accessToken, '/operation-upload', $body);
    }

    /**
     * POST-запрос с авторизацией и разбором ошибок.
     *
     * @param array<string, mixed> $body
     *
     * @return array<mixed> декодированное JSON-тело (список или объект)
     *
     * @throws ModulbankInvalidCredentialsException HTTP 401
     * @throws ModulbankRateLimitException HTTP 429 (после ретраев AbstractBankProvider)
     * @throws ModulbankAccountNotFoundException HTTP 400 {exceptionType: AccessDenied}
     * @throws ModulbankApiException прочие 4xx/5xx, битый JSON, transport-сбой
     */
    private function post(
        BankCredentials $credentials,
        BankAccessToken $accessToken,
        string $path,
        array $body,
    ): array {
        $request = $this->requestFactory
            ->createRequest('POST', self::BASE_URL . $path)
            ->withHeader('Authorization', 'Bearer ' . $accessToken->getValue())
            ->withHeader('Content-Type', 'application/json')
            ->withHeader('Accept', 'application/json');

        if (self::isSandbox($credentials)) {
            $request = $request->withHeader('sandbox', 'on');
        }

        $encoded = json_encode($body, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        if ($encoded === false) {
            throw ModulbankApiException::forMalformedResponse();
        }

        $request->getBody()->write($encoded);

        try {
            $response = ($this->sender)($request);
        } catch (ClientExceptionInterface $e) {
            // Ретраи AbstractBankProvider исчерпаны — системный сбой, а не ошибка дня.
            throw ModulbankApiException::forTransport($e->getMessage(), $e);
        }

        $statusCode = $response->getStatusCode();
        $raw = (string) $response->getBody();

        if ($statusCode === 401) {
            throw ModulbankInvalidCredentialsException::forRejected();
        }

        if ($statusCode === 429) {
            throw ModulbankRateLimitException::limitExceeded();
        }

        if ($statusCode < 200 || $statusCode >= 300) {
            if (self::isAccessDenied($raw)) {
                throw ModulbankAccountNotFoundException::forAccessDenied();
            }

            throw ModulbankApiException::forStatus($statusCode);
        }

        $decoded = json_decode($raw, true);
        if (!is_array($decoded)) {
            throw ModulbankApiException::forMalformedResponse();
        }

        return $decoded;
    }

    /**
     * Песочница: заголовок `sandbox: on` (значения приходят строками —
     * тело JSON нормализуется контроллером до `'1'`/`'0'`).
     */
    public static function isSandbox(BankCredentials $credentials): bool
    {
        $value = $credentials->get('sandbox');

        return $value !== null && ($value === '1' || $value === 'true');
    }

    /**
     * HTTP 400 `{exceptionType: 'AccessDenied'}` — счёт не принадлежит токену.
     */
    private static function isAccessDenied(string $raw): bool
    {
        if ($raw === '') {
            return false;
        }

        $decoded = json_decode($raw, true);

        return is_array($decoded) && ($decoded['exceptionType'] ?? null) === 'AccessDenied';
    }
}

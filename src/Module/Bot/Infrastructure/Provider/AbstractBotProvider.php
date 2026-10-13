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

namespace App\Module\Bot\Infrastructure\Provider;

use App\Module\Bot\Domain\Enum\BotProvider;
use App\Module\Bot\Domain\Exception\BotProviderSystemException;
use App\Module\Bot\Domain\Service\BotProviderInterface;
use App\Module\Bot\Domain\Service\BotSettingsServiceInterface;
use Psr\Http\Client\ClientExceptionInterface;
use Psr\Http\Client\ClientInterface;
use Psr\Http\Message\RequestFactoryInterface;
use Psr\Http\Message\RequestInterface;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Psr\Log\LoggerInterface;

use function hash_equals;
use function is_array;
use function json_decode;
use function json_encode;
use function trim;
use function usleep;

use const JSON_UNESCAPED_SLASHES;
use const JSON_UNESCAPED_UNICODE;

/**
 * Общая часть транспорта мессенджеров: HTTP-запросы с паузой и ретраями.
 *
 * Мессенджеры ограничивают частоту запросов, поэтому между вызовами делается
 * пауза, а 429/5xx/сетевые ошибки повторяются с экспоненциальной задержкой
 * (тот же подход, что в {@see \App\Module\Bank\Infrastructure\Provider\AbstractBankProvider}).
 */
abstract class AbstractBotProvider implements BotProviderInterface
{
    private const MAX_RATE_RETRIES = 3;
    private const RATE_LIMIT_PAUSE_US = 200000;

    public function __construct(
        protected readonly ClientInterface $httpClient,
        protected readonly RequestFactoryInterface $requestFactory,
        protected readonly LoggerInterface $logger,
        protected readonly BotSettingsServiceInterface $settings,
    ) {
    }

    /**
     * POST c JSON-телом и разбором ответа.
     *
     * @param array<string, mixed> $payload
     *
     * @return array<string, mixed>
     *
     * @throws BotProviderSystemException
     */
    protected function post(string $url, array $payload): array
    {
        $encoded = json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        if ($encoded === false) {
            throw BotProviderSystemException::malformed($this->getCode());
        }

        $request = $this->requestFactory->createRequest('POST', $url)
            ->withHeader('Content-Type', 'application/json')
            ->withHeader('Accept', 'application/json');
        $request->getBody()->write($encoded);

        return $this->decode($this->request($request), $url);
    }

    /**
     * Запрос с паузой rate limiting и ретраями при 429/5xx/сетевых ошибках.
     *
     * @throws BotProviderSystemException
     */
    protected function request(RequestInterface $request): ResponseInterface
    {
        $attempts = 0;

        while (true) {
            ++$attempts;

            try {
                $response = $this->httpClient->sendRequest($request);
            } catch (ClientExceptionInterface $e) {
                if ($attempts >= self::MAX_RATE_RETRIES) {
                    throw BotProviderSystemException::transport($this->getCode(), $e->getMessage());
                }

                $this->logger->warning('Bot API request failed, retrying.', [
                    'provider' => $this->getCode(),
                    'error' => $e->getMessage(),
                    'attempt' => $attempts,
                ]);

                usleep($this->retryDelay($attempts));

                continue;
            }

            if ($attempts >= self::MAX_RATE_RETRIES || !$this->isRetryableStatus($response->getStatusCode())) {
                usleep(self::RATE_LIMIT_PAUSE_US);

                return $response;
            }

            usleep($this->retryDelay($attempts));
        }
    }

    /**
     * @return array<string, mixed>
     *
     * @throws BotProviderSystemException
     */
    private function decode(ResponseInterface $response, string $url): array
    {
        $statusCode = $response->getStatusCode();

        if ($statusCode === 401 || $statusCode === 403) {
            throw BotProviderSystemException::invalidToken($this->getCode());
        }

        if ($statusCode === 429) {
            throw BotProviderSystemException::rateLimit($this->getCode());
        }

        if ($statusCode < 200 || $statusCode >= 300) {
            throw BotProviderSystemException::api($this->getCode(), $statusCode);
        }

        $decoded = json_decode((string) $response->getBody(), true);
        if (!is_array($decoded)) {
            throw BotProviderSystemException::malformed($this->getCode(), $url);
        }

        /** @var array<string, mixed> $decoded */
        return $decoded;
    }

    /**
     * Проверка секрета webhook'а.
     *
     * Секрет из URL сверяется с секретом, зарегистрированным в настройках
     * (`bot.webhook_secret.{provider}`): не настроенный бот не принимает
     * запросы вообще. Заголовок мессенджера, если передан, тоже должен
     * совпасть — так подтверждается, что вызов пришёл от самого мессенджера.
     *
     * Сравнение — `hash_equals` (защита от тайминг-атак).
     */
    final public function verifySecret(ServerRequestInterface $request, string $urlSecret): bool
    {
        if ($urlSecret === '') {
            return false;
        }

        $configured = $this->settings->getWebhookSecret($this->botProvider());
        if ($configured === null || $configured === '') {
            return false;
        }

        if (!hash_equals($configured, $urlSecret)) {
            return false;
        }

        $header = trim($request->getHeaderLine($this->secretHeader()));

        return $header === '' || hash_equals($configured, $header);
    }

    /** Код мессенджера в виде enum (для чтения его настроек). */
    abstract protected function botProvider(): BotProvider;

    abstract protected function secretHeader(): string;

    private function isRetryableStatus(int $statusCode): bool
    {
        return $statusCode === 429 || ($statusCode >= 500 && $statusCode < 600);
    }

    private function retryDelay(int $attempt): int
    {
        return (int) round(500000 * (2 ** ($attempt - 1)));
    }
}
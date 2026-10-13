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

namespace App\Module\Bank\Infrastructure\Provider;

use App\Module\Bank\Domain\Service\BankProviderInterface;
use Psr\Http\Client\ClientExceptionInterface;
use Psr\Http\Client\ClientInterface;
use Psr\Http\Message\RequestFactoryInterface;
use Psr\Http\Message\RequestInterface;
use Psr\Http\Message\ResponseInterface;
use Psr\Log\LoggerInterface;

use function usleep;

/**
 * Базовая реализация банковского провайдера: обёртка HTTP-запросов
 * с rate limiting (5 TPS) и экспоненциальным backoff при 429 / 5xx
 * / transport-ошибках.
 */
abstract class AbstractBankProvider implements BankProviderInterface
{
    private const MAX_RATE_RETRIES = 3;
    private const RATE_LIMIT_PAUSE_US = 200000;

    public function __construct(
        protected readonly ClientInterface $httpClient,
        protected readonly RequestFactoryInterface $requestFactory,
        protected readonly LoggerInterface $logger,
    ) {
    }

    /**
     * Шлёт PSR-18 запрос с паузой rate limiting и ретраями при 429/5xx/network errors.
     */
    protected function request(RequestInterface $request, ?ClientInterface $client = null): ResponseInterface
    {
        $client ??= $this->httpClient;
        $attempts = 0;

        while (true) {
            ++$attempts;

            // Переменная присваивается внутри try, но код после блока
            // выполняется только если try завершился успешно: все ветки catch
            // либо пробрасывают исключение, либо делают continue. Psalm этого
            // не выводит (PossiblyUndefinedVariable) — подавлено точечно в
            // psalm.xml, зато PHPStan не считает ветку «null» достижимой.
            try {
                $response = $client->sendRequest($request);
            } catch (ClientExceptionInterface $e) {
                if ($attempts >= self::MAX_RATE_RETRIES) {
                    throw $e;
                }

                $this->logger->warning(
                    'Bank HTTP request failed, retrying.',
                    ['error' => $e->getMessage(), 'attempt' => $attempts],
                );
                usleep($this->retryDelay($attempts));
                continue;
            }

            // Ретраи исчерпаны — отдаём последний ответ как есть: код вызывающей
            // стороны сам разберётся с кодом 429/5xx (в лог уходит и он).
            if ($attempts >= self::MAX_RATE_RETRIES || !$this->isRetryableStatus($response->getStatusCode())) {
                usleep(self::RATE_LIMIT_PAUSE_US);

                return $response;
            }

            usleep($this->retryDelay($attempts));
        }
    }

    private function isRetryableStatus(int $statusCode): bool
    {
        return $statusCode === 429 || ($statusCode >= 500 && $statusCode < 600);
    }

    /** Задержка между ретраями в микросекундах (не денежное значение). */
    private function retryDelay(int $attempt): int
    {
        return (int) round(500000 * (2 ** ($attempt - 1)));
    }
}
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

namespace App\Module\CrmAutomation\Api\Presenter;

use App\Api\Shared\Presenter\PresenterInterface;
use App\Module\CrmAutomation\Domain\Entity\CrmAutomationWebhookDelivery;

/**
 * @implements PresenterInterface<CrmAutomationWebhookDelivery>
 */
final readonly class CrmAutomationWebhookDeliveryPresenter implements PresenterInterface
{
    public function present(mixed $value): array
    {
        if (!$value instanceof CrmAutomationWebhookDelivery) {
            return [];
        }

        return [
            'id' => $value->getId(),
            'logId' => $value->getLogId(),
            'url' => $value->getUrl(),
            'method' => $value->getMethod(),
            'requestHeaders' => self::maskHeaders($value->getRequestHeaders()),
            'requestBody' => $value->getRequestBody(),
            'responseStatus' => $value->getResponseStatus(),
            'responseBody' => $value->getResponseBody(),
            'attempt' => $value->getAttempt(),
            'status' => $value->getStatus()->value,
            'error' => $value->getError(),
            'createdAt' => $value->getCreatedAt()->format(DATE_ATOM),
        ];
    }

    /**
     * Секреты заголовков не возвращаются через API (как в банковском модуле).
     *
     * @param array<array-key, mixed> $headers
     *
     * @return array<array-key, mixed>
     */
    private static function maskHeaders(array $headers): array
    {
        $masked = [];

        foreach ($headers as $name => $headerValue) {
            $masked[$name] = match (strtolower((string) $name)) {
                'authorization', 'proxy-authorization', 'x-api-key', 'api-key',
                'cookie', 'set-cookie', 'x-signature', 'x-webhook-secret',
                'x-auth-token', 'token', 'secret' => '***',
                default => $headerValue,
            };
        }

        return $masked;
    }
}

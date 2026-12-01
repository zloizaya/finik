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

use function in_array;
use function is_array;
use function is_string;
use function mb_strtolower;

/**
 * Маскирование секретов в JSON правила/черновика перед отдачей через API.
 *
 * `http_request`/`call_webhook` хранят заголовки в `params.headers`; значения
 * чувствительных заголовков заменяются на `***`, как в банковском модуле.
 */
final class CrmAutomationSecretMasker
{
    /**
     * @var list<string>
     */
    private const SENSITIVE_HEADERS = [
        'authorization',
        'proxy-authorization',
        'cookie',
        'set-cookie',
        'x-api-key',
        'api-key',
        'x-signature',
        'x-webhook-secret',
        'x-auth-token',
        'token',
        'secret',
    ];

    /**
     * @param array<array-key, mixed> $actions
     * @return array<array-key, mixed>
     */
    public static function maskActions(array $actions): array
    {
        $masked = [];
        foreach ($actions as $index => $action) {
            if (!is_array($action)) {
                $masked[$index] = $action;

                continue;
            }

            $type = isset($action['type']) && is_string($action['type']) ? $action['type'] : '';
            $params = $action['params'] ?? [];
            if (is_array($params)) {
                $action['params'] = self::maskParams($type, $params);
            }

            $masked[$index] = $action;
        }

        return $masked;
    }

    /**
     * @param array<array-key, mixed> $params
     * @return array<array-key, mixed>
     */
    public static function maskParams(string $type, array $params): array
    {
        if (
            ($type === 'http_request' || $type === 'call_webhook')
            && isset($params['headers'])
            && is_array($params['headers'])
        ) {
            $headers = [];
            foreach ($params['headers'] as $name => $value) {
                $headers[$name] = is_string($name)
                    && in_array(mb_strtolower($name), self::SENSITIVE_HEADERS, true)
                        ? '***'
                        : $value;
            }
            $params['headers'] = $headers;
        }

        if ($type === 'branch') {
            foreach (['then', 'else'] as $key) {
                if (isset($params[$key]) && is_array($params[$key])) {
                    $params[$key] = self::maskActions($params[$key]);
                }
            }
        }

        return $params;
    }

    /**
     * @param array<array-key, mixed> $payload
     * @return array<array-key, mixed>
     */
    public static function maskPayload(array $payload): array
    {
        if (isset($payload['actions']) && is_array($payload['actions'])) {
            $payload['actions'] = self::maskActions($payload['actions']);
        }

        return $payload;
    }
}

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

namespace App\Module\Imbox\Domain\Service;

use Throwable;

use function base64_decode;
use function count;
use function explode;
use function in_array;
use function is_array;
use function is_string;
use function json_decode;
use function preg_split;
use function str_repeat;
use function strlen;
use function strtr;
use function trim;

use const JSON_THROW_ON_ERROR;

/**
 * Извлекает фактические scope из JWT access-токена amoCRM.
 *
 * amoCRM кладёт выданные права в claim `scopes` (массив) или `scope`
 * (строка через пробел). Значения в ответе OAuth и в БД могут не совпадать
 * с действующим токеном, поэтому доступ к истории чатов проверяется по
 * payload самого токена.
 */
final readonly class AmoAccessTokenScopeParser
{
    /**
     * Похож ли токен на JWT (три непустых сегмента).
     */
    public function isJwt(string $accessToken): bool
    {
        $parts = explode('.', trim($accessToken));

        return count($parts) === 3
            && $parts[0] !== ''
            && $parts[1] !== ''
            && $parts[2] !== '';
    }

    /**
     * @return list<string>|null null, если токен не JWT или в нём нет scope
     */
    public function parse(string $accessToken): ?array
    {
        $parts = explode('.', trim($accessToken));
        if (count($parts) < 2) {
            return null;
        }

        $payload = $this->decodeSegment($parts[1]);
        if ($payload === null) {
            return null;
        }

        try {
            $claims = json_decode($payload, true, 512, JSON_THROW_ON_ERROR);
        } catch (Throwable) {
            return null;
        }

        if (!is_array($claims)) {
            return null;
        }

        return $this->normalize($claims['scopes'] ?? $claims['scope'] ?? null);
    }

    private function decodeSegment(string $segment): ?string
    {
        $segment = strtr(trim($segment), '-_', '+/');
        if ($segment === '') {
            return null;
        }

        $remainder = strlen($segment) % 4;
        if ($remainder !== 0) {
            $segment .= str_repeat('=', 4 - $remainder);
        }

        $decoded = base64_decode($segment, true);

        return $decoded === false ? null : $decoded;
    }

    /**
     * @return list<string>|null
     */
    private function normalize(mixed $scope): ?array
    {
        if (is_string($scope)) {
            $scope = preg_split('/[\s,]+/', trim($scope)) ?: [];
        }
        if (!is_array($scope)) {
            return null;
        }

        $scopes = [];
        foreach ($scope as $item) {
            if (!is_string($item)) {
                continue;
            }

            $item = trim($item);
            if ($item !== '' && !in_array($item, $scopes, true)) {
                $scopes[] = $item;
            }
        }

        return $scopes === [] ? null : $scopes;
    }
}

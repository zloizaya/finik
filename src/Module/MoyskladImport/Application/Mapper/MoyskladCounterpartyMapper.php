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

namespace App\Module\MoyskladImport\Application\Mapper;

use App\Module\MoyskladImport\Application\Dto\MoyskladCounterpartyDto;
use App\Module\MoyskladImport\Domain\Exception\MoyskladMappingException;
use JsonException;

use function array_key_exists;
use function chr;
use function filter_var;
use function hash;
use function in_array;
use function is_array;
use function is_bool;
use function is_int;
use function is_string;
use function json_encode;
use function sprintf;
use function trim;

use const FILTER_NULL_ON_FAILURE;
use const FILTER_VALIDATE_BOOL;
use const JSON_THROW_ON_ERROR;
use const JSON_UNESCAPED_SLASHES;
use const JSON_UNESCAPED_UNICODE;

final class MoyskladCounterpartyMapper
{
    private const VALID_STATUSES = ['active', 'liquidating', 'liquidated', 'bankrupt'];

    /**
     * @param array<array-key, mixed> $raw
     */
    public function map(array $raw): MoyskladCounterpartyDto
    {
        $externalId = $this->nullableString($raw, 'id');
        if ($externalId === null) {
            throw new MoyskladMappingException('У контрагента МойСклад отсутствует id.');
        }

        $name = $this->nullableString($raw, 'name');
        if ($name === null) {
            throw new MoyskladMappingException(sprintf('У контрагента МойСклад %s отсутствует name.', $externalId));
        }

        $payload = [
            'externalId' => $externalId,
            'name' => $name,
            'inn' => $this->nullableString($raw, 'inn'),
            'kpp' => $this->nullableString($raw, 'kpp'),
            'ogrn' => $this->nullableString($raw, 'ogrn'),
            'legalAddress' => $this->address($raw, 'legalAddress'),
            'actualAddress' => $this->address($raw, 'actualAddress'),
            'directorName' => $this->directorName($raw),
            'status' => $this->status($raw),
            'okved' => $this->nullableString($raw, 'okved'),
            'isCustomer' => $this->nullableBool($raw, 'isCustomer') ?? $this->nullableBool($raw, 'buyer') ?? false,
            'isSupplier' => $this->nullableBool($raw, 'isSupplier') ?? $this->nullableBool($raw, 'supplier') ?? false,
            'email' => $this->nullableString($raw, 'email'),
            'phone' => $this->nullableString($raw, 'phone'),
        ];

        try {
            $encoded = json_encode($payload, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        } catch (JsonException $e) {
            throw new MoyskladMappingException('Не удалось сериализовать контрагента: ' . $e->getMessage());
        }

        return new MoyskladCounterpartyDto(
            externalId: $payload['externalId'],
            name: $payload['name'],
            inn: $this->nullableString($payload, 'inn'),
            kpp: $this->nullableString($payload, 'kpp'),
            ogrn: $this->nullableString($payload, 'ogrn'),
            legalAddress: $this->nullableString($payload, 'legalAddress'),
            actualAddress: $this->nullableString($payload, 'actualAddress'),
            directorName: $this->nullableString($payload, 'directorName'),
            status: $payload['status'],
            okved: $this->nullableString($payload, 'okved'),
            isCustomer: $payload['isCustomer'],
            isSupplier: $payload['isSupplier'],
            email: $this->nullableString($payload, 'email'),
            phone: $this->nullableString($payload, 'phone'),
            hash: hash('sha256', $encoded),
        );
    }

    /**
     * @param array<array-key, mixed> $raw
     */
    private function nullableString(array $raw, string $key): ?string
    {
        if (!array_key_exists($key, $raw)) {
            return null;
        }
        $value = $raw[$key];
        if (!is_string($value)) {
            return null;
        }
        $value = trim($value);

        return $value === '' ? null : $value;
    }

    /**
     * @param array<array-key, mixed> $raw
     */
    private function address(array $raw, string $key): ?string
    {
        if (!array_key_exists($key, $raw)) {
            return null;
        }
        $value = $raw[$key];
        if (is_string($value)) {
            $value = trim($value);

            return $value === '' ? null : $value;
        }
        if (is_array($value)) {
            foreach (['full', 'address', 'value', 'comment'] as $field) {
                if (isset($value[$field]) && is_string($value[$field])) {
                    $candidate = trim($value[$field]);
                    if ($candidate !== '') {
                        return $candidate;
                    }
                }
            }
        }

        return null;
    }

    /**
     * @param array<array-key, mixed> $raw
     */
    private function directorName(array $raw): ?string
    {
        $direct = $this->nullableString($raw, 'directorName');
        if ($direct !== null) {
            return $direct;
        }
        if (isset($raw['director']) && is_string($raw['director'])) {
            $directorString = trim($raw['director']);
            if ($directorString !== '') {
                return $directorString;
            }
        }
        if (!isset($raw['director']) || !is_array($raw['director'])) {
            return null;
        }
        $director = $raw['director'];
        $name = $this->nullableString($director, 'name');
        if ($name !== null) {
            return $name;
        }
        $parts = [];
        foreach (['lastName', 'firstName', 'middleName'] as $field) {
            $part = $this->nullableString($director, $field);
            if ($part !== null) {
                $parts[] = $part;
            }
        }

        return $parts === [] ? null : implode(' ', $parts);
    }

    /**
     * @param array<array-key, mixed> $raw
     */
    private function status(array $raw): string
    {
        $status = $this->nullableString($raw, 'status');

        return $status !== null && in_array($status, self::VALID_STATUSES, true) ? $status : 'active';
    }

    /**
     * @param array<array-key, mixed> $raw
     */
    private function nullableBool(array $raw, string $key): ?bool
    {
        if (!array_key_exists($key, $raw)) {
            return null;
        }
        $value = $raw[$key];
        if (is_bool($value)) {
            return $value;
        }
        if (is_int($value)) {
            return $value !== 0;
        }
        if (is_string($value)) {
            $parsed = filter_var($value, FILTER_VALIDATE_BOOL, FILTER_NULL_ON_FAILURE);

            return $parsed === null ? null : $parsed;
        }

        return null;
    }
}

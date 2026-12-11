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

namespace App\Module\Crm\Application\Service;

use function array_is_list;
use function array_key_exists;
use function array_unique;
use function array_values;
use function filter_var;
use function is_array;
use function is_bool;
use function is_int;
use function is_numeric;
use function is_string;
use function trim;

use const FILTER_NULL_ON_FAILURE;
use const FILTER_VALIDATE_BOOLEAN;

/**
 * Читает вложенные сущности из сырого JSON amoCRM.
 *
 * SDK кладёт связи в корень payload (`tags`, `contacts`, `company`,
 * `catalog_elements`), тогда как ответы REST API могут использовать
 * `_embedded`. Поэтому сначала проверяются корневые ключи, затем — `_embedded`.
 */
final class AmoPayloadReader
{
    /**
     * @param array<string, mixed> $payload
     * @param list<string> $aliases
     * @return list<array<string, mixed>>
     */
    public function items(array $payload, string $key, array $aliases = []): array
    {
        $keys = [$key, ...$aliases];

        foreach ($keys as $candidate) {
            $items = $this->normalize($payload[$candidate] ?? null);
            if ($items !== []) {
                return $items;
            }
        }

        $embedded = $payload['_embedded'] ?? null;
        if (!is_array($embedded)) {
            return [];
        }

        foreach ($keys as $candidate) {
            $items = $this->normalize($embedded[$candidate] ?? null);
            if ($items !== []) {
                return $items;
            }
        }

        return [];
    }

    /**
     * Контакты сделки: SDK отдаёт их в корне (`contacts`), Entity Links API —
     * в `_embedded.links` (см. {@see entityContactLinks()}). Возвращаем только
     * id и признак основного контакта, чтобы загрузчик не зависел от формата.
     *
     * @param array<string, mixed> $payload
     * @return list<array{id: int, is_main: bool}>
     */
    public function contacts(array $payload): array
    {
        $contacts = [];
        foreach ($this->items($payload, 'contacts') as $item) {
            $id = $item['id'] ?? null;
            if (!is_int($id) && !is_string($id)) {
                continue;
            }
            $id = trim((string) $id);
            if ($id === '' || !is_numeric($id)) {
                continue;
            }

            $contactId = (int) $id;
            $isMain = $this->boolValue($item['is_main'] ?? false);
            if (isset($contacts[$contactId])) {
                $isMain = $contacts[$contactId]['is_main'] || $isMain;
            }
            $contacts[$contactId] = ['id' => $contactId, 'is_main' => $isMain];
        }

        return array_values($contacts);
    }

    /**
     * Ссылки из Entity Links API (`GET /api/v4/leads/{id}/links`):
     * `to_entity_type = contacts`, `to_entity_id`, `metadata.is_main`.
     *
     * @param list<array<string, mixed>> $links
     * @return list<array{id: int, is_main: bool}>
     */
    public function entityContactLinks(array $links): array
    {
        $contacts = [];
        foreach ($links as $link) {
            $toType = $link['to_entity_type'] ?? null;
            if ($toType !== 'contacts') {
                continue;
            }

            $toId = $link['to_entity_id'] ?? null;
            if (!is_int($toId) && !is_string($toId)) {
                continue;
            }
            $toId = trim((string) $toId);
            if ($toId === '' || !is_numeric($toId)) {
                continue;
            }

            $metadata = $link['metadata'] ?? null;
            $isMain = $this->boolValue(
                is_array($metadata) ? ($metadata['is_main'] ?? false) : ($link['is_main'] ?? false),
            );

            $contactId = (int) $toId;
            if (isset($contacts[$contactId])) {
                $isMain = $contacts[$contactId]['is_main'] || $isMain;
            }
            $contacts[$contactId] = ['id' => $contactId, 'is_main' => $isMain];
        }

        return array_values($contacts);
    }

    /**
     * @param array<string, mixed> $payload
     * @return list<array<string, mixed>>
     */
    public function tags(array $payload): array
    {
        return $this->items($payload, 'tags');
    }

    /**
     * @param array<string, mixed> $payload
     * @return list<string>
     */
    public function tagNames(array $payload): array
    {
        $names = [];
        foreach ($this->tags($payload) as $tag) {
            $name = $tag['name'] ?? null;
            if (!is_string($name)) {
                continue;
            }
            $name = trim($name);
            if ($name !== '') {
                $names[] = $name;
            }
        }

        return array_values(array_unique($names));
    }

    private function boolValue(mixed $value): bool
    {
        if (is_bool($value)) {
            return $value;
        }

        return filter_var($value, FILTER_VALIDATE_BOOLEAN, FILTER_NULL_ON_FAILURE) ?? false;
    }

    /**
     * @return list<array<string, mixed>>
     */
    private function normalize(mixed $value): array
    {
        if (!is_array($value) || $value === []) {
            return [];
        }

        if (array_is_list($value)) {
            $items = [];
            foreach ($value as $item) {
                if (is_array($item)) {
                    /** @var array<string, mixed> $item */
                    $items[] = $item;
                }
            }

            return $items;
        }

        // Одиночный объект: `company` в сделке/контакте, ссылка на сущность.
        if (array_key_exists('id', $value) || array_key_exists('name', $value)) {
            /** @var array<string, mixed> $value */
            return [$value];
        }

        // Ассоциативная коллекция, например `{ "123": {...} }`.
        $items = [];
        foreach ($value as $item) {
            if (is_array($item)) {
                /** @var array<string, mixed> $item */
                $items[] = $item;
            }
        }

        return $items;
    }
}

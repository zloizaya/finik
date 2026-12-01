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

namespace App\Module\CrmAutomation\Domain\Condition;

use App\Module\CrmAutomation\Domain\Enum\CrmAutomationEntity;
use App\Module\CrmAutomation\Domain\Enum\CrmAutomationEvent;

/**
 * Данные, против которых вычисляются условия.
 *
 * `before`/`after` — снимки изменённых полей. Для создания сущности `before`
 * пуст; для периодических триггеров `before` также пуст, а `after` — полный
 * снимок объекта на момент запуска.
 */
final readonly class ConditionContext
{
    /**
     * @param array<array-key, mixed> $before
     * @param array<array-key, mixed> $after
     */
    public function __construct(
        public CrmAutomationEntity $entity,
        public array $before,
        public array $after,
        public ?CrmAutomationEvent $event = null,
    ) {}

    public function valueAfter(string $field): mixed
    {
        return self::resolve($field, $this->after);
    }

    public function valueBefore(string $field): mixed
    {
        return self::resolve($field, $this->before);
    }

    public function hasAfter(string $field): bool
    {
        return self::has($field, $this->after);
    }

    public function hasBefore(string $field): bool
    {
        return self::has($field, $this->before);
    }

    /**
     * @param array<array-key, mixed> $snapshot
     */
    private static function resolve(string $field, array $snapshot): mixed
    {
        if (array_key_exists($field, $snapshot)) {
            return $snapshot[$field];
        }

        $cursor = $snapshot;
        foreach (explode('.', $field) as $segment) {
            if (!is_array($cursor) || !array_key_exists($segment, $cursor)) {
                return null;
            }
            $cursor = $cursor[$segment];
        }

        return $cursor;
    }

    /**
     * @param array<array-key, mixed> $snapshot
     */
    private static function has(string $field, array $snapshot): bool
    {
        if (array_key_exists($field, $snapshot)) {
            return true;
        }

        $cursor = $snapshot;
        foreach (explode('.', $field) as $segment) {
            if (!is_array($cursor) || !array_key_exists($segment, $cursor)) {
                return false;
            }
            $cursor = $cursor[$segment];
        }

        return true;
    }
}

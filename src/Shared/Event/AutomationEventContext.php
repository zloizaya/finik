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

namespace App\Shared\Event;


/**
 * Контекст текущей цепочки автоматизации.
 *
 * Действия меняют доменные сущности через обычные сервисы, а те публикуют
 * `AutomationEvent`. Чтобы causationChain не обрывался на границе
 * action → domain service, исполнитель действия оборачивает вызов в
 * `run($chain, ...)`, а сервисы-эмиттеры читают `chain()` при публикации.
 *
 * Состояние статическое и живёт в пределах синхронного вызова действия;
 * FrankenPHP worker не разделяет параллельные запросы внутри одного процесса.
 */
final class AutomationEventContext
{
    /**
     * @var list<int>
     */
    private static array $chain = [];

    /**
     * @template T
     * @param list<int> $chain
     * @param callable(): T $callback
     * @return T
     */
    public static function run(array $chain, callable $callback): mixed
    {
        $previous = self::$chain;
        self::$chain = $chain;
        try {
            return $callback();
        } finally {
            self::$chain = $previous;
        }
    }

    /**
     * @return list<int>
     */
    public static function chain(): array
    {
        return self::$chain;
    }
}

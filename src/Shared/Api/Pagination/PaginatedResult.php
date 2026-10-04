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

namespace App\Shared\Api\Pagination;

use InvalidArgumentException;
use IteratorAggregate;
use Traversable;

use function ceil;
use function iterator_to_array;

/**
 * Страница данных: срез списка + метаданные для постраничного вывода.
 *
 * @template-covariant T
 * @implements IteratorAggregate<int, T>
 */
final readonly class PaginatedResult implements IteratorAggregate
{
    /**
     * @param list<T> $items
     */
    public function __construct(
        private array $items,
        private int $total,
        private int $page = 1,
        private int $perPage = PaginationParams::DEFAULT_PER_PAGE,
    ) {
        if ($perPage < 1) {
            throw new InvalidArgumentException('Per page must be greater than zero.');
        }
        if ($page < 1) {
            throw new InvalidArgumentException('Page must be greater than zero.');
        }
        if ($total < 0) {
            throw new InvalidArgumentException('Total must not be negative.');
        }
    }

    /**
     * Пустой результат с корректными метаданными (например, при запрете доступа к объектам).
     *
     * @template TItem
     * @return self<TItem>
     */
    public static function empty(int $page = 1, int $perPage = PaginationParams::DEFAULT_PER_PAGE): self
    {
        /** @var self<TItem> */
        return new self([], 0, $page, $perPage);
    }

    /**
     * @return list<T>
     */
    public function getItems(): array
    {
        return $this->items;
    }

    public function getTotal(): int
    {
        return $this->total;
    }

    public function getPage(): int
    {
        return $this->page;
    }

    public function getPerPage(): int
    {
        return $this->perPage;
    }

    /** Количество страниц (0 — когда выборка пуста). */
    public function getPages(): int
    {
        if ($this->perPage < 1) {
            return 0;
        }

        return (int) ceil($this->total / $this->perPage);
    }

    public function isEmpty(): bool
    {
        return $this->items === [];
    }

    /**
     * @return Traversable<int, T>
     */
    public function getIterator(): Traversable
    {
        return new \ArrayIterator($this->items);
    }

    /**
     * Тело ответа `data` (без обёртки `{"status": "success"}`).
     *
     * @return array{items: list<T>, total: int, page: int, perPage: int, pages: int}
     */
    public function toArray(): array
    {
        return [
            'items' => $this->items,
            'total' => $this->total,
            'page' => $this->page,
            'perPage' => $this->perPage,
            'pages' => $this->getPages(),
        ];
    }
}

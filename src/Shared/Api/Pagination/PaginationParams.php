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

use Yiisoft\Validator\Rule\Integer;
use Yiisoft\Validator\RuleInterface;

use function max;
use function min;

/**
 * Параметры постраничного вывода `?page=&perPage=`.
 */
final readonly class PaginationParams
{
    public const DEFAULT_PER_PAGE = 50;
    public const MAX_PER_PAGE = 200;

    public function __construct(
        public int $page = 1,
        public int $perPage = self::DEFAULT_PER_PAGE,
    ) {
        if ($page < 1) {
            throw new \InvalidArgumentException('Page must be greater than zero.');
        }
        if ($perPage < 1 || $perPage > self::MAX_PER_PAGE) {
            throw new \InvalidArgumentException(
                'Per page must be between 1 and ' . self::MAX_PER_PAGE . '.',
            );
        }
    }

    /** Смещение SQL OFFSET для текущей страницы. */
    public function offset(): int
    {
        return ($this->page - 1) * $this->perPage;
    }

    /**
     * Правила валидации для query-параметров (абсолютные имена `page` / `perPage`).
     *
     * @return array{page: list<RuleInterface>, perPage: list<RuleInterface>}
     */
    public static function rules(): array
    {
        return [
            'page' => [new Integer(min: 1, skipOnEmpty: true)],
            'perPage' => [new Integer(min: 1, max: self::MAX_PER_PAGE, skipOnEmpty: true)],
        ];
    }

    /**
     * Строит параметры из query; значения приводятся к допустимому диапазону,
     * поэтому вызывать нужно только после {@see self::rules()}-валидации
     * (иначе некорректный вход будет молча приведён к границам).
     *
     * @param array<array-key, mixed> $query
     */
    public static function fromQuery(array $query): self
    {
        $page = isset($query['page']) ? (int) $query['page'] : 1;
        $perPage = isset($query['perPage']) ? (int) $query['perPage'] : self::DEFAULT_PER_PAGE;

        return new self(
            page: max(1, $page),
            perPage: min(max(1, $perPage), self::MAX_PER_PAGE),
        );
    }
}

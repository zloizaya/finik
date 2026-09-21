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

namespace App\Tests\Unit\Api\Shared\Presenter;

use App\Api\Shared\Presenter\OffsetPaginatorPresenter;
use App\Api\Shared\Presenter\PresenterInterface;
use Codeception\Test\Unit;
use Yiisoft\Data\Paginator\OffsetPaginator;
use Yiisoft\Data\Reader\Iterable\IterableDataReader;

final class OffsetPaginatorPresenterTest extends Unit
{
    public function testBase(): void
    {
        $paginator = (new OffsetPaginator(
            new IterableDataReader([
                ['id' => 1, 'name' => 'Item 1'],
                ['id' => 2, 'name' => 'Item 2'],
                ['id' => 3, 'name' => 'Item 3'],
                ['id' => 4, 'name' => 'Item 4'],
                ['id' => 5, 'name' => 'Item 5'],
            ]),
        ))
            ->withPageSize(2)
            ->withCurrentPage(2);
        $presenter = new OffsetPaginatorPresenter();

        $result = $presenter->present($paginator);

        $this->assertSame(
            [
                'items' => [
                    ['id' => 3, 'name' => 'Item 3'],
                    ['id' => 4, 'name' => 'Item 4'],
                ],
                'pageSize' => 2,
                'currentPage' => 2,
                'totalPages' => 3,
            ],
            $result,
        );
    }

    public function testItemPresenter(): void
    {
        $paginator = new OffsetPaginator(
            new IterableDataReader([
                ['id' => 1, 'name' => 'Item 1'],
                ['id' => 2, 'name' => 'Item 2'],
            ]),
        );
        $presenter = new OffsetPaginatorPresenter(
            new class implements PresenterInterface {
                public function present(mixed $value): mixed
                {
                    return $value['name'];
                }
            },
        );

        $result = $presenter->present($paginator);

        $this->assertSame(
            [
                'items' => ['Item 1', 'Item 2'],
                'pageSize' => 10,
                'currentPage' => 1,
                'totalPages' => 1,
            ],
            $result,
        );
    }
}

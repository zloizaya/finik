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

namespace App\Module\Category\Api\Presenter;

use App\Api\Shared\Presenter\PresenterInterface;
use App\Module\Category\Domain\Entity\Category;

/**
 * @implements PresenterInterface<Category>
 */
final readonly class CategoryPresenter implements PresenterInterface
{
    public function __construct(private bool $withParent = false)
    {
    }

    public function present(mixed $value): array
    {
        if (!$value instanceof Category) {
            return [];
        }

        return match (true) {
            $this->withParent => [
                'id' => $value->getId(),
                'name' => $value->getName(),
                'type' => $value->getType(),
                'parentId' => $value->getParent()?->getId(),
            ],
            default => [
                'id' => $value->getId(),
                'name' => $value->getName(),
                'type' => $value->getType(),
            ],
        };
    }
}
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

namespace App\Module\Categorization\Domain\ValueObject;

use App\Module\Category\Domain\Entity\Category;

/**
 * Совпавшее правило категоризации и назначенная им категория.
 */
final readonly class CategorizationMatch
{
    public function __construct(
        private int $ruleId,
        private int $rulePriority,
        private Category $category,
    ) {
    }

    public function getRuleId(): int
    {
        return $this->ruleId;
    }

    public function getRulePriority(): int
    {
        return $this->rulePriority;
    }

    public function getCategory(): Category
    {
        return $this->category;
    }

    public function getCategoryId(): int
    {
        $categoryId = $this->category->getId();

        return $categoryId ?? throw new \LogicException('Categorization rule category has no id.');
    }
}

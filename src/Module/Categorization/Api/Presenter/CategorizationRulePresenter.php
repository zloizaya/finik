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

namespace App\Module\Categorization\Api\Presenter;

use App\Api\Shared\Presenter\PresenterInterface;
use App\Module\Categorization\Domain\Entity\CategorizationRule;

/**
 * @implements PresenterInterface<CategorizationRule>
 */
final readonly class CategorizationRulePresenter implements PresenterInterface
{
    public function present(mixed $value): array
    {
        if (!$value instanceof CategorizationRule) {
            return [];
        }

        $category = $value->getCategory();

        return [
            'id' => $value->getId(),
            'priority' => $value->getPriority(),
            'condition' => $value->rawCondition(),
            'categoryId' => $category->getId(),
            'categoryName' => $category->getName(),
            'categoryType' => $category->getType(),
            'counterpartyId' => $value->getCounterpartyId(),
            'isActive' => $value->isActive(),
            'createdAt' => $value->getCreatedAt()->format('Y-m-d H:i:s'),
            'updatedAt' => $value->getUpdatedAt()?->format('Y-m-d H:i:s'),
        ];
    }
}

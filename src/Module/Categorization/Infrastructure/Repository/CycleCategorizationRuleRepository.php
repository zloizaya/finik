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

namespace App\Module\Categorization\Infrastructure\Repository;

use App\Module\Categorization\Domain\Entity\CategorizationRule;
use App\Module\Categorization\Domain\Repository\CategorizationRuleRepositoryInterface;
use App\Shared\Api\Pagination\PaginatedResult;
use App\Shared\Api\Pagination\PaginationParams;
use App\Shared\Infrastructure\Repository\AbstractCycleRepository;
use Cycle\ORM\Select;

use function iterator_to_array;

final class CycleCategorizationRuleRepository extends AbstractCycleRepository implements CategorizationRuleRepositoryInterface
{
    protected function entityClass(): string
    {
        return CategorizationRule::class;
    }

    public function findById(int $id): ?CategorizationRule
    {
        /** @var CategorizationRule|null $rule */
        $rule = $this->repository()->findOne(['id' => $id]);

        return $rule;
    }

    public function findAll(
        ?bool $isActive = null,
        ?int $categoryId = null,
        ?int $counterpartyId = null,
        PaginationParams $params = new PaginationParams(1, PaginationParams::DEFAULT_PER_PAGE),
    ): PaginatedResult {
        /** @var Select<CategorizationRule> $query */
        $query = $this->repository()->select();

        if ($isActive !== null) {
            $query = $query->where('is_active', $isActive);
        }
        if ($categoryId !== null) {
            $query = $query->where('category_id', $categoryId);
        }
        if ($counterpartyId !== null) {
            $query = $query->where('counterparty_id', $counterpartyId);
        }

        return $this->paginate($query, ['priority' => 'ASC', 'id' => 'ASC'], $params);
    }

    public function findActiveOrdered(): array
    {
        /** @var Select<CategorizationRule> $query */
        $query = $this->repository()
            ->select()
            ->where('is_active', true)
            ->orderBy('priority')
            ->orderBy('id');

        /** @var list<CategorizationRule> $result */
        $result = iterator_to_array($query->fetchAll(), false);

        return $result;
    }

    public function save(CategorizationRule $rule): void
    {
        $this->persist($rule);
    }

    public function delete(CategorizationRule $rule): void
    {
        $this->deleteEntity($rule);
    }

    /**
     * @return iterable<CategorizationRule>
     */
    public function findAllActive(): iterable
    {
        $query = $this->repository()->select();
        $query = $query->where('is_active', true);
        $query = $query->orderBy(['priority' => 'ASC', 'id' => 'ASC']);
        /** @var list<CategorizationRule> $rules */
        $rules = $query->fetchAll();

        return $rules;
    }
}

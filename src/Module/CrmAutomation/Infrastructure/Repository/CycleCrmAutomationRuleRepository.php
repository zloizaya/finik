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

namespace App\Module\CrmAutomation\Infrastructure\Repository;

use App\Module\CrmAutomation\Domain\Entity\CrmAutomationRule;
use App\Module\CrmAutomation\Domain\Enum\CrmAutomationEntity;
use App\Module\CrmAutomation\Domain\Enum\CrmAutomationEvent;
use App\Module\CrmAutomation\Domain\Repository\CrmAutomationRuleRepositoryInterface;
use App\Shared\Api\Pagination\PaginatedResult;
use App\Shared\Api\Pagination\PaginationParams;
use App\Shared\Infrastructure\Repository\AbstractCycleRepository;
use Cycle\ORM\Select;
use Cycle\ORM\Select\QueryBuilder;

use function iterator_to_array;
use function mb_strtolower;
use function trim;

final class CycleCrmAutomationRuleRepository extends AbstractCycleRepository implements CrmAutomationRuleRepositoryInterface
{
    protected function entityClass(): string
    {
        return CrmAutomationRule::class;
    }

    public function findById(int $id, bool $includeDeleted = false): ?CrmAutomationRule
    {
        $query = $this->repository()->select()->where('id', $id);

        if (!$includeDeleted) {
            $query = $query->where('deletedAt', null);
        }

        /** @var CrmAutomationRule|null $rule */
        $rule = $query->fetchOne();

        return $rule;
    }

    public function findAll(
        ?bool $isActive = null,
        ?string $entity = null,
        ?string $event = null,
        ?string $search = null,
        ?int $legalEntityId = null,
        PaginationParams $params = new PaginationParams(),
    ): PaginatedResult {
        /** @var Select<CrmAutomationRule> $query */
        $query = $this->repository()->select()->where('deletedAt', null);

        if ($isActive !== null) {
            $query = $query->where('isActive', $isActive);
        }
        if ($entity !== null) {
            $query = $query->where('entity', $entity);
        }
        if ($event !== null) {
            $query = $query->where('event', $event);
        }
        if ($search !== null && trim($search) !== '') {
            $query = $query->where('name', 'ILIKE', '%' . trim($search) . '%');
        }
        if ($legalEntityId !== null) {
            $query = $query->andWhere(static function (QueryBuilder $builder) use ($legalEntityId): void {
                $builder
                    ->where('legalEntityId', $legalEntityId)
                    ->orWhere('legalEntityId', null);
            });
        }

        return $this->paginate($query, ['priority' => 'ASC', 'id' => 'ASC'], $params);
    }

    public function findActiveForEvent(
        CrmAutomationEntity $entity,
        CrmAutomationEvent $event,
        ?int $legalEntityId = null,
    ): array {
        /** @var Select<CrmAutomationRule> $query */
        $query = $this->repository()
            ->select()
            ->where('deletedAt', null)
            ->where('isActive', true)
            ->where('entity', $entity->value)
            ->where('event', $event->value);

        if ($legalEntityId === null) {
            // Событие без юрлица: применяются только глобальные правила.
            $query = $query->where('legalEntityId', null);
        } else {
            $query = $query->andWhere(static function (QueryBuilder $builder) use ($legalEntityId): void {
                $builder
                    ->where('legalEntityId', $legalEntityId)
                    ->orWhere('legalEntityId', null);
            });
        }

        /** @var list<CrmAutomationRule> $rules */
        $rules = iterator_to_array(
            $query->orderBy('priority')->orderBy('id')->fetchAll(),
            false,
        );

        return $rules;
    }

    public function countActiveForEvent(
        CrmAutomationEntity $entity,
        CrmAutomationEvent $event,
        ?int $legalEntityId = null,
    ): int {
        /** @var Select<CrmAutomationRule> $query */
        $query = $this->repository()
            ->select()
            ->where('deletedAt', null)
            ->where('isActive', true)
            ->where('entity', $entity->value)
            ->where('event', $event->value);

        if ($legalEntityId !== null) {
            $query = $query->andWhere(static function (QueryBuilder $builder) use ($legalEntityId): void {
                $builder
                    ->where('legalEntityId', $legalEntityId)
                    ->orWhere('legalEntityId', null);
            });
        }

        return $query->count();
    }

    public function countActiveForEventExact(
        CrmAutomationEntity $entity,
        CrmAutomationEvent $event,
        ?int $legalEntityId,
        ?int $exceptId = null,
    ): int {
        /** @var Select<CrmAutomationRule> $query */
        $query = $this->repository()
            ->select()
            ->where('deletedAt', null)
            ->where('isActive', true)
            ->where('entity', $entity->value)
            ->where('event', $event->value);

        if ($legalEntityId === null) {
            $query = $query->where('legalEntityId', null);
        } else {
            $query = $query->where('legalEntityId', $legalEntityId);
        }

        if ($exceptId !== null) {
            $query = $query->where('id', '!=', $exceptId);
        }

        return $query->count();
    }

    public function findActiveScheduleRules(): array
    {
        /** @var Select<CrmAutomationRule> $query */
        $query = $this->repository()
            ->select()
            ->where('deletedAt', null)
            ->where('isActive', true)
            ->where('event', 'IN', [
                CrmAutomationEvent::ScheduleDaily->value,
                CrmAutomationEvent::ScheduleWeekly->value,
                CrmAutomationEvent::ScheduleMonthly->value,
            ]);

        /** @var list<CrmAutomationRule> $rules */
        $rules = iterator_to_array(
            $query->orderBy('priority')->orderBy('id')->fetchAll(),
            false,
        );

        return $rules;
    }

    public function nameExists(string $name, ?int $exceptId = null): bool
    {
        $needle = mb_strtolower(trim($name));

        /** @var list<CrmAutomationRule> $rules */
        $rules = iterator_to_array(
            $this->repository()->select()->where('deletedAt', null)->fetchAll(),
            false,
        );

        foreach ($rules as $rule) {
            if ($exceptId !== null && $rule->getId() === $exceptId) {
                continue;
            }

            if (mb_strtolower(trim($rule->getName())) === $needle) {
                return true;
            }
        }

        return false;
    }

    public function save(CrmAutomationRule $rule): void
    {
        $this->persist($rule);
    }

    public function delete(CrmAutomationRule $rule): void
    {
        $this->deleteEntity($rule);
    }
}

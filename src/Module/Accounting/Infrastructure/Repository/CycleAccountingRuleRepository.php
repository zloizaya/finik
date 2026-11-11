<?php

declare(strict_types=1);

namespace App\Module\Accounting\Infrastructure\Repository;

use App\Module\Accounting\Domain\Entity\AccountingRule;
use App\Module\Accounting\Domain\Enum\AccountingEventType;
use App\Module\Accounting\Domain\Repository\AccountingRuleRepositoryInterface;
use App\Shared\Infrastructure\Repository\AbstractCycleRepository;

use function iterator_to_array;

/**
 * Cycle ORM-репозиторий правил автоматических проводок.
 */
final class CycleAccountingRuleRepository extends AbstractCycleRepository implements AccountingRuleRepositoryInterface
{
    protected function entityClass(): string
    {
        return AccountingRule::class;
    }

    public function findById(int $id): ?AccountingRule
    {
        $rule = $this->repository()->findByPK($id);

        return $rule instanceof AccountingRule ? $rule : null;
    }

    public function findByEventType(AccountingEventType $eventType): ?AccountingRule
    {
        $rule = $this->repository()
            ->select()
            ->where('event_type', $eventType->value)
            ->fetchOne();

        return $rule instanceof AccountingRule ? $rule : null;
    }

    public function findAll(): array
    {
        /** @var list<AccountingRule> $rules */
        $rules = iterator_to_array(
            $this->repository()
                ->select()
                ->orderBy('id', 'ASC')
                ->fetchAll(),
            false,
        );

        return $rules;
    }

    public function save(AccountingRule $rule): void
    {
        $this->persist($rule);
    }
}

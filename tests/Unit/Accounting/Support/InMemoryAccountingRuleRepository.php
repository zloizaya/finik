<?php

declare(strict_types=1);

namespace App\Tests\Unit\Accounting\Support;

use App\Module\Accounting\Domain\Entity\AccountingRule;
use App\Module\Accounting\Domain\Enum\AccountingEventType;
use App\Module\Accounting\Domain\Repository\AccountingRuleRepositoryInterface;
use ReflectionProperty;

use function usort;

final class InMemoryAccountingRuleRepository implements AccountingRuleRepositoryInterface
{
    /** @var array<int, AccountingRule> */
    public array $items = [];

    private int $nextId = 1;

    public function findById(int $id): ?AccountingRule
    {
        return $this->items[$id] ?? null;
    }

    public function findByEventType(AccountingEventType $eventType): ?AccountingRule
    {
        foreach ($this->items as $rule) {
            if ($rule->getEventType() === $eventType) {
                return $rule;
            }
        }

        return null;
    }

    public function findAll(): array
    {
        $items = array_values($this->items);
        usort($items, static fn(AccountingRule $left, AccountingRule $right): int => (int) $left->getId() <=> (int) $right->getId());

        return $items;
    }

    public function save(AccountingRule $rule): void
    {
        if ($rule->getId() === null) {
            $property = new ReflectionProperty(AccountingRule::class, 'id');
            $property->setValue($rule, $this->nextId++);
        }

        $id = $rule->getId();
        if ($id !== null) {
            $this->items[$id] = $rule;
        }
    }
}

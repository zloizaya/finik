<?php

declare(strict_types=1);

namespace App\Tests\Unit\Accounting\Support;

use App\Module\Accounting\Domain\Entity\AccountingPeriod;
use App\Module\Accounting\Domain\Repository\AccountingPeriodRepositoryInterface;
use ReflectionProperty;

use function usort;

final class InMemoryAccountingPeriodRepository implements AccountingPeriodRepositoryInterface
{
    /** @var array<int, AccountingPeriod> */
    public array $items = [];

    private int $nextId = 1;

    public function findById(int $id): ?AccountingPeriod
    {
        return $this->items[$id] ?? null;
    }

    public function findByPeriod(string $period): ?AccountingPeriod
    {
        foreach ($this->items as $item) {
            if ($item->getPeriod() === $period) {
                return $item;
            }
        }

        return null;
    }

    public function findAll(): array
    {
        $items = array_values($this->items);
        usort($items, static fn(AccountingPeriod $left, AccountingPeriod $right): int => $left->getPeriod() <=> $right->getPeriod());

        return $items;
    }

    public function existsByPeriod(string $period): bool
    {
        return $this->findByPeriod($period) !== null;
    }

    public function save(AccountingPeriod $period): void
    {
        if ($period->getId() === null) {
            $property = new ReflectionProperty(AccountingPeriod::class, 'id');
            $property->setValue($period, $this->nextId++);
        }

        $id = $period->getId();
        if ($id !== null) {
            $this->items[$id] = $period;
        }
    }
}

<?php

declare(strict_types=1);

namespace App\Tests\Unit\Accounting\Support;

use App\Module\Accounting\Domain\Entity\Account;
use App\Module\Accounting\Domain\Repository\AccountRepositoryInterface;
use ReflectionProperty;

use function array_filter;
use function array_values;
use function usort;

final class InMemoryAccountRepository implements AccountRepositoryInterface
{
    /** @var array<int, Account> */
    public array $items = [];

    /** @var array<int, int> */
    public array $usage = [];

    private int $nextId = 1;

    public function findById(int $id): ?Account
    {
        return $this->items[$id] ?? null;
    }

    public function findByCode(string $code): ?Account
    {
        foreach ($this->items as $account) {
            if ($account->getCode() === $code) {
                return $account;
            }
        }

        return null;
    }

    public function findAll(bool $onlyActive = false): array
    {
        $items = array_values(array_filter(
            $this->items,
            static fn(Account $account): bool => !$onlyActive || $account->isActive(),
        ));
        usort($items, static fn(Account $left, Account $right): int => (int) $left->getId() <=> (int) $right->getId());

        return $items;
    }

    public function existsByCode(string $code, ?int $exceptId = null): bool
    {
        $account = $this->findByCode($code);

        return $account !== null && $account->getId() !== $exceptId;
    }

    public function countUsage(int $accountId): int
    {
        return $this->usage[$accountId] ?? 0;
    }

    public function isInUse(int $accountId): bool
    {
        return $this->countUsage($accountId) > 0;
    }

    public function save(Account $account): void
    {
        if ($account->getId() === null) {
            $property = new ReflectionProperty(Account::class, 'id');
            $property->setValue($account, $this->nextId++);
        }

        $id = $account->getId();
        if ($id !== null) {
            $this->items[$id] = $account;
        }
    }

    public function delete(Account $account): void
    {
        $id = $account->getId();
        if ($id !== null) {
            unset($this->items[$id]);
        }
    }
}

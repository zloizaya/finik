<?php

declare(strict_types=1);

namespace App\Tests\Unit\Accounting\Support;

use App\Module\Accounting\Domain\Entity\AccountingEntry;
use App\Module\Accounting\Domain\Entity\AccountingEntryLine;
use App\Module\Accounting\Domain\Enum\AccountingEventType;
use App\Module\Accounting\Domain\Enum\EntryStatus;
use App\Module\Accounting\Domain\Repository\AccountingEntryRepositoryInterface;
use App\Shared\Api\Pagination\PaginatedResult;
use App\Shared\Api\Pagination\PaginationParams;
use DateTimeImmutable;
use ReflectionProperty;

use function array_filter;
use function array_slice;
use function array_values;
use function count;
use function in_array;
use function usort;

final class InMemoryAccountingEntryRepository implements AccountingEntryRepositoryInterface
{
    /** @var array<int, AccountingEntry> */
    public array $items = [];

    /** @var array<int, list<AccountingEntryLine>> */
    public array $lines = [];

    private int $nextId = 1;

    public function findById(int $id): ?AccountingEntry
    {
        return $this->items[$id] ?? null;
    }

    public function findByIdForUpdate(int $id): ?AccountingEntry
    {
        return $this->findById($id);
    }

    public function findBySource(
        string $sourceEntityType,
        int $sourceEntityId,
        AccountingEventType $eventType,
    ): ?AccountingEntry {
        foreach ($this->items as $entry) {
            if ($entry->getSourceEntityType() === $sourceEntityType
                && $entry->getSourceEntityId() === $sourceEntityId
                && $entry->getEventType() === $eventType
            ) {
                return $entry;
            }
        }

        return null;
    }

    public function findByDeal(int $dealId): array
    {
        return $this->filter(static fn(AccountingEntry $entry): bool => $entry->getDealId() === $dealId);
    }

    public function findFailed(): array
    {
        return $this->filter(
            static fn(AccountingEntry $entry): bool => $entry->getStatus() === EntryStatus::Failed,
        );
    }

    public function findByPeriod(
        DateTimeImmutable $from,
        DateTimeImmutable $to,
        ?array $statuses = null,
    ): array {
        return $this->filter(static function (AccountingEntry $entry) use ($from, $to, $statuses): bool {
            if ($entry->getEntryDate() < $from || $entry->getEntryDate() > $to) {
                return false;
            }

            return $statuses === null || in_array($entry->getStatus(), $statuses, true);
        });
    }

    public function findPage(
        PaginationParams $params,
        ?DateTimeImmutable $from = null,
        ?DateTimeImmutable $to = null,
        ?EntryStatus $status = null,
        ?int $dealId = null,
        ?string $sourceEntityType = null,
    ): PaginatedResult {
        $items = $this->filter(static function (AccountingEntry $entry) use (
            $from,
            $to,
            $status,
            $dealId,
            $sourceEntityType,
        ): bool {
            if ($from !== null && $entry->getEntryDate() < $from) {
                return false;
            }
            if ($to !== null && $entry->getEntryDate() > $to) {
                return false;
            }
            if ($status !== null && $entry->getStatus() !== $status) {
                return false;
            }
            if ($dealId !== null && $entry->getDealId() !== $dealId) {
                return false;
            }
            if ($sourceEntityType !== null && $entry->getSourceEntityType() !== $sourceEntityType) {
                return false;
            }

            return true;
        });

        return new PaginatedResult(
            array_slice($items, $params->offset(), $params->perPage),
            count($items),
            $params->page,
            $params->perPage,
        );
    }

    public function findLines(int $entryId): array
    {
        return $this->lines[$entryId] ?? [];
    }

    public function findLinesByEntryIds(array $entryIds): array
    {
        $result = [];
        foreach ($entryIds as $entryId) {
            $result[$entryId] = $this->findLines($entryId);
        }

        return $result;
    }

    public function saveLines(array $lines): void
    {
        foreach ($lines as $line) {
            $this->lines[$line->getEntryId()][] = $line;
        }
    }

    public function deleteLines(int $entryId): void
    {
        unset($this->lines[$entryId]);
    }

    public function save(AccountingEntry $entry): void
    {
        if ($entry->getId() === null) {
            $property = new ReflectionProperty(AccountingEntry::class, 'id');
            $property->setValue($entry, $this->nextId++);
        }

        $id = $entry->getId();
        if ($id !== null) {
            $this->items[$id] = $entry;
        }
    }

    public function findUnbalancedPosted(): array
    {
        $result = [];
        foreach ($this->items as $entry) {
            if ($entry->getStatus() !== EntryStatus::Posted) {
                continue;
            }

            $entryId = $entry->getId();
            if ($entryId === null) {
                continue;
            }

            $debit = 0;
            $credit = 0;
            foreach ($this->findLines($entryId) as $line) {
                $debit += $line->getDebit();
                $credit += $line->getCredit();
            }

            if ($debit !== $credit) {
                $result[] = ['entryId' => $entryId, 'debit' => $debit, 'credit' => $credit];
            }
        }

        return $result;
    }

    /**
     * @param callable(AccountingEntry): bool $predicate
     * @return list<AccountingEntry>
     */
    private function filter(callable $predicate): array
    {
        $items = array_values(array_filter($this->items, $predicate));
        usort($items, static fn(AccountingEntry $left, AccountingEntry $right): int => (int) $left->getId() <=> (int) $right->getId());

        return $items;
    }
}

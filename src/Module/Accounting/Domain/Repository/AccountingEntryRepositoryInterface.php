<?php

declare(strict_types=1);

namespace App\Module\Accounting\Domain\Repository;

use App\Module\Accounting\Domain\Entity\AccountingEntry;
use App\Module\Accounting\Domain\Entity\AccountingEntryLine;
use App\Module\Accounting\Domain\Enum\AccountingEventType;
use App\Module\Accounting\Domain\Enum\EntryStatus;
use App\Shared\Api\Pagination\PaginatedResult;
use App\Shared\Api\Pagination\PaginationParams;
use DateTimeImmutable;

interface AccountingEntryRepositoryInterface
{
    public function findById(int $id): ?AccountingEntry;

    /**
     * Блокировка строки проводки `SELECT ... FOR UPDATE` для смены статуса.
     */
    public function findByIdForUpdate(int $id): ?AccountingEntry;

    /**
     * Идемпотентный поиск авто-проводки по источнику события.
     */
    public function findBySource(
        string $sourceEntityType,
        int $sourceEntityId,
        AccountingEventType $eventType,
    ): ?AccountingEntry;

    /**
     * @return list<AccountingEntry>
     */
    public function findByDeal(int $dealId): array;

    /**
     * Проводки за период по `entry_date` в порядке `id`.
     *
     * @param list<EntryStatus>|null $statuses null — все статусы
     *
     * @return list<AccountingEntry>
     */
    public function findByPeriod(
        DateTimeImmutable $from,
        DateTimeImmutable $to,
        ?array $statuses = null,
    ): array;

    /**
     * Проводки в статусе `failed` для повторной обработки.
     *
     * @return list<AccountingEntry>
     */
    public function findFailed(): array;

    /**
     * @return PaginatedResult<AccountingEntry>
     */
    public function findPage(
        PaginationParams $params,
        ?DateTimeImmutable $from = null,
        ?DateTimeImmutable $to = null,
        ?EntryStatus $status = null,
        ?int $dealId = null,
        ?string $sourceEntityType = null,
    ): PaginatedResult;

    /**
     * Строки проводки в порядке `id`.
     *
     * @return list<AccountingEntryLine>
     */
    public function findLines(int $entryId): array;

    /**
     * Строки нескольких проводок одним запросом (без N+1).
     *
     * @param list<int> $entryIds
     *
     * @return array<int, list<AccountingEntryLine>> ключ — id проводки
     */
    public function findLinesByEntryIds(array $entryIds): array;

    /**
     * @param list<AccountingEntryLine> $lines
     */
    public function saveLines(array $lines): void;

    public function deleteLines(int $entryId): void;

    public function save(AccountingEntry $entry): void;

    /**
     * Проводки в статусе `posted`, где суммы дебета и кредита расходятся.
     *
     * @return list<array{entryId: int, debit: int, credit: int}>
     */
    public function findUnbalancedPosted(): array;
}

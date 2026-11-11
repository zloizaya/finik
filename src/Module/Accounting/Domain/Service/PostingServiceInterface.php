<?php

declare(strict_types=1);

namespace App\Module\Accounting\Domain\Service;

use App\Module\Accounting\Domain\Entity\AccountingEntry;
use App\Module\Accounting\Domain\Enum\AccountingEventType;
use App\Module\Accounting\Domain\ValueObject\PostingDraft;

interface PostingServiceInterface
{
    /**
     * Создаёт черновик: проверяет баланс, активность счетов и открытость
     * периода, затем сохраняет entry + lines в транзакции.
     *
     * @throws \App\Module\Accounting\Domain\Exception\AccountingValidationException
     * @throws \App\Module\Accounting\Domain\Exception\AccountingConflictException
     */
    public function createDraft(PostingDraft $draft): AccountingEntry;

    public function post(int $entryId, ?int $actorId = null): AccountingEntry;

    /**
     * Создаёт обратную проводку, исходная переходит в статус `reversed`.
     */
    public function reverse(int $entryId, ?int $actorId = null): AccountingEntry;

    /**
     * Идемпотентно создаёт проводку по правилу события.
     *
     * Возвращает `null`, если правило выключено или отсутствует.
     *
     * @param array{
     *     amount: int,
     *     currency?: string,
     *     description?: string,
     *     entryDate?: \DateTimeImmutable,
     *     dealId?: int|null,
     *     counterpartyId?: int|null,
     *     actorId?: int|null,
     *     vatAmount?: int
     * } $context
     */
    public function postForEvent(
        AccountingEventType $eventType,
        string $sourceEntityType,
        int $sourceEntityId,
        array $context,
    ): ?AccountingEntry;
}

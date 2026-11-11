<?php

declare(strict_types=1);

namespace App\Module\Accounting\Domain\Service;

use App\Module\Accounting\Domain\Entity\AccountingRule;
use App\Module\Accounting\Domain\Enum\AccountingEventType;

interface AccountingRuleServiceInterface
{
    /**
     * @return list<AccountingRule>
     */
    public function findAll(): array;

    public function findById(int $id): AccountingRule;

    public function findByEventType(AccountingEventType $eventType): AccountingRule;

    /**
     * @param array{
     *     debitAccountId?: int,
     *     creditAccountId?: int,
     *     vatAccountId?: int|null,
     *     vatRateBp?: int|null,
     *     applyVat?: bool,
     *     isActive?: bool
     * } $data
     */
    public function update(int $id, array $data, ?int $actorId = null): AccountingRule;
}

<?php

declare(strict_types=1);

namespace App\Module\Accounting\Domain\Repository;

use App\Module\Accounting\Domain\Entity\AccountingRule;
use App\Module\Accounting\Domain\Enum\AccountingEventType;

interface AccountingRuleRepositoryInterface
{
    public function findById(int $id): ?AccountingRule;

    public function findByEventType(AccountingEventType $eventType): ?AccountingRule;

    /**
     * @return list<AccountingRule>
     */
    public function findAll(): array;

    public function save(AccountingRule $rule): void;
}

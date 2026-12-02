<?php

declare(strict_types=1);

namespace App\Shared\CustomField\Infrastructure\Repository;

use App\Shared\CustomField\Domain\Entity\CounterpartyCustomFieldValue;
use App\Shared\CustomField\Domain\Entity\CustomFieldValueInterface;
use App\Shared\CustomField\Domain\Repository\CounterpartyCustomFieldValueRepositoryInterface;

final class CycleCounterpartyCustomFieldValueRepository extends AbstractCycleCustomFieldValueRepository implements CounterpartyCustomFieldValueRepositoryInterface
{
    protected function entityClass(): string
    {
        return CounterpartyCustomFieldValue::class;
    }

    protected function entityColumn(): string
    {
        return 'counterparty_id';
    }

    public function createValue(int $fieldId, int $entityId): CustomFieldValueInterface
    {
        return new CounterpartyCustomFieldValue($fieldId, $entityId);
    }
}

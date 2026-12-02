<?php

declare(strict_types=1);

namespace App\Shared\CustomField\Infrastructure\Repository;

use App\Shared\CustomField\Domain\Entity\CustomFieldValueInterface;
use App\Shared\CustomField\Domain\Entity\DealCustomFieldValue;
use App\Shared\CustomField\Domain\Repository\DealCustomFieldValueRepositoryInterface;

final class CycleDealCustomFieldValueRepository extends AbstractCycleCustomFieldValueRepository implements DealCustomFieldValueRepositoryInterface
{
    protected function entityClass(): string
    {
        return DealCustomFieldValue::class;
    }

    protected function entityColumn(): string
    {
        return 'deal_id';
    }

    public function createValue(int $fieldId, int $entityId): CustomFieldValueInterface
    {
        return new DealCustomFieldValue($fieldId, $entityId);
    }
}

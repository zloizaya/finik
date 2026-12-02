<?php

declare(strict_types=1);

namespace App\Shared\CustomField\Infrastructure\Repository;

use App\Shared\CustomField\Domain\Entity\ContactCustomFieldValue;
use App\Shared\CustomField\Domain\Entity\CustomFieldValueInterface;
use App\Shared\CustomField\Domain\Repository\ContactCustomFieldValueRepositoryInterface;

final class CycleContactCustomFieldValueRepository extends AbstractCycleCustomFieldValueRepository implements ContactCustomFieldValueRepositoryInterface
{
    protected function entityClass(): string
    {
        return ContactCustomFieldValue::class;
    }

    protected function entityColumn(): string
    {
        return 'contact_id';
    }

    public function createValue(int $fieldId, int $entityId): CustomFieldValueInterface
    {
        return new ContactCustomFieldValue($fieldId, $entityId);
    }
}

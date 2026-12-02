<?php

declare(strict_types=1);

namespace App\Shared\CustomField\Application\Service;

use App\Shared\CustomField\Domain\Enum\CustomFieldEntityType;
use App\Shared\CustomField\Domain\Repository\ContactCustomFieldValueRepositoryInterface;
use App\Shared\CustomField\Domain\Repository\CounterpartyCustomFieldValueRepositoryInterface;
use App\Shared\CustomField\Domain\Repository\CustomFieldValueRepositoryInterface;
use App\Shared\CustomField\Domain\Repository\DealCustomFieldValueRepositoryInterface;

/**
 * Выбор репозитория значений по типу сущности.
 */
final readonly class CustomFieldValueRepositoryRegistry
{
    public function __construct(
        private DealCustomFieldValueRepositoryInterface $deals,
        private ContactCustomFieldValueRepositoryInterface $contacts,
        private CounterpartyCustomFieldValueRepositoryInterface $counterparties,
    ) {
    }

    public function for(CustomFieldEntityType $entityType): CustomFieldValueRepositoryInterface
    {
        return match ($entityType) {
            CustomFieldEntityType::Deal => $this->deals,
            CustomFieldEntityType::Contact => $this->contacts,
            CustomFieldEntityType::Counterparty => $this->counterparties,
        };
    }
}

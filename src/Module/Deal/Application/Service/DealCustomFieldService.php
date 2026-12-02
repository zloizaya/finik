<?php

declare(strict_types=1);

namespace App\Module\Deal\Application\Service;

use App\Module\Deal\Domain\Service\DealCustomFieldServiceInterface;
use App\Shared\CustomField\Domain\Entity\CustomFieldDefinition;
use App\Shared\CustomField\Domain\Enum\CustomFieldEntityType;
use App\Shared\CustomField\Domain\Service\CustomFieldServiceInterface;

/**
 * Фасад пользовательских полей сделки поверх общего сервиса.
 *
 * Сохраняет прежние имена методов для Deal API и CRM Automation; тип
 * сущности всегда `deal`.
 */
final readonly class DealCustomFieldService implements DealCustomFieldServiceInterface
{
    public function __construct(
        private CustomFieldServiceInterface $service,
    ) {
    }

    public function definitions(bool $includeArchived = false): array
    {
        return $this->service->definitions(CustomFieldEntityType::Deal, $includeArchived);
    }

    public function findById(int $id): CustomFieldDefinition
    {
        return $this->service->findById(CustomFieldEntityType::Deal, $id);
    }

    public function create(array $data, ?int $actorId = null): CustomFieldDefinition
    {
        return $this->service->create(CustomFieldEntityType::Deal, $data, $actorId);
    }

    public function update(int $id, array $data, ?int $actorId = null): CustomFieldDefinition
    {
        return $this->service->update(CustomFieldEntityType::Deal, $id, $data, $actorId);
    }

    public function delete(int $id, ?int $actorId = null): array
    {
        return $this->service->delete(CustomFieldEntityType::Deal, $id, $actorId);
    }

    public function reorder(array $ids, ?int $actorId = null): array
    {
        return $this->service->reorder(CustomFieldEntityType::Deal, $ids, $actorId);
    }

    public function valuesForDeal(int $dealId): array
    {
        return $this->service->valuesForEntity(CustomFieldEntityType::Deal, $dealId);
    }

    public function valuesForDeals(array $dealIds): array
    {
        return $this->service->valuesForEntities(CustomFieldEntityType::Deal, $dealIds);
    }

    public function validateForCreate(array $customFields): array
    {
        return $this->service->validateForCreate(CustomFieldEntityType::Deal, $customFields);
    }

    public function validateForUpdate(array $customFields): array
    {
        return $this->service->validateForUpdate(CustomFieldEntityType::Deal, $customFields);
    }

    public function saveValuesForDeal(int $dealId, array $values): void
    {
        $this->service->saveValues(CustomFieldEntityType::Deal, $dealId, $values);
    }

    public function setValue(int $dealId, string $code, mixed $value, ?int $actorId = null): void
    {
        $this->service->setValue(CustomFieldEntityType::Deal, $dealId, $code, $value, $actorId);
    }
}

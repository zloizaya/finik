<?php

declare(strict_types=1);

namespace App\Shared\CustomField\Api\Presenter;

use App\Api\Shared\Presenter\PresenterInterface;
use App\Shared\CustomField\Domain\Entity\CustomFieldDefinition;
use App\Shared\CustomField\Domain\Enum\CustomFieldType;
use App\Shared\CustomField\Domain\Service\CustomFieldServiceInterface;

/**
 * @implements PresenterInterface<CustomFieldDefinition>
 */
final readonly class CustomFieldDefinitionPresenter implements PresenterInterface
{
    public function __construct(
        private CustomFieldServiceInterface $service,
    ) {
    }

    public function present(mixed $value): array
    {
        if (!$value instanceof CustomFieldDefinition) {
            return [];
        }

        $id = (int) $value->getId();
        $default = $value->getDefaultValue();
        if ($value->getType() === CustomFieldType::Number && $default !== null) {
            $default = (float) $default;
        }

        return [
            'id' => $value->getId(),
            'entityType' => $value->getEntityType()->value,
            'code' => $value->getCode(),
            'name' => $value->getName(),
            'type' => $value->getType()->value,
            'description' => $value->getDescription(),
            'options' => $value->getOptions(),
            'referenceTarget' => $value->getReferenceTarget()?->value,
            'defaultValue' => $default,
            'isRequired' => $value->isRequired(),
            'isActive' => $value->isActive(),
            'showInCard' => $value->isShowInCard(),
            'showInForm' => $value->isShowInForm(),
            'sortOrder' => $value->getSortOrder(),
            'archivedAt' => $value->getArchivedAt()?->format(DATE_ATOM),
            'createdByUserId' => $value->getCreatedByUserId(),
            'usageCount' => $id > 0 ? $this->service->usageCount($value->getEntityType(), $id) : 0,
            'createdAt' => $value->getCreatedAt()->format(DATE_ATOM),
            'updatedAt' => $value->getUpdatedAt()?->format(DATE_ATOM),
        ];
    }
}

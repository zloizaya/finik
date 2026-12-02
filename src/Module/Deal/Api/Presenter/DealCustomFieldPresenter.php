<?php

declare(strict_types=1);

namespace App\Module\Deal\Api\Presenter;

use App\Api\Shared\Presenter\PresenterInterface;
use App\Module\Deal\Domain\Entity\DealCustomField;
use App\Module\Deal\Domain\Enum\DealCustomFieldType;
use App\Module\Deal\Domain\Repository\DealCustomFieldValueRepositoryInterface;

/**
 * @implements PresenterInterface<DealCustomField>
 */
final readonly class DealCustomFieldPresenter implements PresenterInterface
{
    public function __construct(
        private DealCustomFieldValueRepositoryInterface $values,
    ) {
    }

    public function present(mixed $value): array
    {
        if (!$value instanceof DealCustomField) {
            return [];
        }

        $id = (int) $value->getId();
        $default = $value->getDefaultValue();
        if ($value->getType() === DealCustomFieldType::Number && $default !== null) {
            $default = (float) $default;
        }

        return [
            'id' => $value->getId(),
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
            'usageCount' => $id > 0 ? $this->values->countDistinctDeals($id) : 0,
            'createdAt' => $value->getCreatedAt()->format(DATE_ATOM),
            'updatedAt' => $value->getUpdatedAt()?->format(DATE_ATOM),
        ];
    }
}

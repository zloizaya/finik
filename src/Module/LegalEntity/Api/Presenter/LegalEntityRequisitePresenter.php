<?php

declare(strict_types=1);

namespace App\Module\LegalEntity\Api\Presenter;

use App\Api\Shared\Presenter\PresenterInterface;
use App\Module\LegalEntity\Domain\Entity\LegalEntityRequisite;

/**
 * @implements PresenterInterface<LegalEntityRequisite>
 */
final readonly class LegalEntityRequisitePresenter implements PresenterInterface
{
    public function present(mixed $value): array
    {
        if (!$value instanceof LegalEntityRequisite) {
            return [];
        }

        return [
            'id' => $value->getId(),
            'legalEntityId' => $value->getLegalEntityId(),
            'name' => $value->getName(),
            'bankName' => $value->getBankName(),
            'bankBik' => $value->getBankBik(),
            'bankAccount' => $value->getBankAccount(),
            'bankCorrespondentAccount' => $value->getBankCorrespondentAccount(),
            'isDefault' => $value->isDefault(),
            'sortOrder' => $value->getSortOrder(),
            'createdAt' => $value->getCreatedAt()->format(DATE_ATOM),
            'updatedAt' => $value->getUpdatedAt()?->format(DATE_ATOM),
        ];
    }
}

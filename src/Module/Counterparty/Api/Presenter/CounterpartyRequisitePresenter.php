<?php

declare(strict_types=1);

namespace App\Module\Counterparty\Api\Presenter;

use App\Api\Shared\Presenter\PresenterInterface;
use App\Module\Counterparty\Domain\Entity\CounterpartyRequisite;

/**
 * @implements PresenterInterface<CounterpartyRequisite>
 */
final readonly class CounterpartyRequisitePresenter implements PresenterInterface
{
    public function present(mixed $value): array
    {
        if (!$value instanceof CounterpartyRequisite) {
            return [];
        }

        return [
            'id' => $value->getId(),
            'counterpartyId' => $value->getCounterpartyId(),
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

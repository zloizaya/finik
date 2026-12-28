<?php

declare(strict_types=1);

namespace App\Module\Tax\Api\Presenter;

use App\Api\Shared\Presenter\PresenterInterface;
use App\Module\Tax\Domain\Entity\TaxProfile;

/** @implements PresenterInterface<TaxProfile> */
final readonly class TaxProfileListPresenter implements PresenterInterface
{
    public function present(mixed $value): array
    {
        if (!$value instanceof TaxProfile) {
            return [];
        }

        return [
            'id' => $value->getId(),
            'name' => $value->getName(),
            'regime' => $value->getRegime()->value,
            'rate' => $value->getRate(),
            'region' => $value->getRegion(),
            'legalEntityId' => $value->getLegalEntityId(),
            'isActive' => $value->isActive(),
            'periodStart' => $value->getPeriodStart()?->format('Y-m-d'),
            'periodEnd' => $value->getPeriodEnd()?->format('Y-m-d'),
            'archivedAt' => $value->getArchivedAt()?->format(DATE_ATOM),
            'note' => $value->getNote(),
            'createdAt' => $value->getCreatedAt()->format(DATE_ATOM),
        ];
    }
}

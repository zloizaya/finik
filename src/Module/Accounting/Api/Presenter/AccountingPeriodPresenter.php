<?php

declare(strict_types=1);

namespace App\Module\Accounting\Api\Presenter;

use App\Api\Shared\Presenter\PresenterInterface;
use App\Module\Accounting\Domain\Entity\AccountingPeriod;

/**
 * @implements PresenterInterface<AccountingPeriod>
 */
final readonly class AccountingPeriodPresenter implements PresenterInterface
{
    public function present(mixed $value): array
    {
        if (!$value instanceof AccountingPeriod) {
            return [];
        }

        return [
            'id' => $value->getId(),
            'period' => $value->getPeriod(),
            'status' => $value->getStatus()->value,
            'closedAt' => $value->getClosedAt()?->format(DATE_ATOM),
            'closedBy' => $value->getClosedBy(),
            'createdAt' => $value->getCreatedAt()->format(DATE_ATOM),
            'updatedAt' => $value->getUpdatedAt()?->format(DATE_ATOM),
        ];
    }
}

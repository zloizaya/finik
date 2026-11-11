<?php

declare(strict_types=1);

namespace App\Module\Accounting\Api\Presenter;

use App\Api\Shared\Presenter\PresenterInterface;
use App\Module\Accounting\Domain\Entity\Account;

/**
 * @implements PresenterInterface<Account>
 */
final readonly class AccountPresenter implements PresenterInterface
{
    public function present(mixed $value): array
    {
        if (!$value instanceof Account) {
            return [];
        }

        return [
            'id' => $value->getId(),
            'code' => $value->getCode(),
            'name' => $value->getName(),
            'accountType' => $value->getAccountType()->value,
            'parentId' => $value->getParentId(),
            'isActive' => $value->isActive(),
            'createdAt' => $value->getCreatedAt()->format(DATE_ATOM),
            'updatedAt' => $value->getUpdatedAt()?->format(DATE_ATOM),
        ];
    }
}

<?php

declare(strict_types=1);

namespace App\Module\Fund\Api\Presenter;

use App\Api\Shared\Presenter\PresenterInterface;
use App\Module\Auth\Domain\Repository\UserRepositoryInterface;
use App\Module\Fund\Domain\Entity\FundAllocation;

/**
 * @implements PresenterInterface<FundAllocation>
 */
final readonly class FundAllocationPresenter implements PresenterInterface
{
    public function __construct(
        private UserRepositoryInterface $users,
    ) {}

    public function present(mixed $value): array
    {
        if (!$value instanceof FundAllocation) {
            return [];
        }

        $createdBy = $value->getCreatedBy();
        $user = $createdBy !== null
            ? $this->users->findById($createdBy)
            : null;

        return [
            'id' => $value->getId(),
            'fundId' => $value->getFundId(),
            'date' => $value->getDate()->format('Y-m-d'),
            'amount' => $value->getAmount(),
            'description' => $value->getDescription(),
            'createdBy' => $value->getCreatedBy(),
            'createdByName' => $user?->getEmail(),
            'createdAt' => $value->getCreatedAt()->format(DATE_ATOM),
        ];
    }
}

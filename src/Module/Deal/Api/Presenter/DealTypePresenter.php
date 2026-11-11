<?php

declare(strict_types=1);

namespace App\Module\Deal\Api\Presenter;

use App\Api\Shared\Presenter\PresenterInterface;
use App\Module\Deal\Domain\Entity\DealType;
use App\Module\Deal\Domain\Repository\DealRepositoryInterface;

/**
 * @implements PresenterInterface<DealType>
 */
final readonly class DealTypePresenter implements PresenterInterface
{
    public function __construct(
        private DealRepositoryInterface $deals,
    ) {}

    public function present(mixed $value): array
    {
        if (!$value instanceof DealType) {
            return [];
        }

        $id = (int) $value->getId();

        return [
            'id' => $value->getId(),
            'name' => $value->getName(),
            'color' => $value->getColor(),
            'sortOrder' => $value->getSortOrder(),
            'isActive' => $value->isActive(),
            'usageCount' => $id > 0 ? $this->deals->countByType($id) : 0,
            'createdAt' => $value->getCreatedAt()->format(DATE_ATOM),
            'updatedAt' => $value->getUpdatedAt()?->format(DATE_ATOM),
        ];
    }
}

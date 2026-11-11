<?php

declare(strict_types=1);

namespace App\Module\Deal\Api\Presenter;

use App\Api\Shared\Presenter\PresenterInterface;
use App\Module\Deal\Domain\Entity\DealTag;
use App\Module\Deal\Domain\Repository\DealTagRepositoryInterface;

/**
 * @implements PresenterInterface<DealTag>
 */
final readonly class DealTagPresenter implements PresenterInterface
{
    public function __construct(
        private DealTagRepositoryInterface $tags,
    ) {}

    public function present(mixed $value): array
    {
        if (!$value instanceof DealTag) {
            return [];
        }

        $id = (int) $value->getId();
        $usage = $id > 0 ? $this->tags->countUsageByTagIds([$id]) : [];

        return [
            'id' => $value->getId(),
            'name' => $value->getName(),
            'color' => $value->getColor(),
            'sortOrder' => $value->getSortOrder(),
            'isActive' => $value->isActive(),
            'usageCount' => $id > 0 ? ($usage[$id] ?? 0) : 0,
            'createdAt' => $value->getCreatedAt()->format(DATE_ATOM),
            'updatedAt' => $value->getUpdatedAt()?->format(DATE_ATOM),
        ];
    }
}

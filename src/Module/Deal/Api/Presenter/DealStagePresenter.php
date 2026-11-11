<?php

declare(strict_types=1);

namespace App\Module\Deal\Api\Presenter;

use App\Api\Shared\Presenter\PresenterInterface;
use App\Module\Deal\Domain\Entity\DealStage;
use App\Module\Deal\Domain\Repository\DealRepositoryInterface;

/**
 * @implements PresenterInterface<DealStage>
 */
final readonly class DealStagePresenter implements PresenterInterface
{
    public function __construct(
        private DealRepositoryInterface $deals,
    ) {}

    public function present(mixed $value): array
    {
        if (!$value instanceof DealStage) {
            return [];
        }

        $id = (int) $value->getId();

        return [
            'id' => $value->getId(),
            'pipelineId' => $value->getPipelineId(),
            'name' => $value->getName(),
            'sortOrder' => $value->getSortOrder(),
            'color' => $value->getColor(),
            'group' => $value->getGroup()->value,
            'dealsCount' => $id > 0 ? $this->deals->countByStage($id) : 0,
            'createdAt' => $value->getCreatedAt()->format(DATE_ATOM),
            'updatedAt' => $value->getUpdatedAt()?->format(DATE_ATOM),
        ];
    }
}

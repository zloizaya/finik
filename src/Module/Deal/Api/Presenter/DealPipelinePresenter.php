<?php

declare(strict_types=1);

namespace App\Module\Deal\Api\Presenter;

use App\Api\Shared\Presenter\CollectionPresenter;
use App\Api\Shared\Presenter\PresenterInterface;
use App\Module\Deal\Domain\Entity\DealPipeline;
use App\Module\Deal\Domain\Repository\DealRepositoryInterface;
use App\Module\Deal\Domain\Repository\DealStageRepositoryInterface;

/**
 * @implements PresenterInterface<DealPipeline>
 */
final readonly class DealPipelinePresenter implements PresenterInterface
{
    public function __construct(
        private DealStageRepositoryInterface $stages,
        private DealRepositoryInterface $deals,
        private DealStagePresenter $stagePresenter,
        private bool $includeStages = true,
    ) {}

    public function present(mixed $value): array
    {
        if (!$value instanceof DealPipeline) {
            return [];
        }

        $id = (int) $value->getId();
        $stageEntities = $id > 0 ? $this->stages->findByPipeline($id) : [];

        $data = [
            'id' => $value->getId(),
            'name' => $value->getName(),
            'isDefault' => $value->isDefault(),
            'sortOrder' => $value->getSortOrder(),
            'autoWonStageId' => $value->getAutoWonStageId(),
            'autoLostStageId' => $value->getAutoLostStageId(),
            'dealsCount' => $id > 0 ? $this->deals->countByPipeline($id) : 0,
            'createdAt' => $value->getCreatedAt()->format(DATE_ATOM),
            'updatedAt' => $value->getUpdatedAt()?->format(DATE_ATOM),
        ];

        if ($this->includeStages) {
            $data['stages'] = (new CollectionPresenter($this->stagePresenter))->present($stageEntities);
        }

        return $data;
    }
}

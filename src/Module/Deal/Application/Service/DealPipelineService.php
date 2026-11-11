<?php

declare(strict_types=1);

namespace App\Module\Deal\Application\Service;

use App\Module\Audit\Domain\Enum\AuditAction;
use App\Module\Audit\Domain\Service\AuditServiceInterface;
use App\Module\Deal\Domain\Entity\DealPipeline;
use App\Module\Deal\Domain\Entity\DealStage;
use App\Module\Deal\Domain\Enum\DealStageGroup;
use App\Module\Deal\Domain\Exception\DealConflictException;
use App\Module\Deal\Domain\Exception\DealPipelineNotFoundException;
use App\Module\Deal\Domain\Exception\DealValidationException;
use App\Module\Deal\Domain\Repository\DealPipelineRepositoryInterface;
use App\Module\Deal\Domain\Repository\DealRepositoryInterface;
use App\Module\Deal\Domain\Repository\DealStageRepositoryInterface;
use App\Module\Deal\Domain\Service\DealPipelineServiceInterface;
use Cycle\Database\DatabaseInterface;

use function array_key_exists;
use function count;
use function trim;

final class DealPipelineService implements DealPipelineServiceInterface
{
    private const ENTITY_TYPE = 'deal_pipeline';

    public function __construct(
        private readonly DealPipelineRepositoryInterface $pipelines,
        private readonly DealStageRepositoryInterface $stages,
        private readonly DealRepositoryInterface $deals,
        private readonly AuditServiceInterface $auditService,
        private readonly DatabaseInterface $database,
    ) {
    }

    public function findAll(): array
    {
        return $this->pipelines->findAll();
    }

    public function findById(int $id): DealPipeline
    {
        return $this->pipelines->findById($id) ?? throw DealPipelineNotFoundException::forId($id);
    }

    public function create(array $data, ?int $actorId = null): DealPipeline
    {
        $name = trim($data['name'] ?? '');
        if ($name === '') {
            throw DealValidationException::invalid('Deal pipeline name must not be empty.');
        }
        if ($this->pipelines->existsByName($name)) {
            throw DealConflictException::duplicatePipelineName($name);
        }

        $existing = $this->pipelines->findAll();
        $isDefault = $data['isDefault'] ?? false;
        if ($existing === [] || (!$isDefault && $this->pipelines->findDefault() === null)) {
            $isDefault = true;
        }

        $sortOrder = array_key_exists('sortOrder', $data)
            ? $data['sortOrder']
            : $this->pipelines->maxSortOrder() + 1;

        $pipeline = $this->database->transaction(function () use (
            $name,
            $isDefault,
            $sortOrder,
            $existing,
            $data,
        ): DealPipeline {
            if ($isDefault) {
                foreach ($existing as $item) {
                    if ($item->isDefault()) {
                        $item->setDefault(false);
                        $this->pipelines->save($item);
                    }
                }
            }

            $pipeline = new DealPipeline($name, $isDefault, $sortOrder);
            $this->pipelines->save($pipeline);

            $pipelineId = $pipeline->getId();
            if ($pipelineId === null) {
                throw new \RuntimeException('Failed to persist deal pipeline.');
            }

            // R17: при создании воронки автоматически появляется стадия «Новая».
            $this->stages->save(new DealStage(
                $pipelineId,
                'Новая',
                0,
                DealStage::DEFAULT_COLOR,
                DealStageGroup::Open,
            ));

            $autoWonStageId = array_key_exists('autoWonStageId', $data)
                ? $this->nullableId($data['autoWonStageId'])
                : null;
            $autoLostStageId = array_key_exists('autoLostStageId', $data)
                ? $this->nullableId($data['autoLostStageId'])
                : null;

            if ($autoWonStageId !== null) {
                $pipeline->changeAutoWonStage($this->assertAutoStage($autoWonStageId, $pipelineId, DealStageGroup::Won));
            }
            if ($autoLostStageId !== null) {
                $pipeline->changeAutoLostStage($this->assertAutoStage($autoLostStageId, $pipelineId, DealStageGroup::Lost));
            }
            if ($autoWonStageId !== null || $autoLostStageId !== null) {
                $this->pipelines->save($pipeline);
            }

            return $pipeline;
        });

        $this->auditService->log(self::ENTITY_TYPE, (string) $pipeline->getId(), AuditAction::Create, $actorId);

        return $pipeline;
    }

    public function update(int $id, array $data, ?int $actorId = null): DealPipeline
    {
        $pipeline = $this->findById($id);
        $before = $this->snapshot($pipeline);

        if (array_key_exists('name', $data)) {
            $name = trim($data['name']);
            if ($name === '') {
                throw DealValidationException::invalid('Deal pipeline name must not be empty.');
            }
            if ($this->pipelines->existsByName($name, $id)) {
                throw DealConflictException::duplicatePipelineName($name);
            }
            $pipeline->changeName($name);
        }

        if (array_key_exists('sortOrder', $data)) {
            $pipeline->changeSortOrder($data['sortOrder']);
        }

        $this->database->transaction(function () use ($id, $data, $pipeline): void {
            if (array_key_exists('isDefault', $data)) {
                $isDefault = $data['isDefault'];
                if ($isDefault) {
                    foreach ($this->pipelines->findAll() as $item) {
                        if ($item->getId() !== $id && $item->isDefault()) {
                            $item->setDefault(false);
                            $this->pipelines->save($item);
                        }
                    }
                    $pipeline->setDefault(true);
                } elseif ($pipeline->isDefault()) {
                    $hasAnotherDefault = false;
                    foreach ($this->pipelines->findAll() as $item) {
                        if ($item->getId() !== $id && $item->isDefault()) {
                            $hasAnotherDefault = true;
                            break;
                        }
                    }
                    if (!$hasAnotherDefault) {
                        throw DealConflictException::defaultPipelineRequired();
                    }
                    $pipeline->setDefault(false);
                }
            }

            if (array_key_exists('autoWonStageId', $data)) {
                $stageId = $this->nullableId($data['autoWonStageId']);
                $pipeline->changeAutoWonStage(
                    $stageId === null ? null : $this->assertAutoStage($stageId, $id, DealStageGroup::Won),
                );
            }

            if (array_key_exists('autoLostStageId', $data)) {
                $stageId = $this->nullableId($data['autoLostStageId']);
                $pipeline->changeAutoLostStage(
                    $stageId === null ? null : $this->assertAutoStage($stageId, $id, DealStageGroup::Lost),
                );
            }

            $this->pipelines->save($pipeline);
        });
        $changes = $this->auditService->diff($before, $this->snapshot($pipeline));
        if ($changes !== []) {
            $this->auditService->log(self::ENTITY_TYPE, (string) $id, AuditAction::Update, $actorId, $changes);
        }

        return $pipeline;
    }

    public function delete(int $id, ?int $actorId = null): void
    {
        $pipeline = $this->findById($id);

        if (count($this->pipelines->findAll()) <= 1) {
            throw DealConflictException::cannotDeleteLastPipeline();
        }
        if ($this->deals->countByPipeline($id) > 0) {
            throw DealConflictException::pipelineInUse($id);
        }

        $this->database->transaction(function () use ($pipeline): void {
            $wasDefault = $pipeline->isDefault();
            $this->pipelines->delete($pipeline);

            if ($wasDefault) {
                $remaining = $this->pipelines->findAll();
                if ($remaining !== []) {
                    $remaining[0]->setDefault(true);
                    $this->pipelines->save($remaining[0]);
                }
            }
        });

        $this->auditService->log(self::ENTITY_TYPE, (string) $id, AuditAction::Delete, $actorId);
    }

    private function nullableId(mixed $value): ?int
    {
        if ($value === null || $value === '') {
            return null;
        }

        $id = (int) $value;
        if ($id < 1) {
            throw DealValidationException::invalid('Identifier must be a positive integer.');
        }

        return $id;
    }

    private function assertAutoStage(int $stageId, int $pipelineId, DealStageGroup $expected): int
    {
        $stage = $this->stages->findById($stageId);
        if ($stage === null || $stage->getPipelineId() !== $pipelineId || $stage->getGroup() !== $expected) {
            throw DealConflictException::invalidAutomationStage($stageId, $expected->value);
        }

        return $stageId;
    }

    /**
     * @return array<string, mixed>
     */
    private function snapshot(DealPipeline $pipeline): array
    {
        return [
            'name' => $pipeline->getName(),
            'isDefault' => $pipeline->isDefault(),
            'sortOrder' => $pipeline->getSortOrder(),
            'autoWonStageId' => $pipeline->getAutoWonStageId(),
            'autoLostStageId' => $pipeline->getAutoLostStageId(),
        ];
    }
}

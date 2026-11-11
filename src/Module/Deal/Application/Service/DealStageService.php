<?php

declare(strict_types=1);

namespace App\Module\Deal\Application\Service;

use App\Module\Audit\Domain\Enum\AuditAction;
use App\Module\Audit\Domain\Service\AuditServiceInterface;
use App\Module\Deal\Domain\Entity\Deal;
use App\Module\Deal\Domain\Entity\DealStage;
use App\Module\Deal\Domain\Enum\DealStageGroup;
use App\Module\Deal\Domain\Enum\DealStatus;
use App\Module\Deal\Domain\Exception\DealConflictException;
use App\Module\Deal\Domain\Exception\DealStageNotFoundException;
use App\Module\Deal\Domain\Exception\DealValidationException;
use App\Module\Deal\Domain\Repository\DealPipelineRepositoryInterface;
use App\Module\Deal\Domain\Repository\DealRepositoryInterface;
use App\Module\Deal\Domain\Repository\DealStageRepositoryInterface;
use App\Module\Deal\Domain\Service\DealStageServiceInterface;
use App\Shared\Event\BusinessEvent;
use App\Shared\Event\DealEvent;
use Cycle\Database\DatabaseInterface;
use DateTimeImmutable;
use Psr\EventDispatcher\EventDispatcherInterface;

use function array_key_exists;
use function array_unique;
use function array_values;
use function implode;
use function is_string;
use function preg_match;
use function sort;
use function sprintf;
use function trim;

final class DealStageService implements DealStageServiceInterface
{
    private const ENTITY_TYPE = 'deal_stage';

    public function __construct(
        private readonly DealStageRepositoryInterface $stages,
        private readonly DealPipelineRepositoryInterface $pipelines,
        private readonly DealRepositoryInterface $deals,
        private readonly AuditServiceInterface $auditService,
        private readonly EventDispatcherInterface $eventDispatcher,
        private readonly DatabaseInterface $database,
    ) {
    }

    public function findByPipeline(int $pipelineId): array
    {
        return $this->stages->findByPipeline($pipelineId);
    }

    public function findById(int $id): DealStage
    {
        return $this->stages->findById($id) ?? throw DealStageNotFoundException::forId($id);
    }

    public function create(array $data, ?int $actorId = null): DealStage
    {
        $pipelineId = $data['pipelineId'] ?? 0;
        if ($pipelineId < 1 || $this->pipelines->findById($pipelineId) === null) {
            throw DealValidationException::invalid("Deal pipeline {$pipelineId} not found.");
        }

        $name = trim($data['name'] ?? '');
        if ($name === '') {
            throw DealValidationException::invalid('Deal stage name must not be empty.');
        }
        if ($this->stages->existsByName($pipelineId, $name)) {
            throw DealConflictException::duplicateStageName($pipelineId, $name);
        }

        $color = $this->color($data['color'] ?? DealStage::DEFAULT_COLOR);
        $group = $this->group($data['group'] ?? DealStageGroup::Open);
        $sortOrder = array_key_exists('sortOrder', $data)
            ? $data['sortOrder']
            : $this->stages->maxSortOrder($pipelineId) + 1;

        $stage = new DealStage($pipelineId, $name, $sortOrder, $color, $group);
        $this->stages->save($stage);

        $this->auditService->log(self::ENTITY_TYPE, (string) $stage->getId(), AuditAction::Create, $actorId);

        return $stage;
    }

    public function update(int $id, array $data, ?int $actorId = null): DealStage
    {
        $stage = $this->findById($id);
        $before = $this->snapshot($stage);
        $previousGroup = $stage->getGroup();

        if (array_key_exists('name', $data)) {
            $name = trim($data['name']);
            if ($name === '') {
                throw DealValidationException::invalid('Deal stage name must not be empty.');
            }
            if ($this->stages->existsByName($stage->getPipelineId(), $name, $id)) {
                throw DealConflictException::duplicateStageName($stage->getPipelineId(), $name);
            }
            $stage->changeName($name);
        }

        if (array_key_exists('sortOrder', $data)) {
            $stage->changeSortOrder($data['sortOrder']);
        }
        if (array_key_exists('color', $data)) {
            $stage->changeColor($this->color($data['color']));
        }
        if (array_key_exists('group', $data)) {
            $stage->changeGroup($this->group($data['group']));
        }

        $groupChanged = $stage->getGroup() !== $previousGroup;
        $events = [];

        $this->database->transaction(function () use ($stage, $groupChanged, $actorId, &$events): void {
            $this->stages->save($stage);

            if (!$groupChanged) {
                return;
            }

            $this->clearInvalidAutomationStages($stage);
            $stageId = (int) $stage->getId();

            foreach ($this->deals->findByStageForUpdate($stageId) as $deal) {
                $previousStatus = $deal->getStatus();
                $this->applyStageStatus($deal, $stage);
                $this->deals->save($deal);

                $this->auditService->log(
                    'deal',
                    (string) $deal->getId(),
                    AuditAction::Update,
                    $actorId,
                    [
                        'event' => 'deal.stage_group_changed',
                        'stageId' => $stageId,
                        'status' => [
                            'old' => $previousStatus->value,
                            'new' => $deal->getStatus()->value,
                        ],
                    ],
                );

                $eventName = $this->statusEventName($deal->getStatus(), $previousStatus);
                if ($eventName !== null) {
                    $events[] = [$eventName, $deal, $previousStatus];
                }
            }
        });

        $changes = $this->auditService->diff($before, $this->snapshot($stage));
        if ($changes !== []) {
            $this->auditService->log(self::ENTITY_TYPE, (string) $id, AuditAction::Update, $actorId, $changes);
        }

        foreach ($events as [$eventName, $deal, $previousStatus]) {
            $this->dispatchStatusEvent($eventName, $deal, $previousStatus);
        }

        return $stage;
    }

    public function delete(int $id, ?int $actorId = null): void
    {
        $stage = $this->findById($id);
        $pipelineId = $stage->getPipelineId();

        if ($this->stages->countByPipeline($pipelineId) <= 1) {
            throw DealConflictException::cannotDeleteLastStage($pipelineId);
        }
        if ($this->deals->countByStage($id) > 0) {
            throw DealConflictException::stageInUse($id);
        }

        $this->database->transaction(function () use ($stage): void {
            $this->clearInvalidAutomationStages($stage, true);
            $this->stages->delete($stage);
        });

        $this->auditService->log(self::ENTITY_TYPE, (string) $id, AuditAction::Delete, $actorId);
    }

    public function reorder(int $pipelineId, array $stageIds, ?int $actorId = null): array
    {
        $stages = $this->stages->findByPipeline($pipelineId);
        $existingIds = [];
        foreach ($stages as $stage) {
            $existingIds[] = (int) $stage->getId();
        }

        $requested = array_values(array_unique($stageIds));
        sort($existingIds);
        sort($requested);

        if ($existingIds !== $requested) {
            throw DealValidationException::invalid('Reorder must contain every stage of the pipeline exactly once.');
        }

        $this->database->transaction(function () use ($stages, $stageIds): void {
            $byId = [];
            foreach ($stages as $stage) {
                $byId[(int) $stage->getId()] = $stage;
            }

            foreach ($stageIds as $sortOrder => $stageId) {
                $stage = $byId[$stageId];
                $stage->changeSortOrder($sortOrder);
                $this->stages->save($stage);
            }
        });

        $this->auditService->log(
            self::ENTITY_TYPE,
            (string) $pipelineId,
            AuditAction::Update,
            $actorId,
            ['action' => 'deal_stage.reorder', 'stageIds' => $stageIds],
        );

        return $this->stages->findByPipeline($pipelineId);
    }

    private function color(mixed $color): string
    {
        if (!is_string($color) || preg_match('/^#[0-9A-Fa-f]{6}$/', $color) !== 1) {
            throw DealValidationException::invalidColor((string) $color);
        }

        return $color;
    }

    private function group(mixed $group): DealStageGroup
    {
        if ($group instanceof DealStageGroup) {
            return $group;
        }

        if (is_string($group)) {
            $parsed = DealStageGroup::tryFrom($group);
            if ($parsed !== null) {
                return $parsed;
            }
        }

        throw DealValidationException::invalid('Deal stage group must be one of: ' . implode(', ', DealStageGroup::values()));
    }

    private function clearInvalidAutomationStages(DealStage $stage, bool $force = false): void
    {
        $stageId = $stage->getId();
        if ($stageId === null) {
            return;
        }

        $group = $stage->getGroup();
        foreach ($this->pipelines->findAll() as $pipeline) {
            if ($pipeline->getId() !== $stage->getPipelineId()) {
                continue;
            }

            $wonInvalid = $pipeline->getAutoWonStageId() === $stageId
                && ($force || $group !== DealStageGroup::Won);
            $lostInvalid = $pipeline->getAutoLostStageId() === $stageId
                && ($force || $group !== DealStageGroup::Lost);

            if ($wonInvalid) {
                $pipeline->changeAutoWonStage(null);
            }
            if ($lostInvalid) {
                $pipeline->changeAutoLostStage(null);
            }
            if ($wonInvalid || $lostInvalid) {
                $this->pipelines->save($pipeline);
            }
        }
    }

    private function applyStageStatus(Deal $deal, DealStage $stage): void
    {
        $status = $stage->getGroup()->toDealStatus();
        $deal->changeStatus($status);

        if ($status->isClosed()) {
            if ($deal->getClosedAt() === null) {
                $deal->changeClosedAt(new DateTimeImmutable());
            }
        } elseif ($deal->getClosedAt() !== null) {
            $deal->changeClosedAt(null);
        }
    }

    private function statusEventName(DealStatus $status, DealStatus $previousStatus): ?string
    {
        if ($status === DealStatus::Won) {
            return DealEvent::WON;
        }
        if ($status === DealStatus::Lost) {
            return DealEvent::LOST;
        }
        if ($previousStatus->isClosed()) {
            return DealEvent::REOPENED;
        }

        return null;
    }

    private function dispatchStatusEvent(string $name, Deal $deal, DealStatus $previousStatus): void
    {
        $this->eventDispatcher->dispatch(new BusinessEvent(
            $name,
            [
                'dealId' => $deal->getId(),
                'title' => $deal->getTitle(),
                'pipelineId' => $deal->getPipelineId(),
                'stageId' => $deal->getStageId(),
                'status' => $deal->getStatus()->value,
                'amount' => $deal->getAmount(),
                'currency' => $deal->getCurrency(),
                'reason' => 'manual',
                'previousStatus' => $previousStatus->value,
            ],
            sprintf('deal:%s:%s:%s', (string) $deal->getId(), $name, $deal->getUpdatedAt()?->format('YmdHis') ?? 'new'),
        ));
    }

    /**
     * @return array<string, mixed>
     */
    private function snapshot(DealStage $stage): array
    {
        return [
            'name' => $stage->getName(),
            'sortOrder' => $stage->getSortOrder(),
            'color' => $stage->getColor(),
            'group' => $stage->getGroup()->value,
        ];
    }
}

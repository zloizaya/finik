<?php

declare(strict_types=1);

namespace App\Module\Deal\Application\Service;

use App\Module\Audit\Domain\Enum\AuditAction;
use App\Module\Audit\Domain\Service\AuditServiceInterface;
use App\Module\Deal\Domain\Entity\Deal;
use App\Module\Deal\Domain\Exception\DealNotFoundException;
use App\Module\Deal\Domain\Exception\DealValidationException;
use App\Module\Deal\Domain\Repository\DealTagRepositoryInterface;
use App\Module\Deal\Domain\Service\DealBulkServiceInterface;
use App\Module\Deal\Domain\Service\DealServiceInterface;
use Throwable;

use function array_diff;
use function array_key_exists;
use function array_unique;
use function array_values;
use function count;
use function in_array;
use function is_array;
use function is_int;
use function sort;

final class DealBulkService implements DealBulkServiceInterface
{
    private const MAX_IDS = 200;
    private const ACTIONS = [
        'move_stage',
        'move_pipeline',
        'assign',
        'change_type',
        'add_tags',
        'remove_tags',
        'delete',
        'restore',
    ];

    public function __construct(
        private readonly DealServiceInterface $deals,
        private readonly DealTagRepositoryInterface $tags,
        private readonly AuditServiceInterface $auditService,
    ) {
    }

    public function execute(
        string $action,
        array $ids,
        array $payload = [],
        ?int $actorId = null,
    ): array {
        if (!in_array($action, self::ACTIONS, true)) {
            throw DealValidationException::invalid("Unknown deal bulk action \"{$action}\".");
        }

        $ids = array_values(array_unique($ids));
        if ($ids === []) {
            throw DealValidationException::invalid('Deal bulk ids must not be empty.');
        }
        if (count($ids) > self::MAX_IDS) {
            throw DealValidationException::invalid('Deal bulk supports at most ' . self::MAX_IDS . ' ids.');
        }
        foreach ($ids as $id) {
            if ($id < 1) {
                throw DealValidationException::invalid('Deal id must be a positive integer.');
            }
        }

        $stageId = null;
        $fromStageId = null;
        $pipelineId = null;
        $targetStageId = null;

        if ($action === 'move_stage') {
            $stageId = $this->requiredId($payload, 'stageId');
            $fromStageId = $this->optionalId($payload, 'fromStageId');
        } elseif ($action === 'move_pipeline') {
            $pipelineId = $this->requiredId($payload, 'pipelineId');
            $targetStageId = $this->optionalId($payload, 'stageId');
        } elseif ($action === 'assign' && !array_key_exists('responsibleId', $payload)) {
            throw DealValidationException::invalid('Bulk assign requires responsibleId.');
        } elseif ($action === 'change_type' && !array_key_exists('typeId', $payload)) {
            throw DealValidationException::invalid('Bulk change_type requires typeId.');
        }

        $tagIds = [];
        if ($action === 'add_tags' || $action === 'remove_tags') {
            $tagIds = $this->tagIds($payload['tagIds'] ?? []);
            if ($tagIds === []) {
                throw DealValidationException::invalid('Bulk tag action requires at least one tagId.');
            }
        }

        $applied = 0;
        $skipped = 0;
        $errors = [];
        $updated = [];

        foreach ($ids as $id) {
            try {
                $result = $this->applyOne(
                    $action,
                    $id,
                    $payload,
                    $stageId,
                    $fromStageId,
                    $pipelineId,
                    $targetStageId,
                    $tagIds,
                    $actorId,
                );

                if ($result === null) {
                    $skipped++;
                    continue;
                }

                $applied++;
                $updated[] = $result;
            } catch (DealNotFoundException) {
                $skipped++;
            } catch (Throwable $exception) {
                $errors[] = ['id' => $id, 'message' => $exception->getMessage()];
            }
        }

        $this->auditService->log(
            'deal',
            'bulk',
            AuditAction::Update,
            $actorId,
            [
                'action' => 'deal.bulk',
                'bulkAction' => $action,
                'applied' => $applied,
                'skipped' => $skipped,
                'errors' => count($errors),
            ],
        );

        return [
            'applied' => $applied,
            'skipped' => $skipped,
            'errors' => $errors,
            'updated' => $updated,
        ];
    }

    /**
     * @param array<string, mixed> $payload
     * @param list<int> $tagIds
     */
    private function applyOne(
        string $action,
        int $id,
        array $payload,
        ?int $stageId,
        ?int $fromStageId,
        ?int $pipelineId,
        ?int $targetStageId,
        array $tagIds,
        ?int $actorId,
    ): ?Deal {
        if ($action === 'restore') {
            return $this->deals->restore($id, $actorId);
        }

        $deal = $this->deals->findById($id);

        if ($fromStageId !== null && $deal->getStageId() !== $fromStageId) {
            return null;
        }

        return match ($action) {
            'move_stage' => $deal->getStageId() === $stageId
                ? null
                : $this->deals->moveToStage($id, (int) $stageId, 'manual', $actorId),
            'move_pipeline' => $deal->getPipelineId() === $pipelineId
                && ($targetStageId === null || $deal->getStageId() === $targetStageId)
                ? null
                : $this->deals->moveToPipeline($id, (int) $pipelineId, $targetStageId, $actorId),
            'assign' => $this->assign($deal, $payload, $actorId),
            'change_type' => $this->changeType($deal, $payload, $actorId),
            'add_tags' => $this->changeTags($deal, $tagIds, true, $actorId),
            'remove_tags' => $this->changeTags($deal, $tagIds, false, $actorId),
            'delete' => $this->delete($deal, $actorId),
            default => null,
        };
    }

    /**
     * @param array<string, mixed> $payload
     */
    private function assign(Deal $deal, array $payload, ?int $actorId): ?Deal
    {
        $responsibleId = $this->nullableId($payload['responsibleId']);
        if ($deal->getResponsibleId() === $responsibleId) {
            return null;
        }

        return $this->deals->update($this->requiredDealId($deal), ['responsibleId' => $responsibleId], $actorId);
    }

    /**
     * @param array<string, mixed> $payload
     */
    private function changeType(Deal $deal, array $payload, ?int $actorId): ?Deal
    {
        $typeId = $this->nullableId($payload['typeId']);
        if ($deal->getTypeId() === $typeId) {
            return null;
        }

        return $this->deals->update($this->requiredDealId($deal), ['typeId' => $typeId], $actorId);
    }

    /**
     * @param list<int> $tagIds
     */
    private function changeTags(Deal $deal, array $tagIds, bool $add, ?int $actorId): ?Deal
    {
        $dealId = $this->requiredDealId($deal);
        $current = $this->tags->findTagIdsByDeal($dealId);

        $next = $add
            ? array_values(array_unique([...$current, ...$tagIds]))
            : array_values(array_diff($current, $tagIds));

        sort($current);
        sort($next);
        if ($current === $next) {
            return null;
        }

        return $this->deals->update($dealId, ['tags' => $next], $actorId);
    }

    private function delete(Deal $deal, ?int $actorId): Deal
    {
        $dealId = $this->requiredDealId($deal);
        $this->deals->delete($dealId, $actorId);

        return $deal;
    }

    private function requiredDealId(Deal $deal): int
    {
        return $deal->getId() ?? throw DealValidationException::invalid('Deal must be persisted.');
    }

    /**
     * @param array<string, mixed> $payload
     */
    private function requiredId(array $payload, string $key): int
    {
        $id = $this->optionalId($payload, $key);
        if ($id === null) {
            throw DealValidationException::invalid("Bulk action requires {$key}.");
        }

        return $id;
    }

    /**
     * @param array<string, mixed> $payload
     */
    private function optionalId(array $payload, string $key): ?int
    {
        if (!array_key_exists($key, $payload) || $payload[$key] === null || $payload[$key] === '') {
            return null;
        }

        return $this->nullableId($payload[$key]);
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

    /**
     * @return list<int>
     */
    private function tagIds(mixed $value): array
    {
        if (!is_array($value)) {
            throw DealValidationException::invalid('Bulk tagIds must be an array.');
        }

        $ids = [];
        foreach ($value as $tagId) {
            if (!is_int($tagId) || $tagId < 1) {
                throw DealValidationException::invalid('Deal tag id must be a positive integer.');
            }
            $ids[] = $tagId;
        }

        /** @var list<int> $unique */
        $unique = array_values(array_unique($ids));

        return $unique;
    }
}

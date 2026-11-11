<?php

declare(strict_types=1);

namespace App\Tests\Unit\Accounting\Support;

use App\Module\Audit\Domain\Entity\AuditLog;
use App\Module\Audit\Domain\Enum\AuditAction;
use App\Module\Audit\Domain\Service\AuditServiceInterface;
use App\Shared\Api\Pagination\PaginatedResult;
use App\Shared\Api\Pagination\PaginationParams;

use function array_key_exists;

final class RecordingAuditService implements AuditServiceInterface
{
    /** @var list<array{entityType: string, entityId: string, action: AuditAction, actorId: int|null, changes: array<string, mixed>}> */
    public array $logs = [];

    public function log(
        string $entityType,
        string $entityId,
        AuditAction $action,
        ?int $userId = null,
        array $changes = [],
    ): void {
        $this->logs[] = [
            'entityType' => $entityType,
            'entityId' => $entityId,
            'action' => $action,
            'actorId' => $userId,
            'changes' => $changes,
        ];
    }

    public function historyList(array $filters = []): array
    {
        return [];
    }

    public function historyPage(PaginationParams $params, array $filters = []): PaginatedResult
    {
        return PaginatedResult::empty($params->page, $params->perPage);
    }

    public function history(string $entityType, string $entityId): array
    {
        return [];
    }

    public function findById(int $id): ?AuditLog
    {
        return null;
    }

    public function diff(array $before, array $after): array
    {
        $diff = [];
        foreach ($before as $field => $oldValue) {
            if (!array_key_exists($field, $after)) {
                continue;
            }

            $newValue = $after[$field];
            if ($newValue !== $oldValue) {
                $diff[$field] = ['old' => $oldValue, 'new' => $newValue];
            }
        }

        return $diff;
    }
}

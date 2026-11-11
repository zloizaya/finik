<?php

declare(strict_types=1);

namespace App\Module\Deal\Domain\Service;

use App\Module\Deal\Domain\Entity\Deal;

interface DealBulkServiceInterface
{
    /**
     * Частичное применение массовой операции (до 200 сделок).
     *
     * Действия: `move_stage`, `move_pipeline`, `assign`, `change_type`,
     * `add_tags`, `remove_tags`, `delete`, `restore`.
     *
     * @param list<int> $ids
     * @param array<string, mixed> $payload
     *
     * @return array{
     *     applied: int,
     *     skipped: int,
     *     errors: list<array{id: int, message: string}>,
     *     updated: list<Deal>
     * }
     */
    public function execute(
        string $action,
        array $ids,
        array $payload = [],
        ?int $actorId = null,
    ): array;
}

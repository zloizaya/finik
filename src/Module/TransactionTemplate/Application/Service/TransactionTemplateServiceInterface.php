<?php

declare(strict_types=1);

namespace App\Module\TransactionTemplate\Application\Service;

use App\Module\Transaction\Domain\Entity\Transaction;
use App\Module\TransactionTemplate\Domain\Entity\TransactionTemplate;
use App\Shared\Api\Pagination\PaginatedResult;
use App\Shared\Api\Pagination\PaginationParams;

interface TransactionTemplateServiceInterface
{
    public function create(array $data, int $actorId): TransactionTemplate;

    public function update(int $id, array $data, int $actorId): TransactionTemplate;

    public function delete(int $id, int $actorId): void;

    public function findById(int $id, int $actorId): TransactionTemplate;

    /**
     * @return PaginatedResult<TransactionTemplate>
     */
    public function findPage(
        PaginationParams $params,
        int $actorId,
        ?string $type = null,
        ?string $search = null,
        ?int $walletId = null,
        ?string $access = null,
        ?string $sort = null,
        ?string $order = null,
    ): PaginatedResult;

    public function apply(int $id, array $overrides, int $actorId): Transaction;
}

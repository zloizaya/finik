<?php

declare(strict_types=1);

namespace App\Module\TransactionTemplate\Domain\Repository;

use App\Module\TransactionTemplate\Domain\Entity\TransactionTemplate;
use App\Shared\Api\Pagination\PaginatedResult;
use App\Shared\Api\Pagination\PaginationParams;

interface TransactionTemplateRepositoryInterface
{
    public function findById(int $id): ?TransactionTemplate;

    public function findWithDeleted(int $id): ?TransactionTemplate;

    /**
     * @return list<TransactionTemplate>
     */
    public function findAllForUser(int $userId, ?array $legalEntityIds): array;

    /**
     * @return PaginatedResult<TransactionTemplate>
     */
    public function findPage(
        PaginationParams $params,
        ?string $type = null,
        ?string $search = null,
        bool $activeOnly = true,
    ): PaginatedResult;

    public function findByNameForUser(string $name, int $createdBy, ?int $legalEntityId): ?TransactionTemplate;

    public function save(TransactionTemplate $template): void;

    public function delete(TransactionTemplate $template): void;
}

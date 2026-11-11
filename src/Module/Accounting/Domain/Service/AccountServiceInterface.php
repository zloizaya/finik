<?php

declare(strict_types=1);

namespace App\Module\Accounting\Domain\Service;

use App\Module\Accounting\Domain\Entity\Account;

interface AccountServiceInterface
{
    /**
     * @return list<Account>
     */
    public function findAll(bool $onlyActive = false): array;

    public function findById(int $id): Account;

    public function findByCode(string $code): Account;

    /**
     * @param array{
     *     code: string,
     *     name: string,
     *     accountType: \App\Module\Accounting\Domain\Enum\AccountType|string,
     *     parentId?: int|null,
     *     isActive?: bool
     * } $data
     */
    public function create(array $data, ?int $actorId = null): Account;

    /**
     * @param array{
     *     code?: string,
     *     name?: string,
     *     accountType?: \App\Module\Accounting\Domain\Enum\AccountType|string,
     *     parentId?: int|null,
     *     isActive?: bool
     * } $data
     */
    public function update(int $id, array $data, ?int $actorId = null): Account;

    public function delete(int $id, ?int $actorId = null): void;
}

<?php

declare(strict_types=1);

/*
 * Finik — система управленческого финансового учёта
 * Copyright (C) 2026 zloizaya (Sergey Demin) <imperka24@yandex.ru>
 *
 * This program is free software: you can redistribute it and/or modify
 * it under the terms of the GNU Affero General Public License as published
 * by the Free Software Foundation, either version 3 of the License, or
 * (at your option) any later version.
 *
 * This program is distributed in the hope that it will be useful,
 * but WITHOUT ANY WARRANTY; without even the implied warranty of
 * MERCHANTABILITY or FITNESS FOR A PARTICULAR PURPOSE. See the
 * GNU Affero General Public License for more details.
 *
 * You should have received a copy of the GNU Affero General Public License
 * along with this program. If not, see <https://www.gnu.org/licenses/>.
 */

namespace App\Module\Wallet\Infrastructure\Repository;

use App\Module\Wallet\Domain\Entity\Wallet;
use App\Module\Wallet\Domain\Repository\WalletRepositoryInterface;
use App\Shared\Api\Pagination\PaginatedResult;
use App\Shared\Api\Pagination\PaginationParams;
use App\Shared\Infrastructure\Repository\AbstractCycleRepository;
use Cycle\ORM\Select;

final class CycleWalletRepository extends AbstractCycleRepository implements WalletRepositoryInterface
{
    protected function entityClass(): string
    {
        return Wallet::class;
    }

    public function findById(int $id): ?Wallet
    {
        $wallet = $this->repository()
            ->select()
            ->where('id', $id)
            ->andWhere('deleted_at', null)
            ->fetchOne();

        return $wallet instanceof Wallet ? $wallet : null;
    }

    public function findAll(bool $includeDeleted = false): array
    {
        $select = $this->repository()->select()->orderBy('id', 'ASC');

        if (!$includeDeleted) {
            $select->where('deleted_at', null);
        }

        /** @var list<Wallet> $wallets */
        $wallets = iterator_to_array($select, false);

        return $wallets;
    }

    public function findPage(
        PaginationParams $params,
        bool $includeDeleted = false,
        ?array $allowedIds = null,
        ?array $legalEntityFilter = null,
    ): PaginatedResult {
        if (($allowedIds !== null && $allowedIds === []) || ($legalEntityFilter !== null && $legalEntityFilter === [])) {
            /** @var PaginatedResult<Wallet> $empty */
            $empty = PaginatedResult::empty($params->page, $params->perPage);

            return $empty;
        }

        /** @var Select<Wallet> $select */
        $select = $this->repository()->select();

        if (!$includeDeleted) {
            $select->where('deleted_at', null);
        }

        if ($allowedIds !== null) {
            $select->where('id', 'IN', $allowedIds);
        }

        if ($legalEntityFilter !== null) {
            $select->where('legal_entity_id', 'IN', $legalEntityFilter);
        }

        return $this->paginate($select, ['id' => 'ASC'], $params);
    }

    public function findActive(): array
    {
        /** @var list<Wallet> $wallets */
        $wallets = iterator_to_array(
            $this->repository()->findAll(['isActive' => true, 'deleted_at' => null], ['id' => 'ASC']),
            false,
        );

        return $wallets;
    }

    public function findWithDeleted(int $id): ?Wallet
    {
        $wallet = $this->repository()->findByPK($id);

        return $wallet instanceof Wallet ? $wallet : null;
    }

    public function save(Wallet $wallet): void
    {
        $this->persist($wallet);
    }

    public function delete(Wallet $wallet): void
    {
        $wallet->markDeleted();
        $this->persist($wallet);
    }

    public function restore(Wallet $wallet): void
    {
        $wallet->restore();
        $this->persist($wallet);
    }
}
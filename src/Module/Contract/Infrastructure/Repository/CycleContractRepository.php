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

namespace App\Module\Contract\Infrastructure\Repository;

use App\Module\Contract\Domain\Entity\Contract;
use App\Module\Contract\Domain\Repository\ContractRepositoryInterface;
use App\Shared\Infrastructure\Repository\AbstractCycleRepository;
use Cycle\ORM\Select\QueryBuilder;
use DateTimeImmutable;

use function iterator_to_array;

final class CycleContractRepository extends AbstractCycleRepository implements ContractRepositoryInterface
{
    protected function entityClass(): string
    {
        return Contract::class;
    }

    public function findById(int $id): ?Contract
    {
        $contract = $this->repository()->findByPK($id);

        return $contract instanceof Contract ? $contract : null;
    }

    public function findByCounterparty(int $counterpartyId): array
    {
        /** @var list<Contract> $contracts */
        $contracts = iterator_to_array(
            $this->repository()->findAll(['counterparty_id' => $counterpartyId], ['id' => 'ASC']),
            false,
        );

        return $contracts;
    }

    public function findActive(?DateTimeImmutable $asOf = null): array
    {
        $asOf = $asOf ?? new DateTimeImmutable('today');

        /** @var list<Contract> $contracts */
        $contracts = $this->repository()
            ->select()
            ->where('status', 'in', ['active', 'expired'])
            ->andWhere('valid_from', '<=', $asOf)
            ->andWhere(
                static fn(QueryBuilder $q): QueryBuilder => $q->where('valid_to', '>=', $asOf)->orWhere('valid_to', null),
            )
            ->orderBy('id', 'ASC')
            ->fetchAll();

        return $contracts;
    }

    public function findExpiring(int $days): array
    {
        $from = new DateTimeImmutable('today');
        $to = $from->modify("+{$days} days");

        /** @var list<Contract> $contracts */
        $contracts = $this->repository()
            ->select()
            ->where('status', 'active')
            ->andWhere('valid_to', '>=', $from)
            ->andWhere('valid_to', '<=', $to)
            ->orderBy('valid_to', 'ASC')
            ->fetchAll();

        return $contracts;
    }

    public function findAll(?int $counterpartyId = null, ?string $status = null, ?int $expiringDays = null): array
    {
        $select = $this->repository()->select();

        if ($counterpartyId !== null) {
            $select->where('counterparty_id', $counterpartyId);
        }

        if ($status !== null) {
            $select->where('status', $status);
        }

        if ($expiringDays !== null) {
            $from = new DateTimeImmutable('today');
            $to = $from->modify("+{$expiringDays} days");
            $select->where('status', 'active')
                ->andWhere('valid_to', '>=', $from)
                ->andWhere('valid_to', '<=', $to);
        }

        $select->orderBy('id', 'ASC');

        /** @var list<Contract> $contracts */
        $contracts = iterator_to_array($select, false);

        return $contracts;
    }

    public function existsNumber(int $counterpartyId, string $number, ?int $exceptId = null): bool
    {
        $select = $this->repository()->select()
            ->where('counterparty_id', $counterpartyId)
            ->andWhere('number', $number);

        if ($exceptId !== null) {
            $select->andWhere('id', '!=', $exceptId);
        }

        return $select->count() > 0;
    }

    public function save(Contract $contract): void
    {
        $this->persist($contract);
    }

    public function delete(Contract $contract): void
    {
        $this->deleteEntity($contract);
    }
}
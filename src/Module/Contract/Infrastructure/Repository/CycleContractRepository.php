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
use App\Shared\Api\Pagination\PaginatedResult;
use App\Shared\Api\Pagination\PaginationParams;
use App\Shared\Infrastructure\Repository\AbstractCycleRepository;
use Cycle\ORM\Select;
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
        $contract = $this->repository()
            ->select()
            ->where('id', $id)
            ->andWhere('deleted_at', null)
            ->fetchOne();

        return $contract instanceof Contract ? $contract : null;
    }

    public function findWithDeleted(int $id): ?Contract
    {
        $contract = $this->repository()->findByPK($id);

        return $contract instanceof Contract ? $contract : null;
    }

    public function findByCounterparty(int $counterpartyId): array
    {
        /** @var list<Contract> $contracts */
        $contracts = iterator_to_array(
            $this->repository()
                ->select()
                ->where('counterparty_id', $counterpartyId)
                ->andWhere('deleted_at', null)
                ->orderBy('id', 'ASC')
                ->fetchAll(),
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
            ->where('deleted_at', null)
            ->andWhere('status', 'in', ['active', 'expired'])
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
            ->where('deleted_at', null)
            ->andWhere('status', 'active')
            ->andWhere('valid_to', '>=', $from)
            ->andWhere('valid_to', '<=', $to)
            ->orderBy('valid_to', 'ASC')
            ->fetchAll();

        return $contracts;
    }

    public function findAll(?int $counterpartyId = null, ?string $status = null, ?int $expiringDays = null, bool $includeDeleted = false, ?int $departmentId = null): array
    {
        $select = $this->criteriaSelect($counterpartyId, $status, $expiringDays, $includeDeleted, null, null, $departmentId);

        $select->orderBy('id', 'ASC');

        /** @var list<Contract> $contracts */
        $contracts = iterator_to_array($select->fetchAll(), false);

        return $contracts;
    }

    public function findPage(
        PaginationParams $params,
        ?int $counterpartyId = null,
        ?string $status = null,
        ?int $expiringDays = null,
        bool $includeDeleted = false,
        ?array $legalEntityFilter = null,
        ?array $allowedProjectIds = null,
        ?int $departmentId = null,
    ): PaginatedResult {
        if (($allowedProjectIds !== null && $allowedProjectIds === [])
            || ($legalEntityFilter !== null && $legalEntityFilter === [])) {
            /** @var PaginatedResult<Contract> $empty */
            $empty = PaginatedResult::empty($params->page, $params->perPage);

            return $empty;
        }

        return $this->paginate(
            $this->criteriaSelect($counterpartyId, $status, $expiringDays, $includeDeleted, $legalEntityFilter, $allowedProjectIds, $departmentId),
            ['id' => 'ASC'],
            $params,
        );
    }

    /**
     * @return Select<Contract>
     */
    private function criteriaSelect(
        ?int $counterpartyId,
        ?string $status,
        ?int $expiringDays,
        bool $includeDeleted,
        ?array $legalEntityFilter = null,
        ?array $allowedProjectIds = null,
        ?int $departmentId = null,
    ): Select {
        /** @var Select<Contract> $select */
        $select = $includeDeleted
            ? $this->repository()->select()
            : $this->repository()->select()->where('deleted_at', null);

        if ($counterpartyId !== null) {
            $select->andWhere('counterparty_id', $counterpartyId);
        }

        if ($status !== null) {
            $select->andWhere('status', $status);
        }

        if ($legalEntityFilter !== null) {
            $select->andWhere('legal_entity_id', 'IN', $legalEntityFilter);
        }

        if ($departmentId !== null) {
            $select->andWhere('department_id', $departmentId);
        }

        if ($allowedProjectIds !== null) {
            $select->andWhere(static function (QueryBuilder $q) use ($allowedProjectIds): void {
                $q->where('project_id', null)->orWhere('project_id', 'IN', $allowedProjectIds);
            });
        }

        if ($expiringDays !== null) {
            $from = new DateTimeImmutable('today');
            $to = $from->modify("+{$expiringDays} days");
            $select->where('status', 'active')
                ->andWhere('valid_to', '>=', $from)
                ->andWhere('valid_to', '<=', $to);
        }

        return $select;
    }

    public function existsNumber(
        ?int $counterpartyId,
        ?int $contactId,
        string $number,
        ?int $exceptId = null,
    ): bool {
        $select = $this->repository()->select()
            ->where('deleted_at', null)
            ->andWhere('number', $number);

        if ($counterpartyId !== null) {
            $select->andWhere('counterparty_id', $counterpartyId);
        } else {
            $select->andWhere('counterparty_id', null)->andWhere('contact_id', $contactId);
        }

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
        $contract->markDeleted();
        $this->persist($contract);
    }

    public function restore(Contract $contract): void
    {
        $contract->restore();
        $this->persist($contract);
    }
}
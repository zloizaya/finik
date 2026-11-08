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

namespace App\Module\PaymentRequest\Infrastructure\Repository;

use App\Module\PaymentRequest\Domain\Entity\PaymentRequest;
use App\Module\PaymentRequest\Domain\Enum\PaymentRequestStatus;
use App\Module\PaymentRequest\Domain\Repository\PaymentRequestRepositoryInterface;
use App\Shared\Api\Pagination\PaginatedResult;
use App\Shared\Api\Pagination\PaginationParams;
use App\Shared\Infrastructure\Repository\AbstractCycleRepository;
use Cycle\Database\DatabaseInterface;
use Cycle\ORM\EntityManagerInterface;
use Cycle\ORM\ORMInterface;
use Cycle\ORM\Select;
use DateTimeImmutable;

use function iterator_to_array;

final class CyclePaymentRequestRepository extends AbstractCycleRepository implements PaymentRequestRepositoryInterface
{
    public function __construct(
        ORMInterface $orm,
        EntityManagerInterface $entityManager,
        private readonly DatabaseInterface $database,
    ) {
        parent::__construct($orm, $entityManager);
    }

    protected function entityClass(): string
    {
        return PaymentRequest::class;
    }

    public function findById(int $id): ?PaymentRequest
    {
        $request = $this->repository()->select()->where('id', $id)->fetchOne();

        return $request instanceof PaymentRequest ? $request : null;
    }

    public function findPage(
        PaginationParams $params,
        ?string $status = null,
        ?int $projectId = null,
        ?array $allowedIds = null,
    ): PaginatedResult {
        if ($allowedIds !== null && $allowedIds === []) {
            /** @var PaginatedResult<PaymentRequest> $empty */
            $empty = PaginatedResult::empty($params->page, $params->perPage);

            return $empty;
        }

        /** @var Select<PaymentRequest> $select */
        $select = $this->repository()->select();

        if ($status !== null) {
            $select->andWhere('status', $status);
        }
        if ($projectId !== null) {
            $select->andWhere('project_id', $projectId);
        }
        if ($allowedIds !== null) {
            $select->andWhere('project_id', 'IN', $allowedIds);
        }

        return $this->paginate($select, ['id' => 'DESC'], $params);
    }

    public function findByProject(int $projectId): array
    {
        /** @var list<PaymentRequest> $requests */
        $requests = iterator_to_array(
            $this->repository()
                ->select()
                ->where('project_id', $projectId)
                ->orderBy('id', 'ASC')
                ->fetchAll(),
            false,
        );

        return $requests;
    }

    public function findByCounterparty(int $counterpartyId): array
    {
        /** @var list<PaymentRequest> $requests */
        $requests = iterator_to_array(
            $this->repository()
                ->select()
                ->where('counterparty_id', $counterpartyId)
                ->orderBy('id', 'ASC')
                ->fetchAll(),
            false,
        );

        return $requests;
    }

    public function countByNumberPrefix(string $prefix): int
    {
        /** @var array<string, int|string> $row */
        $row = $this->database->query(
            'SELECT COUNT(*)::int AS total FROM payment_requests WHERE number LIKE :prefix',
            ['prefix' => $prefix . '%'],
        )->fetch();

        return (int) $row['total'];
    }

    public function sumCommitted(int $budgetId, ?int $projectId, DateTimeImmutable $asOf, int $excludeId = 0): int
    {
        $sql = 'SELECT COALESCE(SUM(pr.amount), 0)::bigint AS total FROM payment_requests pr '
            . "WHERE pr.status = 'approved' AND pr.due_date <= :asOf";
        $params = ['asOf' => $asOf->format('Y-m-d 23:59:59'), 'budgetId' => $budgetId];

        $sql .= ' AND (pr.budget_id = :budgetId';
        if ($projectId !== null) {
            $sql .= ' OR (pr.budget_id IS NULL AND pr.project_id = :projectId)';
            $params['projectId'] = $projectId;
        }
        $sql .= ')';

        if ($excludeId > 0) {
            $sql .= ' AND pr.id <> :excludeId';
            $params['excludeId'] = $excludeId;
        }

        /** @var array<string, int|string> $row */
        $row = $this->database->query($sql, $params)->fetch();

        return (int) $row['total'];
    }

    public function findApprovedUnpaidUpTo(DateTimeImmutable $to, ?int $walletId = null): array
    {
        /** @var Select<PaymentRequest> $select */
        $select = $this->repository()
            ->select()
            ->where('status', PaymentRequestStatus::APPROVED->value)
            ->andWhere('paid_at', null)
            ->andWhere('due_date', '<=', $to)
            ->orderBy('id', 'ASC');

        if ($walletId !== null) {
            $select->andWhere('wallet_id', $walletId);
        }

        /** @var list<PaymentRequest> $requests */
        $requests = iterator_to_array($select->fetchAll(), false);

        return $requests;
    }

    public function save(PaymentRequest $paymentRequest): void
    {
        $this->persist($paymentRequest);
    }

    public function delete(PaymentRequest $paymentRequest): void
    {
        $this->deleteEntity($paymentRequest);
    }
}
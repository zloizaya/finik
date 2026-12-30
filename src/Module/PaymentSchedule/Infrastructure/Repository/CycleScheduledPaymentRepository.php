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

namespace App\Module\PaymentSchedule\Infrastructure\Repository;

use App\Module\PaymentSchedule\Domain\Entity\ScheduledPayment;
use App\Module\PaymentSchedule\Domain\Repository\ScheduledPaymentRepositoryInterface;
use App\Shared\Infrastructure\Repository\AbstractCycleRepository;
use Cycle\ORM\Select;
use Cycle\ORM\Select\QueryBuilder;
use DateTimeImmutable;

final class CycleScheduledPaymentRepository extends AbstractCycleRepository implements ScheduledPaymentRepositoryInterface
{
    protected function entityClass(): string
    {
        return ScheduledPayment::class;
    }

    public function findById(int $id): ?ScheduledPayment
    {
        $payment = $this->repository()->findByPK($id);

        return $payment instanceof ScheduledPayment ? $payment : null;
    }

    public function findByIdForUpdate(int $id): ?ScheduledPayment
    {
        /** @var ScheduledPayment|null $payment */
        $payment = $this->repository()
            ->select()
            ->where('id', $id)
            ->forUpdate()
            ->fetchOne();

        return $payment;
    }

    public function findAll(
        ?int $walletId = null,
        ?string $direction = null,
        ?string $status = null,
        ?DateTimeImmutable $from = null,
        ?DateTimeImmutable $to = null,
        ?array $allowedProjectIds = null,
        ?int $departmentId = null,
    ): array {
        $select = $this->repository()->select()->orderBy('id', 'ASC');

        if ($walletId !== null) {
            $select->andWhere('wallet_id', $walletId);
        }
        if ($direction !== null) {
            $select->andWhere('direction', $direction);
        }
        if ($status !== null) {
            $select->andWhere('status', $status);
        }
        if ($from !== null) {
            $select->andWhere('due_date', '>=', $from);
        }
        if ($to !== null) {
            $select->andWhere('due_date', '<=', $to);
        }
        if ($allowedProjectIds !== null) {
            $select->andWhere(static function (QueryBuilder $q) use ($allowedProjectIds): void {
                $q->where('project_id', null)->orWhere('project_id', 'IN', $allowedProjectIds);
            });
        }
        if ($departmentId !== null) {
            $select->andWhere('department_id', $departmentId);
        }

        /** @var list<ScheduledPayment> $payments */
        $payments = $select->fetchAll();

        return $payments;
    }

    public function findForForecast(
        DateTimeImmutable $from,
        DateTimeImmutable $to,
        ?int $walletId = null,
        ?int $projectId = null,
    ): array {
        /** @var Select<ScheduledPayment> $select */
        $select = $this->repository()
            ->select()
            ->where('due_date', '>=', $from)
            ->andWhere('due_date', '<=', $to)
            ->andWhere('status', 'not in', ['paid', 'cancelled'])
            ->orderBy('id', 'ASC');

        if ($walletId !== null) {
            $select->andWhere('wallet_id', $walletId);
        }

        if ($projectId !== null) {
            $select->andWhere('project_id', $projectId);
        }

        /** @var list<ScheduledPayment> $payments */
        $payments = $select->fetchAll();

        return $payments;
    }

    public function findOpenUpTo(DateTimeImmutable $to, ?int $walletId = null): array
    {
        /** @var Select<ScheduledPayment> $select */
        $select = $this->repository()
            ->select()
            ->where('due_date', '<=', $to)
            ->andWhere('status', 'not in', ['paid', 'cancelled'])
            ->orderBy('id', 'ASC');

        if ($walletId !== null) {
            $select->andWhere('wallet_id', $walletId);
        }

        /** @var list<ScheduledPayment> $payments */
        $payments = $select->fetchAll();

        return $payments;
    }

    public function save(ScheduledPayment $payment): void
    {
        $this->persist($payment);
    }

    public function delete(ScheduledPayment $payment): void
    {
        $this->deleteEntity($payment);
    }
}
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

use App\Module\PaymentRequest\Domain\Entity\PaymentRequestApproval;
use App\Module\PaymentRequest\Domain\Repository\PaymentRequestApprovalRepositoryInterface;
use App\Shared\Infrastructure\Repository\AbstractCycleRepository;

use function iterator_to_array;

final class CyclePaymentRequestApprovalRepository extends AbstractCycleRepository implements PaymentRequestApprovalRepositoryInterface
{
    protected function entityClass(): string
    {
        return PaymentRequestApproval::class;
    }

    public function findByRequest(int $requestId): array
    {
        /** @var list<PaymentRequestApproval> $approvals */
        $approvals = iterator_to_array(
            $this->repository()
                ->select()
                ->where('request_id', $requestId)
                ->orderBy('order', 'ASC')
                ->orderBy('id', 'ASC')
                ->fetchAll(),
            false,
        );

        return $approvals;
    }

    public function save(PaymentRequestApproval $approval): void
    {
        $this->persist($approval);
    }

    public function deleteByRequest(int $requestId): void
    {
        foreach ($this->findByRequest($requestId) as $approval) {
            $this->deleteEntity($approval);
        }
    }
}
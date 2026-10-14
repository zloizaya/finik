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

namespace App\Module\PaymentExecution\Infrastructure\Repository;

use App\Module\PaymentExecution\Domain\Entity\PaymentExport;
use App\Module\PaymentExecution\Domain\Repository\PaymentExportRepositoryInterface;
use App\Shared\Api\Pagination\PaginatedResult;
use App\Shared\Api\Pagination\PaginationParams;
use App\Shared\Infrastructure\Repository\AbstractCycleRepository;
use Cycle\ORM\EntityManagerInterface;
use Cycle\ORM\ORMInterface;

use function array_values;
use function iterator_to_array;

/**
 * Cycle-реализация репозитория выгрузок «Клиент-Банк» (этап P3).
 */
final class CyclePaymentExportRepository extends AbstractCycleRepository implements PaymentExportRepositoryInterface
{
    public function __construct(ORMInterface $orm, EntityManagerInterface $entityManager)
    {
        parent::__construct($orm, $entityManager);
    }

    protected function entityClass(): string
    {
        return PaymentExport::class;
    }

    public function findById(int $id): ?PaymentExport
    {
        /** @var PaymentExport|null $export */
        $export = $this->repository()->findByPK($id);

        return $export;
    }

    public function findBySubmissionId(int $paymentSubmissionId): array
    {
        $select = $this->repository()
            ->select()
            ->where('paymentSubmissionId', $paymentSubmissionId)
            ->orderBy('id', 'ASC');

        /** @var list<PaymentExport> $exports */
        $exports = iterator_to_array($select->fetchAll(), false);

        return $exports;
    }

    public function findPage(PaginationParams $params, ?int $paymentSubmissionId = null): PaginatedResult
    {
        $select = $this->repository()->select();
        if ($paymentSubmissionId !== null) {
            $select->where('paymentSubmissionId', $paymentSubmissionId);
        }

        return $this->paginate($select, ['id' => 'DESC'], $params);
    }

    public function save(PaymentExport $export): void
    {
        $this->persist($export);
    }

    public function delete(PaymentExport $export): void
    {
        $this->deleteEntity($export);
    }
}

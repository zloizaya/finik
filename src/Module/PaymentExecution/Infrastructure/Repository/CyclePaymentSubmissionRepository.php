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

use App\Module\PaymentExecution\Domain\Entity\PaymentSubmission;
use App\Module\PaymentExecution\Domain\Repository\PaymentSubmissionRepositoryInterface;
use App\Shared\Api\Pagination\PaginatedResult;
use App\Shared\Api\Pagination\PaginationParams;
use App\Shared\Infrastructure\Repository\AbstractCycleRepository;
use Cycle\ORM\EntityManagerInterface;
use Cycle\ORM\ORMInterface;

use function array_values;
use function iterator_to_array;

/**
 * Cycle-реализация репозитория попыток передачи платежа (этап P3).
 *
 * Списки — со стабильным порядком (`created_at DESC, id DESC`): иначе после
 * обновления строка «переезжает» и кажется, что изменился не тот платёж.
 */
final class CyclePaymentSubmissionRepository extends AbstractCycleRepository implements PaymentSubmissionRepositoryInterface
{
    public function __construct(ORMInterface $orm, EntityManagerInterface $entityManager)
    {
        parent::__construct($orm, $entityManager);
    }

    protected function entityClass(): string
    {
        return PaymentSubmission::class;
    }

    public function findById(int $id): ?PaymentSubmission
    {
        /** @var PaymentSubmission|null $submission */
        $submission = $this->repository()->findByPK($id);

        return $submission;
    }

    public function findLatestByRequestId(int $paymentRequestId): ?PaymentSubmission
    {
        $select = $this->repository()
            ->select()
            ->where('paymentRequestId', $paymentRequestId)
            ->orderBy('created_at', 'DESC')
            ->orderBy('id', 'DESC')
            ->limit(1);

        /** @var PaymentSubmission|null $submission */
        $submission = $select->fetchOne();

        return $submission;
    }

    public function findActiveByRequestId(int $paymentRequestId): ?PaymentSubmission
    {
        $select = $this->repository()
            ->select()
            ->where('paymentRequestId', $paymentRequestId)
            ->orderBy('created_at', 'DESC')
            ->orderBy('id', 'DESC');

        /** @var list<PaymentSubmission> $all */
        $all = iterator_to_array($select->fetchAll(), false);

        foreach ($all as $submission) {
            if (!$submission->getStatus()->isFinal()) {
                return $submission;
            }
        }

        return null;
    }

    public function findByExternalId(string $externalId): ?PaymentSubmission
    {
        /** @var PaymentSubmission|null $submission */
        $submission = $this->repository()
            ->select()
            ->where('externalId', $externalId)
            ->orderBy('created_at', 'DESC')
            ->orderBy('id', 'DESC')
            ->limit(1)
            ->fetchOne();

        return $submission;
    }

    /**
     * @param array<string, mixed> $filters
     * @return PaginatedResult<PaymentSubmission>
     */
    public function findPage(PaginationParams $params, array $filters = []): PaginatedResult
    {
        $select = $this->repository()->select();

        if (isset($filters['paymentRequestId'])) {
            $select->where('paymentRequestId', (int) $filters['paymentRequestId']);
        }
        if (isset($filters['channel'])) {
            $select->where('channel', (string) $filters['channel']);
        }
        if (isset($filters['status'])) {
            $select->where('status', (string) $filters['status']);
        }

        /** @var PaginatedResult<PaymentSubmission> $page */
        $page = $this->paginate($select, ['created_at' => 'DESC', 'id' => 'DESC'], $params);

        return $page;
    }

    public function findPollable(int $limit): array
    {
        // Опрашиваем только не-терминальные статусы с внешним id: канал
        // `file_1c` внешнего id не имеет, `webhook` опрашивать нечем.
        $select = $this->repository()
            ->select()
            ->where('externalId', '!=', null)
            ->andWhere('status', '!=', 'executed')
            ->andWhere('status', '!=', 'rejected')
            ->andWhere('status', '!=', 'failed')
            ->orderBy('created_at', 'DESC')
            ->orderBy('id', 'DESC')
            ->limit($limit);

        /** @var list<PaymentSubmission> $submissions */
        $submissions = iterator_to_array($select->fetchAll(), false);

        return $submissions;
    }

    public function save(PaymentSubmission $submission): void
    {
        $this->persist($submission);
    }

    public function delete(PaymentSubmission $submission): void
    {
        $this->deleteEntity($submission);
    }
}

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

namespace App\Module\Job\Infrastructure\Repository;

use App\Module\Job\Domain\Entity\Job;
use App\Module\Job\Domain\Enum\JobStatus;
use App\Module\Job\Domain\Enum\JobType;
use App\Module\Job\Domain\Repository\JobRepositoryInterface;
use App\Shared\Api\Pagination\PaginatedResult;
use App\Shared\Api\Pagination\PaginationParams;
use App\Shared\Infrastructure\Repository\AbstractCycleRepository;
use Cycle\Database\DatabaseInterface;
use Cycle\ORM\EntityManagerInterface;
use Cycle\ORM\ORMInterface;
use Cycle\ORM\Select;
use DateTimeImmutable;

use function iterator_to_array;

/**
 * Репозиторий очереди на Cycle ORM.
 *
 * Резервирование задачи выполняется в транзакции с `SELECT ... FOR UPDATE`:
 * два параллельных воркера не получат одну и ту же запись — второй увидит её
 * уже в статусе running. Сырой SQL не используется (только `Select`).
 */
final class CycleJobRepository extends AbstractCycleRepository implements JobRepositoryInterface
{
    public function __construct(
        private readonly DatabaseInterface $database,
        private readonly ORMInterface $orm,
        EntityManagerInterface $entityManager,
    ) {
        parent::__construct($orm, $entityManager);
    }

    protected function entityClass(): string
    {
        return Job::class;
    }

    /**
     * Сбрасывает identity map (ORM heap) перед чтением.
     *
     * В режиме воркера FrankenPHP контейнер и ORM живут между запросами, а
     * `persist()` чистит только UnitOfWork, но не heap: без сброса `reserveNext()`
     * видел бы запись в старом статусе и повторно резервировал задачу.
     */
    private function refreshHeap(): void
    {
        $this->orm->getHeap()->clean();
    }

    public function enqueue(
        JobType $type,
        array $payload = [],
        int $maxAttempts = 3,
        ?DateTimeImmutable $availableAt = null,
    ): Job {
        $job = new Job($type, $payload, $maxAttempts, $availableAt);
        $this->persist($job);

        return $job;
    }

    public function findById(int $id): ?Job
    {
        $this->refreshHeap();

        /** @var Job|null $job */
        $job = $this->repository()->findByPK($id);

        return $job instanceof Job ? $job : null;
    }

    /**
     * @param list<JobType>|null $types
     * @param list<JobStatus>|null $statuses
     * @return PaginatedResult<Job>
     */
    public function findPage(PaginationParams $params, ?array $types = null, ?array $statuses = null): PaginatedResult
    {
        /** @var Select<Job> $query */
        $query = $this->repository()->select();

        if ($types !== null && $types !== []) {
            $query = $query->where('type', 'IN', $this->typeValues($types));
        }

        if ($statuses !== null && $statuses !== []) {
            $query = $query->where(
                'status',
                'IN',
                array_map(static fn (JobStatus $status): string => $status->value, $statuses),
            );
        }

        return $this->paginate($query, ['id' => 'DESC'], $params);
    }

    public function reserveNext(?array $types, DateTimeImmutable $now): ?Job
    {
        $this->refreshHeap();

        $job = $this->database->transaction(function () use ($types, $now): ?Job {
            /** @var Select<Job> $query */
            $query = $this->repository()->select()
                ->where('status', JobStatus::Pending->value)
                ->where('available_at', '<=', $now);

            if ($types !== null && $types !== []) {
                $query = $query->where('type', 'IN', $this->typeValues($types));
            }

            /** @var Job|null $job */
            $job = $query->orderBy('available_at', 'ASC')
                ->orderBy('id', 'ASC')
                ->forUpdate()
                ->fetchOne();

            if (!$job instanceof Job) {
                return null;
            }

            $job->start($now);
            $this->persist($job);

            return $job;
        });

        return $job instanceof Job ? $job : null;
    }

    public function save(Job $job): void
    {
        $this->persist($job);
    }

    public function deleteFinishedBefore(DateTimeImmutable $moment): int
    {
        $deleted = 0;

        $this->database->transaction(function () use ($moment, &$deleted): void {
            /** @var list<Job> $jobs */
            $jobs = iterator_to_array(
                $this->repository()->select()
                    ->where('status', 'IN', [JobStatus::Done->value, JobStatus::Failed->value])
                    ->where('finished_at', '<', $moment)
                    ->forUpdate()
                    ->fetchAll(),
                false,
            );

            foreach ($jobs as $job) {
                $this->deleteEntity($job);
                $deleted++;
            }
        });

        return $deleted;
    }

    /**
     * @param list<JobType> $types
     * @return list<string>
     */
    private function typeValues(array $types): array
    {
        return array_map(static fn (JobType $type): string => $type->value, $types);
    }
}

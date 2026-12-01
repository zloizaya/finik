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

namespace App\Module\Job\Application\Service;

use App\Module\Job\Application\Handler\JobHandlerRegistry;
use App\Module\Job\Domain\Entity\Job;
use App\Module\Job\Domain\Enum\JobStatus;
use App\Module\Job\Domain\Enum\JobType;
use App\Module\Job\Domain\Exception\JobNotFoundException;
use App\Module\Job\Domain\Repository\JobRepositoryInterface;
use App\Module\Job\Domain\Service\JobServiceInterface;
use App\Module\Job\Domain\ValueObject\QueueProcessResult;
use App\Shared\Api\Pagination\PaginatedResult;
use App\Shared\Api\Pagination\PaginationParams;
use DateTimeImmutable;
use Throwable;

use function sprintf;

/**
 * Очередь отложенных операций на Cycle ORM (собственная реализация вместо
 * `yiisoft/queue` — у пакета нет стабильного релиза).
 *
 * Сервис отвечает и за постановку задач (async-режим API), и за их выполнение
 * (воркер). Ошибка обработчика не бросается наружу: она пишется в `jobs.error`,
 * задача либо уходит в retry с экспоненциальной паузой, либо помечается failed.
 */
final readonly class JobService implements JobServiceInterface
{
    public function __construct(
        private JobRepositoryInterface $jobRepository,
        private JobHandlerRegistry $handlerRegistry,
    ) {
    }

    public function enqueue(
        JobType $type,
        array $payload = [],
        int $maxAttempts = 3,
        ?DateTimeImmutable $availableAt = null,
    ): Job {
        return $this->jobRepository->enqueue($type, $payload, $maxAttempts, $availableAt);
    }

    public function get(int $id): Job
    {
        $job = $this->jobRepository->findById($id);

        if ($job === null) {
            throw JobNotFoundException::forId($id);
        }

        return $job;
    }

    /**
     * @param list<JobType>|null $types
     * @param list<JobStatus>|null $statuses
     *
     * @return PaginatedResult<Job>
     */
    public function findPage(PaginationParams $params, ?array $types = null, ?array $statuses = null): PaginatedResult
    {
        return $this->jobRepository->findPage($params, $types, $statuses);
    }

    public function run(int $id): Job
    {
        $job = $this->get($id);

        if ($job->getStatus() !== JobStatus::Pending) {
            return $job;
        }

        $job->start(new DateTimeImmutable());
        $this->jobRepository->save($job);

        return $this->execute($job);
    }

    public function process(?array $types, int $limit): QueueProcessResult
    {
        $processed = 0;
        $succeeded = 0;
        $failed = 0;
        $errors = [];

        while ($processed < $limit) {
            $job = $this->jobRepository->reserveNext($types, new DateTimeImmutable());

            if ($job === null) {
                break;
            }

            $result = $this->execute($job);
            $processed++;

            if ($result->getStatus() === JobStatus::Done) {
                $succeeded++;

                continue;
            }

            $failed++;
            $errors[] = sprintf(
                'job %d (%s): %s',
                $job->getId() ?? 0,
                $job->getType()->value,
                $result->getError() ?? 'unknown error',
            );
        }

        return new QueueProcessResult($processed, $succeeded, $failed, $errors);
    }

    public function purge(DateTimeImmutable $before): int
    {
        return $this->jobRepository->deleteFinishedBefore($before);
    }

    /**
     * Выполнение уже запущенной (running) задачи: обработчик + фиксация
     * результата либо ошибки с расчётом следующей попытки.
     */
    private function execute(Job $job): Job
    {
        if (!$this->handlerRegistry->isEnabled($job->getType())) {
            $job->complete(['skipped' => true, 'reason' => 'module_disabled'], new DateTimeImmutable());
            $this->jobRepository->save($job);

            return $job;
        }

        try {
            $payload = $job->getPayload();
            $payload['jobId'] = $job->getId();
            $result = $this->handlerRegistry->get($job->getType())->handle($payload);
            $job->complete($result, new DateTimeImmutable());
        } catch (Throwable $exception) {
            $job->fail(
                $exception->getMessage(),
                $job->hasAttemptsLeft()
                    ? new DateTimeImmutable('+' . $job->retryDelaySeconds() . ' seconds')
                    : null,
            );
        }

        $this->jobRepository->save($job);

        return $job;
    }
}

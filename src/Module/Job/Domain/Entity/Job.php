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

namespace App\Module\Job\Domain\Entity;

use App\Module\Job\Domain\Enum\JobStatus;
use App\Module\Job\Domain\Enum\JobType;
use App\Shared\Domain\Json\JsonCodec;
use Cycle\Annotated\Annotation\Column;
use Cycle\Annotated\Annotation\Entity;
use Cycle\ORM\Entity\Behavior\CreatedAt;
use Cycle\ORM\Entity\Behavior\UpdatedAt;
use DateTimeImmutable;
use LogicException;

use function mb_strlen;

/**
 * Запись очереди отложенных операций.
 *
 * Жизненный цикл: pending → running → done | failed. При ошибке воркер
 * переводит запись обратно в pending с отложенным `available_at`, пока
 * попытки не исчерпаны (`attempts >= max_attempts`).
 */
#[Entity(table: 'jobs')]
#[CreatedAt(field: 'createdAt', column: 'created_at')]
#[UpdatedAt(field: 'updatedAt', column: 'updated_at')]
class Job
{
    /** Ограничение текста ошибки, чтобы payload от провайдера не раздувал строку. */
    private const MAX_ERROR_LENGTH = 4000;

    #[Column(type: 'primary')]
    private ?int $id = null;

    #[Column(type: 'string(64)')]
    private string $type;

    #[Column(type: 'string(16)')]
    private string $status = JobStatus::Pending->value;

    /** Аргументы обработчика (JSON-строка). */
    #[Column(type: 'text')]
    private string $payload;

    /** Результат обработчика (JSON-строка) либо null. */
    #[Column(type: 'text', nullable: true)]
    private ?string $result = null;

    #[Column(type: 'text', nullable: true)]
    private ?string $error = null;

    #[Column(type: 'integer', default: 0)]
    private int $attempts = 0;

    #[Column(type: 'integer', default: 3)]
    private int $maxAttempts = 3;

    #[Column(type: 'datetime')]
    private DateTimeImmutable $availableAt;

    #[Column(type: 'datetime', nullable: true)]
    private ?DateTimeImmutable $startedAt = null;

    #[Column(type: 'datetime', nullable: true)]
    private ?DateTimeImmutable $finishedAt = null;

    #[Column(type: 'datetime')]
    private DateTimeImmutable $createdAt;

    #[Column(type: 'datetime', nullable: true)]
    private ?DateTimeImmutable $updatedAt = null;

    /**
     * @param array<array-key, mixed> $payload
     */
    public function __construct(
        JobType $type,
        array $payload = [],
        int $maxAttempts = 3,
        ?DateTimeImmutable $availableAt = null,
    ) {
        if ($maxAttempts < 1 || $maxAttempts > 100) {
            throw new LogicException('Job max attempts must be in range 1..100.');
        }

        $this->type = $type->value;
        $this->payload = JsonCodec::encode($payload);
        $this->maxAttempts = $maxAttempts;
        $this->availableAt = $availableAt ?? new DateTimeImmutable();
        $this->createdAt = new DateTimeImmutable();
    }

    public function getId(): ?int
    {
        return $this->id;
    }

    public function getType(): JobType
    {
        return JobType::from($this->type);
    }

    public function getStatus(): JobStatus
    {
        return JobStatus::from($this->status);
    }

    /**
     * @return array<array-key, mixed>
     */
    public function getPayload(): array
    {
        return JsonCodec::decode($this->payload);
    }

    /**
     * @return array<array-key, mixed>|null
     */
    public function getResult(): ?array
    {
        return $this->result === null ? null : JsonCodec::decode($this->result);
    }

    public function getError(): ?string
    {
        return $this->error;
    }

    public function getAttempts(): int
    {
        return $this->attempts;
    }

    public function getMaxAttempts(): int
    {
        return $this->maxAttempts;
    }

    public function getAvailableAt(): DateTimeImmutable
    {
        return $this->availableAt;
    }

    public function getStartedAt(): ?DateTimeImmutable
    {
        return $this->startedAt;
    }

    public function getFinishedAt(): ?DateTimeImmutable
    {
        return $this->finishedAt;
    }

    public function getCreatedAt(): DateTimeImmutable
    {
        return $this->createdAt;
    }

    public function getUpdatedAt(): ?DateTimeImmutable
    {
        return $this->updatedAt;
    }

    /**
     * Задача готова к выполнению воркером: статус pending и подошло время запуска.
     */
    public function isDueAt(DateTimeImmutable $moment): bool
    {
        return $this->getStatus() === JobStatus::Pending && $this->availableAt <= $moment;
    }

    /**
     * Есть ли ещё попытки после неудачи.
     */
    public function hasAttemptsLeft(): bool
    {
        return $this->attempts < $this->maxAttempts;
    }

    /**
     * Пауза перед следующей попыткой: 1, 2, 4, 8 ... минут, но не больше часа.
     */
    public function retryDelaySeconds(): int
    {
        $exponent = min(max($this->attempts, 1), 6);

        return (int) (60 * (2 ** ($exponent - 1)));
    }

    public function start(DateTimeImmutable $moment): void
    {
        $this->status = JobStatus::Running->value;
        $this->attempts++;
        $this->startedAt = $moment;
        $this->finishedAt = null;
        $this->error = null;
    }

    /**
     * @param array<array-key, mixed> $result
     */
    public function complete(array $result, DateTimeImmutable $moment): void
    {
        $this->status = JobStatus::Done->value;
        $this->result = JsonCodec::encode($result);
        $this->error = null;
        $this->finishedAt = $moment;
    }

    /**
     * Фиксация ошибки: при переданном времени следующей попытки запись возвращается
     * в pending (пауза между попытками), иначе — терминальный failed.
     */
    public function fail(string $error, ?DateTimeImmutable $retryAt): void
    {
        $this->error = mb_strlen($error) > self::MAX_ERROR_LENGTH
            ? mb_substr($error, 0, self::MAX_ERROR_LENGTH)
            : $error;

        if ($retryAt === null) {
            $this->status = JobStatus::Failed->value;
            $this->finishedAt = new DateTimeImmutable();

            return;
        }

        $this->status = JobStatus::Pending->value;
        $this->availableAt = $retryAt;
        $this->finishedAt = null;
    }
}

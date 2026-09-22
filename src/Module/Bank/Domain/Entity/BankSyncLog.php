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

namespace App\Module\Bank\Domain\Entity;

use Cycle\Annotated\Annotation\Column;
use Cycle\Annotated\Annotation\Entity;
use Cycle\Annotated\Annotation\Relation\BelongsTo;
use Cycle\ORM\Entity\Behavior\CreatedAt;
use DateTimeImmutable;

/**
 * Журнал синхронизации банковского подключения.
 */
#[Entity(table: 'bank_sync_logs')]
#[CreatedAt(field: 'createdAt', column: 'created_at')]
class BankSyncLog
{
    #[Column(type: 'primary')]
    private ?int $id = null;

    #[BelongsTo(target: BankConnection::class, nullable: false, innerKey: 'bank_connection_id')]
    private BankConnection $bankConnection;

    /** Тип синхронизации: statement | correspondent. */
    #[Column(type: 'string(32)')]
    private string $syncType;

    #[Column(type: 'string(16)')]
    private string $status;

    #[Column(type: 'date', nullable: true)]
    private ?DateTimeImmutable $fromDate = null;

    #[Column(type: 'date', nullable: true)]
    private ?DateTimeImmutable $toDate = null;

    #[Column(type: 'integer')]
    private int $operationsCount;

    #[Column(type: 'text', nullable: true)]
    private ?string $errorMessage = null;

    #[Column(type: 'datetime')]
    private DateTimeImmutable $createdAt;

    public function __construct(
        BankConnection $bankConnection,
        string $syncType,
        string $status,
        ?DateTimeImmutable $fromDate = null,
        ?DateTimeImmutable $toDate = null,
        int $operationsCount = 0,
        ?string $errorMessage = null,
    ) {
        $this->bankConnection = $bankConnection;
        $this->syncType = $syncType;
        $this->status = $status;
        $this->fromDate = $fromDate;
        $this->toDate = $toDate;
        $this->operationsCount = $operationsCount;
        $this->errorMessage = $errorMessage;
        $this->createdAt = new DateTimeImmutable();
    }

    public function getId(): ?int
    {
        return $this->id;
    }

    public function getBankConnection(): BankConnection
    {
        return $this->bankConnection;
    }

    public function getSyncType(): string
    {
        return $this->syncType;
    }

    public function getStatus(): string
    {
        return $this->status;
    }

    public function getFromDate(): ?DateTimeImmutable
    {
        return $this->fromDate;
    }

    public function getToDate(): ?DateTimeImmutable
    {
        return $this->toDate;
    }

    public function getOperationsCount(): int
    {
        return $this->operationsCount;
    }

    public function getErrorMessage(): ?string
    {
        return $this->errorMessage;
    }
}
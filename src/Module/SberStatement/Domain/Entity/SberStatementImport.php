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

namespace App\Module\SberStatement\Domain\Entity;

use Cycle\Annotated\Annotation\Column;
use Cycle\Annotated\Annotation\Entity;
use Cycle\Annotated\Annotation\Relation\BelongsTo;
use Cycle\ORM\Entity\Behavior\CreatedAt;
use DateTimeImmutable;

/**
 * Запись импорта операции Sber в Finik.
 *
 * Уникальная пара (sber_account_id, external_operation_id) гарантирует идемпотентность
 * повторной синхронизации — дубль на уровне базы данных.
 */
#[Entity(table: 'sber_statement_imports')]
#[CreatedAt(field: 'createdAt', column: 'created_at')]
class SberStatementImport
{
    #[Column(type: 'primary')]
    private ?int $id = null;

    #[BelongsTo(target: SberAccount::class, nullable: false, innerKey: 'sber_account_id')]
    private SberAccount $sberAccount;

    /** Идентификатор операции из Sber (operationId). */
    #[Column(type: 'string(255)')]
    private string $externalOperationId;

    /** Ссылка на созданную транзакцию Finik. */
    #[Column(type: 'bigInteger', nullable: true)]
    private ?int $finikTransactionId = null;

    #[Column(type: 'datetime')]
    private DateTimeImmutable $importedAt;

    #[Column(type: 'datetime')]
    private DateTimeImmutable $createdAt;

    public function __construct(
        SberAccount $sberAccount,
        string $externalOperationId,
        int $finikTransactionId,
    ) {
        $this->sberAccount = $sberAccount;
        $this->externalOperationId = $externalOperationId;
        $this->finikTransactionId = $finikTransactionId;
        $this->importedAt = new DateTimeImmutable();
        $this->createdAt = new DateTimeImmutable();
    }

    public function getId(): ?int
    {
        return $this->id;
    }

    public function getSberAccount(): SberAccount
    {
        return $this->sberAccount;
    }

    public function getSberAccountId(): int
    {
        $sberAccountId = $this->sberAccount->getId();
        if ($sberAccountId === null) {
            return 0;
        }

        return $sberAccountId;
    }

    public function getExternalOperationId(): string
    {
        return $this->externalOperationId;
    }

    public function getFinikTransactionId(): ?int
    {
        return $this->finikTransactionId;
    }
}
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

namespace App\Module\Crm\Domain\Entity;

use Cycle\Annotated\Annotation\Column;
use Cycle\Annotated\Annotation\Entity;
use DateTimeImmutable;
use InvalidArgumentException;

/**
 * Сырой JSON сущности amoCRM, сохранённый на диск.
 *
 * В БД лежит только метаинформация и путь: так проще перезапускать load без
 * повторных запросов к amoCRM и не раздувать PostgreSQL.
 */
#[Entity(table: 'crm_amocrm_raw_entities')]
class AmoRawEntity
{
    #[Column(type: 'primary')]
    private ?int $id = null;

    #[Column(type: 'string', length: 64)]
    private string $accountId;

    #[Column(type: 'string', length: 32)]
    private string $entityType;

    #[Column(type: 'string', length: 64)]
    private string $amoId;

    #[Column(type: 'string', length: 1024)]
    private string $storagePath;

    #[Column(type: 'string', length: 64)]
    private string $payloadHash;

    #[Column(type: 'datetime', nullable: true)]
    private ?DateTimeImmutable $amoUpdatedAt = null;

    #[Column(type: 'datetime')]
    private DateTimeImmutable $extractedAt;

    public function __construct(
        string $accountId,
        string $entityType,
        string $amoId,
        string $storagePath,
        string $payloadHash,
        ?DateTimeImmutable $amoUpdatedAt = null,
    ) {
        foreach (['accountId' => $accountId, 'entityType' => $entityType, 'amoId' => $amoId] as $name => $value) {
            if (trim($value) === '') {
                throw new InvalidArgumentException($name . ' must not be empty.');
            }
        }
        if ($storagePath === '' || $payloadHash === '') {
            throw new InvalidArgumentException('Raw entity path and hash must not be empty.');
        }

        $this->accountId = $accountId;
        $this->entityType = $entityType;
        $this->amoId = $amoId;
        $this->storagePath = $storagePath;
        $this->payloadHash = $payloadHash;
        $this->amoUpdatedAt = $amoUpdatedAt;
        $this->extractedAt = new DateTimeImmutable();
    }

    public function getId(): ?int
    {
        return $this->id;
    }

    public function getAccountId(): string
    {
        return $this->accountId;
    }

    public function getEntityType(): string
    {
        return $this->entityType;
    }

    public function getAmoId(): string
    {
        return $this->amoId;
    }

    public function getStoragePath(): string
    {
        return $this->storagePath;
    }

    public function getPayloadHash(): string
    {
        return $this->payloadHash;
    }

    public function getAmoUpdatedAt(): ?DateTimeImmutable
    {
        return $this->amoUpdatedAt;
    }

    public function getExtractedAt(): DateTimeImmutable
    {
        return $this->extractedAt;
    }

    public function refresh(string $storagePath, string $payloadHash, ?DateTimeImmutable $amoUpdatedAt): void
    {
        $this->storagePath = $storagePath;
        $this->payloadHash = $payloadHash;
        $this->amoUpdatedAt = $amoUpdatedAt;
        $this->extractedAt = new DateTimeImmutable();
    }
}

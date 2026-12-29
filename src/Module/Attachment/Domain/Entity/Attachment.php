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

namespace App\Module\Attachment\Domain\Entity;

use Cycle\Annotated\Annotation\Column;
use Cycle\Annotated\Annotation\Entity;
use Cycle\ORM\Entity\Behavior\CreatedAt;
use DateTimeImmutable;

/**
 * Вложение документа: файл, привязанный к сущности другого модуля
 * (операция, счёт, счёт-фактура, договор, контрагент).
 *
 * `entityType`/`entityId` — полиморфная ссылка без Cycle-relation (как и в остальных
 * модулях сквозные ссылки), поэтому целостность проверяет сервис вложений.
 * `storagePath` — относительный путь файла в хранилище (см. StorageInterface).
 */
#[Entity(table: 'attachments')]
#[CreatedAt(field: 'createdAt', column: 'created_at')]
class Attachment
{
    public const ENTITY_TYPE_TRANSACTION = 'transaction';
    public const ENTITY_TYPE_INVOICE = 'invoice';
    public const ENTITY_TYPE_VAT_INVOICE = 'vat-invoice';
    public const ENTITY_TYPE_CONTRACT = 'contract';
    public const ENTITY_TYPE_COUNTERPARTY = 'counterparty';
    public const ENTITY_TYPE_CONTACT = 'contact';
    public const ENTITY_TYPE_DOCUMENT = 'document';
    public const ENTITY_TYPE_EMPLOYEE = 'employee';
    public const ENTITY_TYPE_PAYROLL_REPORT = 'payroll-report';
    public const ENTITY_TYPE_STOCK_RECEIPT = 'stock-receipt';

    public const DOCUMENT_TYPE_RECEIPT = 'receipt';
    public const DOCUMENT_TYPE_INVOICE = 'invoice';
    public const DOCUMENT_TYPE_UPD = 'upd';
    public const DOCUMENT_TYPE_OTHER = 'other';

    /** @var list<string> */
    public const ENTITY_TYPES = [
        self::ENTITY_TYPE_TRANSACTION,
        self::ENTITY_TYPE_INVOICE,
        self::ENTITY_TYPE_VAT_INVOICE,
        self::ENTITY_TYPE_CONTRACT,
        self::ENTITY_TYPE_COUNTERPARTY,
        self::ENTITY_TYPE_CONTACT,
        self::ENTITY_TYPE_DOCUMENT,
        self::ENTITY_TYPE_EMPLOYEE,
        self::ENTITY_TYPE_PAYROLL_REPORT,
        self::ENTITY_TYPE_STOCK_RECEIPT,
    ];

    /** @var list<string> */
    public const DOCUMENT_TYPES = [
        self::DOCUMENT_TYPE_RECEIPT,
        self::DOCUMENT_TYPE_INVOICE,
        self::DOCUMENT_TYPE_UPD,
        self::DOCUMENT_TYPE_OTHER,
    ];

    #[Column(type: 'primary')]
    private ?int $id = null;

    #[Column(type: 'string(64)')]
    private string $entityType;

    #[Column(type: 'string(64)')]
    private string $entityId;

    #[Column(type: 'string(255)')]
    private string $fileName;

    #[Column(type: 'string(128)')]
    private string $mimeType;

    /** Размер файла в байтах. */
    #[Column(type: 'integer')]
    private int $size;

    /** Относительный путь файла в хранилище. */
    #[Column(type: 'string(512)')]
    private string $storagePath;

    /** Идентификатор пользователя, загрузившего файл (строка — как в RBAC). */
    #[Column(type: 'string(64)')]
    private string $uploadedBy;

    #[Column(type: 'jsonb', typecast: 'json', nullable: true)]
    private ?array $meta = null;

    #[Column(type: 'datetime')]
    private DateTimeImmutable $createdAt;

    public function __construct(
        string $entityType,
        string $entityId,
        string $fileName,
        string $mimeType,
        int $size,
        string $storagePath,
        string $uploadedBy,
        ?array $meta = null,
    ) {
        $this->entityType = $entityType;
        $this->entityId = $entityId;
        $this->fileName = $fileName;
        $this->mimeType = $mimeType;
        $this->size = $size;
        $this->storagePath = $storagePath;
        $this->uploadedBy = $uploadedBy;
        $this->meta = $meta;
        $this->createdAt = new DateTimeImmutable();
    }

    public function getId(): ?int
    {
        return $this->id;
    }

    public function getEntityType(): string
    {
        return $this->entityType;
    }

    public function getEntityId(): string
    {
        return $this->entityId;
    }

    public function changeEntity(string $entityType, string $entityId): void
    {
        $this->entityType = $entityType;
        $this->entityId = $entityId;
    }

    public function getFileName(): string
    {
        return $this->fileName;
    }

    public function getMimeType(): string
    {
        return $this->mimeType;
    }

    public function getSize(): int
    {
        return $this->size;
    }

    public function getStoragePath(): string
    {
        return $this->storagePath;
    }

    public function getUploadedBy(): string
    {
        return $this->uploadedBy;
    }

    /**
     * @return array<string, mixed>|null
     */
    public function getMeta(): ?array
    {
        return $this->meta;
    }

    /**
     * @param array<string, mixed>|null $meta
     */
    public function changeMeta(?array $meta): void
    {
        $this->meta = $meta;
    }

    public function getCreatedAt(): DateTimeImmutable
    {
        return $this->createdAt;
    }
}

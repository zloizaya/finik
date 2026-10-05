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

namespace App\Module\DocumentTemplate\Domain\Entity;

use App\Module\DocumentTemplate\Domain\Enum\DocumentType;
use Cycle\Annotated\Annotation\Column;
use Cycle\Annotated\Annotation\Entity;
use Cycle\ORM\Entity\Behavior\CreatedAt;
use Cycle\ORM\Entity\Behavior\UpdatedAt;
use DateTimeImmutable;

/**
 * Пользовательский шаблон печатной формы: файл DOCX/XLSX с плейсхолдерами
 * `{{…}}`, привязанный к типу документа.
 *
 * Шаблонов на тип может быть несколько, но активен ровно один (`isActive`) —
 * именно он используется при генерации PDF вместо встроенного шаблона модуля Pdf.
 * `documentType` хранится строкой (не enum-колонкой): Cycle не умеет гидрировать
 * enum-колонки в этом проекте — см. AGENTS.md, грабля `type: 'enum'`.
 */
#[Entity(table: 'document_templates')]
#[CreatedAt(field: 'createdAt', column: 'created_at')]
#[UpdatedAt(field: 'updatedAt', column: 'updated_at')]
class DocumentTemplate
{
    #[Column(type: 'primary')]
    private ?int $id = null;

    #[Column(type: 'string(255)')]
    private string $name;

    #[Column(type: 'string(32)')]
    private string $documentType;

    /** Имя файла, заданное пользователем (для отображения и заголовка ответа). */
    #[Column(type: 'string(255)')]
    private string $fileName;

    #[Column(type: 'string(128)')]
    private string $mimeType;

    /** Размер файла в байтах. */
    #[Column(type: 'integer')]
    private int $size;

    /** Относительный путь файла в хранилище шаблонов. */
    #[Column(type: 'string(512)')]
    private string $storagePath;

    #[Column(type: 'boolean')]
    private bool $isActive = false;

    /** Идентификатор пользователя, загрузившего шаблон (строка — как в RBAC). */
    #[Column(type: 'string(64)')]
    private string $uploadedBy;

    #[Column(type: 'datetime')]
    private DateTimeImmutable $createdAt;

    #[Column(type: 'datetime', nullable: true)]
    private ?DateTimeImmutable $updatedAt = null;

    public function __construct(
        string $name,
        DocumentType $documentType,
        string $fileName,
        string $mimeType,
        int $size,
        string $storagePath,
        string $uploadedBy,
        bool $isActive = false,
    ) {
        $this->name = $name;
        $this->documentType = $documentType->value;
        $this->fileName = $fileName;
        $this->mimeType = $mimeType;
        $this->size = $size;
        $this->storagePath = $storagePath;
        $this->uploadedBy = $uploadedBy;
        $this->isActive = $isActive;
        $this->createdAt = new DateTimeImmutable();
    }

    public function getId(): ?int
    {
        return $this->id;
    }

    public function getName(): string
    {
        return $this->name;
    }

    public function getDocumentType(): DocumentType
    {
        return DocumentType::from($this->documentType);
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

    public function isActive(): bool
    {
        return $this->isActive;
    }

    public function getUploadedBy(): string
    {
        return $this->uploadedBy;
    }

    public function getCreatedAt(): DateTimeImmutable
    {
        return $this->createdAt;
    }

    public function getUpdatedAt(): ?DateTimeImmutable
    {
        return $this->updatedAt;
    }

    public function changeName(string $name): void
    {
        $this->name = $name;
    }

    public function changeDocumentType(DocumentType $documentType): void
    {
        $this->documentType = $documentType->value;
    }

    /**
     * Замена файла шаблона (при смене версии .docx/.xlsx).
     *
     * Старый путь возвращается вызывающему коду — он обязан удалить прежний файл
     * из хранилища уже после успешного сохранения сущности.
     */
    public function replaceFile(
        string $fileName,
        string $mimeType,
        int $size,
        string $storagePath,
    ): string {
        $previousPath = $this->storagePath;

        $this->fileName = $fileName;
        $this->mimeType = $mimeType;
        $this->size = $size;
        $this->storagePath = $storagePath;

        return $previousPath;
    }

    public function activate(): void
    {
        $this->isActive = true;
    }

    public function deactivate(): void
    {
        $this->isActive = false;
    }
}
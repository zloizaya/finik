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

namespace App\Module\Import\Domain\Entity;

use App\Module\Import\Domain\Enum\ImportSessionStatus;
use Cycle\Annotated\Annotation\Column;
use Cycle\Annotated\Annotation\Entity;
use Cycle\ORM\Entity\Behavior\CreatedAt;
use DateTimeImmutable;

/**
 * Сессия импорта: загруженный CSV/XLSX-файл + состояние разбора.
 *
 * Файл лежит в хранилище до успешного `commit`, после чего удаляется
 * (сессия остаётся как журнал с `errors[]`). Ошибки строк не прерывают
 * импорт — накапливаются здесь.
 */
#[Entity(table: 'import_sessions')]
#[CreatedAt(field: 'createdAt', column: 'created_at')]
class ImportSession
{
    #[Column(type: 'primary')]
    private ?int $id = null;

    /** Как пользователь назвал файл (санитизированное имя для UI/журнала). */
    #[Column(type: 'string(255)')]
    private string $fileName;

    /** Размер файла в байтах. */
    #[Column(type: 'integer')]
    private int $size;

    /** Относительный путь файла в хранилище (до commit). */
    #[Column(type: 'string(512)')]
    private string $storagePath;

    /**
     * Заголовки колонок первой строки.
     *
     * @var list<string>
     */
    #[Column(type: 'json', typecast: 'json')]
    private array $columns;

    /**
     * Предложенный маппинг (эвристика по заголовкам).
     *
     * @var array<string, int>
     */
    #[Column(type: 'json', typecast: 'json')]
    private array $suggestedMapping;

    /** previewed|committed — строка, конверсия в getStatus(). */
    #[Column(type: 'string(16)', defaultValue: 'previewed')]
    private string $status;

    #[Column(type: 'integer', defaultValue: 0)]
    private int $importedCount;

    #[Column(type: 'integer', defaultValue: 0)]
    private int $skippedCount;

    /** Сколько строк пропущено как уже импортированные дубли. */
    #[Column(type: 'integer', defaultValue: 0)]
    private int $skippedDuplicatesCount;

    /**
     * Построчные ошибки вида `row N: причина`.
     *
     * @var list<string>
     */
    #[Column(type: 'json', typecast: 'json')]
    private array $errors;

    /** Кто загрузил (userId строкой — как в RBAC/Attachment). */
    #[Column(type: 'string(64)')]
    private string $createdBy;

    #[Column(type: 'datetime')]
    private DateTimeImmutable $createdAt;

    #[Column(type: 'datetime', nullable: true)]
    private ?DateTimeImmutable $committedAt = null;

    /**
     * @param list<string> $columns
     * @param array<string, int> $suggestedMapping
     */
    public function __construct(
        string $fileName,
        int $size,
        string $storagePath,
        array $columns,
        array $suggestedMapping,
        string $createdBy,
    ) {
        $this->fileName = $fileName;
        $this->size = $size;
        $this->storagePath = $storagePath;
        $this->columns = $columns;
        $this->suggestedMapping = $suggestedMapping;
        $this->status = ImportSessionStatus::Previewed->value;
        $this->importedCount = 0;
        $this->skippedCount = 0;
        $this->skippedDuplicatesCount = 0;
        $this->errors = [];
        $this->createdBy = $createdBy;
        $this->createdAt = new DateTimeImmutable();
    }

    public function getId(): ?int
    {
        return $this->id;
    }

    public function getFileName(): string
    {
        return $this->fileName;
    }

    public function getSize(): int
    {
        return $this->size;
    }

    public function getStoragePath(): string
    {
        return $this->storagePath;
    }

    /** @return list<string> */
    public function getColumns(): array
    {
        return $this->columns;
    }

    /** @return array<string, int> */
    public function getSuggestedMapping(): array
    {
        return $this->suggestedMapping;
    }

    public function getStatus(): ImportSessionStatus
    {
        return ImportSessionStatus::from($this->status);
    }

    public function getStatusValue(): string
    {
        return $this->status;
    }

    public function getImportedCount(): int
    {
        return $this->importedCount;
    }

    public function getSkippedCount(): int
    {
        return $this->skippedCount;
    }

    /** Сколько строк пропущено как уже импортированные дубли. */
    public function getSkippedDuplicatesCount(): int
    {
        return $this->skippedDuplicatesCount;
    }

    /** @return list<string> */
    public function getErrors(): array
    {
        return $this->errors;
    }

    public function getCreatedBy(): string
    {
        return $this->createdBy;
    }

    public function getCreatedAt(): DateTimeImmutable
    {
        return $this->createdAt;
    }

    public function getCommittedAt(): ?DateTimeImmutable
    {
        return $this->committedAt;
    }

    /**
     * Закрывает сессию после импорта: статус, счётчики, ошибки, дата.
     *
     * @param list<string> $errors
     */
    public function markCommitted(int $imported, int $skipped, int $skippedDuplicates, array $errors): void
    {
        $this->status = ImportSessionStatus::Committed->value;
        $this->importedCount = $imported;
        $this->skippedCount = $skipped;
        $this->skippedDuplicatesCount = $skippedDuplicates;
        $this->errors = $errors;
        $this->committedAt = new DateTimeImmutable();
    }
}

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

use Cycle\Annotated\Annotation\Column;
use Cycle\Annotated\Annotation\Entity;
use Cycle\ORM\Entity\Behavior\CreatedAt;
use DateTimeImmutable;

/**
 * Отпечаток импортированной строки: защита от повторного импорта.
 *
 * Отпечаток (`sha256` нормализованного содержимого) уникален глобально:
 * пока он существует, такая строка не импортируется заново. `sessionId`
 * обнуляется при `import:purge` (ON DELETE SET NULL). Операции удаляются
 * мягко (`deleted_at`), поэтому при обычном удалении отпечаток сохраняется —
 * вернуть операцию можно восстановлением, а не повторным импортом. Каскад
 * ON DELETE CASCADE срабатывает лишь при физическом удалении.
 */
#[Entity(table: 'import_row_fingerprints')]
#[CreatedAt(field: 'createdAt', column: 'created_at')]
class ImportRowFingerprint
{
    #[Column(type: 'primary')]
    private ?int $id = null;

    /** sha256 нормализованного содержимого строки (64 hex-символа). */
    #[Column(type: 'string(64)')]
    private string $fingerprint;

    /** Сессия, создавшая операцию (обнуляется при purge журнала). */
    #[Column(type: 'integer', nullable: true)]
    private ?int $sessionId;

    /** Созданная операция (при её удалении отпечаток уходит каскадом). */
    #[Column(type: 'bigInteger', nullable: true)]
    private ?int $transactionId;

    #[Column(type: 'datetime')]
    private DateTimeImmutable $createdAt;

    public function __construct(
        string $fingerprint,
        ?int $sessionId,
        ?int $transactionId,
    ) {
        $this->fingerprint = $fingerprint;
        $this->sessionId = $sessionId;
        $this->transactionId = $transactionId;
        $this->createdAt = new DateTimeImmutable();
    }

    public function getId(): ?int
    {
        return $this->id;
    }

    public function getFingerprint(): string
    {
        return $this->fingerprint;
    }

    public function getSessionId(): ?int
    {
        return $this->sessionId;
    }

    public function getTransactionId(): ?int
    {
        return $this->transactionId;
    }

    public function getCreatedAt(): DateTimeImmutable
    {
        return $this->createdAt;
    }
}

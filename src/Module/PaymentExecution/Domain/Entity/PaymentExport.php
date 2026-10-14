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

namespace App\Module\PaymentExecution\Domain\Entity;

use Cycle\Annotated\Annotation\Column;
use Cycle\Annotated\Annotation\Entity;
use Cycle\Annotated\Annotation\Table\Index;
use Cycle\ORM\Entity\Behavior\CreatedAt;
use DateTimeImmutable;
use InvalidArgumentException;

use function trim;

/**
 * Выгрузка платежного поручения в формате «Клиент-Банк» (канал `file_1c`).
 *
 * Содержимое файла хранится в БД (текст): документ один на поручение, объём
 * небольшой (единственный платёж), поэтому отдельное файловое хранилище не
 * привлекается. Отдаётся сырьём через `GET /payment-exports/{id}` с
 * `Content-Type: text/plain; charset=utf-8` и `Content-Disposition:
 * attachment` (как `/1c/export` и PDF).
 */
#[Entity(table: 'payment_exports')]
#[Index(['payment_submission_id'], name: 'payment_exports_index_submission')]
#[CreatedAt(field: 'createdAt', column: 'created_at')]
class PaymentExport
{
    #[Column(type: 'primary')]
    private ?int $id = null;

    #[Column(type: 'bigInteger')]
    private int $paymentSubmissionId;

    #[Column(type: 'string', length: 255)]
    private string $fileName;

    /** MIME-тип; для «Клиент-Банк» — text/plain (файл .txt). */
    #[Column(type: 'string', length: 120, defaultValue: 'text/plain')]
    private string $mimeType;

    /** Содержимое файла (текст «Клиент-Банк», UTF-8). */
    #[Column(type: 'text')]
    private string $content;

    #[Column(type: 'bigInteger')]
    private int $createdBy;

    #[Column(type: 'datetime')]
    private DateTimeImmutable $createdAt;

    public function __construct(
        int $paymentSubmissionId,
        string $fileName,
        string $content,
        int $createdBy,
        string $mimeType = 'text/plain; charset=utf-8',
    ) {
        if ($paymentSubmissionId <= 0) {
            throw new InvalidArgumentException('Payment submission id must be positive.');
        }
        if (trim($fileName) === '') {
            throw new InvalidArgumentException('File name must not be empty.');
        }

        $this->paymentSubmissionId = $paymentSubmissionId;
        $this->fileName = $fileName;
        $this->content = $content;
        $this->createdBy = $createdBy;
        $this->mimeType = $mimeType;
        $this->createdAt = new DateTimeImmutable();
    }

    public function getId(): ?int
    {
        return $this->id;
    }

    public function getPaymentSubmissionId(): int
    {
        return $this->paymentSubmissionId;
    }

    public function getFileName(): string
    {
        return $this->fileName;
    }

    public function getMimeType(): string
    {
        return $this->mimeType;
    }

    public function getContent(): string
    {
        return $this->content;
    }

    public function getCreatedBy(): int
    {
        return $this->createdBy;
    }

    public function getCreatedAt(): ?DateTimeImmutable
    {
        return $this->createdAt;
    }
}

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

namespace App\Module\Imbox\Domain\Entity;

use App\Module\Imbox\Domain\Enum\ImboxAttachmentStatus;
use Cycle\Annotated\Annotation\Column;
use Cycle\Annotated\Annotation\Entity;
use DateTimeImmutable;

use function hash;
use function mb_substr;
use function trim;

#[Entity(table: 'imbox_attachments')]
class ImboxAttachment
{
    private const MAX_ERROR_LENGTH = 1000;

    #[Column(type: 'primary')]
    private ?int $id = null;

    #[Column(type: 'integer')]
    private int $messageId;

    #[Column(type: 'text')]
    private string $originalUrl;

    #[Column(type: 'string', length: 64)]
    private string $urlHash;

    #[Column(type: 'string', length: 255, nullable: true)]
    private ?string $fileName = null;

    #[Column(type: 'string', length: 128, nullable: true)]
    private ?string $mimeType = null;

    #[Column(type: 'integer', nullable: true)]
    private ?int $size = null;

    #[Column(type: 'string', length: 512, nullable: true)]
    private ?string $storagePath = null;

    #[Column(type: 'string', length: 16)]
    private string $status;

    #[Column(type: 'text', nullable: true)]
    private ?string $error = null;

    #[Column(type: 'datetime')]
    private DateTimeImmutable $createdAt;

    #[Column(type: 'datetime', nullable: true)]
    private ?DateTimeImmutable $updatedAt = null;

    public function __construct(
        int $messageId,
        string $originalUrl,
        ?string $fileName = null,
        ImboxAttachmentStatus $status = ImboxAttachmentStatus::PENDING,
    ) {
        $url = trim($originalUrl);
        if ($url === '') {
            throw new \InvalidArgumentException('Attachment URL must not be empty.');
        }

        $this->messageId = $messageId;
        $this->originalUrl = $url;
        $this->urlHash = hash('sha256', $url);
        $this->fileName = $fileName !== null && trim($fileName) !== '' ? mb_substr(trim($fileName), 0, 255) : null;
        $this->status = $status->value;
        $this->createdAt = new DateTimeImmutable();
    }

    public function getId(): ?int
    {
        return $this->id;
    }

    public function getMessageId(): int
    {
        return $this->messageId;
    }

    public function getOriginalUrl(): string
    {
        return $this->originalUrl;
    }

    public function getUrlHash(): string
    {
        return $this->urlHash;
    }

    public function getFileName(): ?string
    {
        return $this->fileName;
    }

    public function getMimeType(): ?string
    {
        return $this->mimeType;
    }

    public function getSize(): ?int
    {
        return $this->size;
    }

    public function getStoragePath(): ?string
    {
        return $this->storagePath;
    }

    public function getStatus(): ImboxAttachmentStatus
    {
        return ImboxAttachmentStatus::from($this->status);
    }

    public function getError(): ?string
    {
        return $this->error;
    }

    public function getCreatedAt(): DateTimeImmutable
    {
        return $this->createdAt;
    }

    public function getUpdatedAt(): ?DateTimeImmutable
    {
        return $this->updatedAt;
    }

    public function markDownloaded(string $fileName, string $mimeType, int $size, string $storagePath): void
    {
        $this->fileName = mb_substr(trim($fileName), 0, 255);
        $this->mimeType = mb_substr(trim($mimeType), 0, 128);
        $this->size = max(0, $size);
        $this->storagePath = $storagePath;
        $this->status = ImboxAttachmentStatus::DOWNLOADED->value;
        $this->error = null;
        $this->touch();
    }

    public function markFailed(string $error): void
    {
        $normalized = trim($error);
        $this->error = $normalized === '' ? null : mb_substr($normalized, 0, self::MAX_ERROR_LENGTH);
        $this->status = ImboxAttachmentStatus::FAILED->value;
        $this->touch();
    }

    private function touch(): void
    {
        $this->updatedAt = new DateTimeImmutable();
    }
}

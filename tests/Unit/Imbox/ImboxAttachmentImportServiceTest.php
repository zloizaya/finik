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

namespace App\Tests\Unit\Imbox;

use App\Module\Imbox\Application\Dto\ImboxChatCsvImportResult;
use App\Module\Imbox\Application\Service\ImboxAttachmentImportService;
use App\Module\Imbox\Domain\Entity\ImboxAttachment;
use App\Module\Imbox\Domain\Enum\ImboxAttachmentStatus;
use App\Module\Imbox\Domain\Exception\ImboxAttachmentDownloadException;
use App\Module\Imbox\Domain\Repository\ImboxAttachmentRepositoryInterface;
use App\Module\Imbox\Domain\Service\ImboxAttachmentDownloaderInterface;
use App\Module\Imbox\Domain\Service\ImboxAttachmentStorageInterface;
use App\Module\Imbox\Domain\ValueObject\ImboxDownloadedFile;
use Codeception\Test\Unit;
use RuntimeException;

final class ImboxAttachmentImportServiceTest extends Unit
{
    public function testRegistersOnceByUrlHash(): void
    {
        $repo = new InMemoryImboxAttachmentRepository();
        $service = new ImboxAttachmentImportService(
            $repo,
            new InMemoryImboxAttachmentStorage(),
            new FakeImboxAttachmentDownloader(new ImboxDownloadedFile('file.txt', 'text/plain', 1, 'x')),
        );

        $first = $service->register(10, 'https://93.184.216.34/file.txt', 'file.txt');
        $second = $service->register(10, 'https://93.184.216.34/file.txt', 'file.txt');

        self::assertSame($first, $second);
        self::assertCount(1, $repo->items);
        self::assertSame(ImboxAttachmentStatus::PENDING, $first->getStatus());
    }

    public function testDownloadsAndSkipsAlreadyDownloaded(): void
    {
        $repo = new InMemoryImboxAttachmentRepository();
        $storage = new InMemoryImboxAttachmentStorage();
        $downloader = new FakeImboxAttachmentDownloader(
            new ImboxDownloadedFile('отчёт.pdf', 'application/pdf', 3, 'pdf'),
        );
        $service = new ImboxAttachmentImportService($repo, $storage, $downloader);
        $attachment = $service->register(10, 'https://93.184.216.34/report.pdf', 'report.pdf');
        $result = new ImboxChatCsvImportResult();

        $service->download((int) $attachment->getId(), $result);
        $service->download((int) $attachment->getId(), $result);

        self::assertSame(1, $result->attachmentsDownloaded);
        self::assertSame(1, $result->attachmentsSkipped);
        self::assertSame(ImboxAttachmentStatus::DOWNLOADED, $attachment->getStatus());
        self::assertSame('отчёт.pdf', $attachment->getFileName());
        self::assertNotNull($attachment->getStoragePath());
        self::assertTrue($storage->exists((string) $attachment->getStoragePath()));
        self::assertSame(1, $downloader->calls);
    }

    public function testMarksFailedWithoutThrowing(): void
    {
        $repo = new InMemoryImboxAttachmentRepository();
        $storage = new InMemoryImboxAttachmentStorage();
        $service = new ImboxAttachmentImportService(
            $repo,
            $storage,
            new FakeImboxAttachmentDownloader(new ImboxAttachmentDownloadException('Скачивание вложения завершилось с HTTP 404.')),
        );
        $attachment = $service->register(10, 'https://93.184.216.34/missing.bin');
        $result = new ImboxChatCsvImportResult();

        $service->download((int) $attachment->getId(), $result);

        self::assertSame(1, $result->attachmentsFailed);
        self::assertSame([], $storage->files);
        self::assertSame(ImboxAttachmentStatus::FAILED, $attachment->getStatus());
        self::assertSame('Скачивание вложения завершилось с HTTP 404.', $attachment->getError());
        self::assertNotEmpty($result->attachmentErrors);
    }
}

final class InMemoryImboxAttachmentRepository implements ImboxAttachmentRepositoryInterface
{
    /** @var array<int, ImboxAttachment> */
    public array $items = [];

    private int $nextId = 1;

    public function findById(int $id): ?ImboxAttachment
    {
        return $this->items[$id] ?? null;
    }

    public function findByMessageAndHash(int $messageId, string $urlHash): ?ImboxAttachment
    {
        foreach ($this->items as $item) {
            if ($item->getMessageId() === $messageId && $item->getUrlHash() === $urlHash) {
                return $item;
            }
        }

        return null;
    }

    public function findByMessage(int $messageId): array
    {
        return array_values(array_filter($this->items, static fn (ImboxAttachment $item): bool => $item->getMessageId() === $messageId));
    }

    public function findByMessageIds(array $messageIds): array
    {
        $grouped = [];
        foreach ($this->items as $item) {
            if (in_array($item->getMessageId(), $messageIds, true)) {
                $grouped[$item->getMessageId()][] = $item;
            }
        }

        return $grouped;
    }

    public function save(ImboxAttachment $attachment): void
    {
        $reflection = new \ReflectionProperty(ImboxAttachment::class, 'id');
        if ($attachment->getId() === null) {
            $reflection->setValue($attachment, $this->nextId++);
        }

        $this->items[(int) $attachment->getId()] = $attachment;
    }
}

final class InMemoryImboxAttachmentStorage implements ImboxAttachmentStorageInterface
{
    /** @var array<string, string> */
    public array $files = [];

    public function write(string $relativePath, string $contents): void
    {
        $this->files[$relativePath] = $contents;
    }

    public function read(string $relativePath): string
    {
        return $this->files[$relativePath] ?? throw new RuntimeException('missing');
    }

    public function delete(string $relativePath): void
    {
        unset($this->files[$relativePath]);
    }

    public function exists(string $relativePath): bool
    {
        return isset($this->files[$relativePath]);
    }

    public function absolutePath(string $relativePath): string
    {
        return '/tmp/' . $relativePath;
    }
}

final class FakeImboxAttachmentDownloader implements ImboxAttachmentDownloaderInterface
{
    public int $calls = 0;

    public function __construct(private readonly ImboxDownloadedFile|ImboxAttachmentDownloadException $result) {}

    public function download(string $url): ImboxDownloadedFile
    {
        ++$this->calls;
        if ($this->result instanceof ImboxAttachmentDownloadException) {
            throw $this->result;
        }

        return $this->result;
    }
}

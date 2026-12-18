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

namespace App\Module\Imbox\Application\Service;

use App\Module\Imbox\Application\Dto\ImboxChatCsvImportResult;
use App\Module\Imbox\Domain\Entity\ImboxAttachment;
use App\Module\Imbox\Domain\Enum\ImboxAttachmentStatus;
use App\Module\Imbox\Domain\Exception\ImboxAttachmentDownloadException;
use App\Module\Imbox\Domain\Repository\ImboxAttachmentRepositoryInterface;
use App\Module\Imbox\Domain\Service\ImboxAttachmentDownloaderInterface;
use App\Module\Imbox\Domain\Service\ImboxAttachmentStorageInterface;
use App\Module\Imbox\Domain\ValueObject\ImboxDownloadedFile;
use DateTimeImmutable;
use DateTimeZone;
use Throwable;

use function bin2hex;
use function hash;
use function pathinfo;
use function preg_match;
use function random_bytes;
use function sprintf;
use function strtolower;
use function trim;

final readonly class ImboxAttachmentImportService
{
    /** @var array<string, string> */
    private const MIME_TO_EXTENSION = [
        'application/pdf' => 'pdf',
        'image/jpeg' => 'jpg',
        'image/png' => 'png',
        'image/gif' => 'gif',
        'image/webp' => 'webp',
        'image/heic' => 'heic',
        'video/mp4' => 'mp4',
        'video/webm' => 'webm',
        'video/quicktime' => 'mov',
        'audio/mpeg' => 'mp3',
        'audio/mp4' => 'm4a',
        'audio/ogg' => 'ogg',
        'application/zip' => 'zip',
    ];

    public function __construct(
        private ImboxAttachmentRepositoryInterface $attachments,
        private ImboxAttachmentStorageInterface $storage,
        private ImboxAttachmentDownloaderInterface $downloader,
    ) {
    }

    public function register(int $messageId, string $url, ?string $fileNameHint = null): ImboxAttachment
    {
        $url = trim($url);
        $attachment = $this->attachments->findByMessageAndHash($messageId, hash('sha256', $url));
        if ($attachment !== null) {
            return $attachment;
        }

        $attachment = new ImboxAttachment($messageId, $url, $fileNameHint);
        $this->attachments->save($attachment);

        return $attachment;
    }

    public function download(int $attachmentId, ImboxChatCsvImportResult $result): void
    {
        $attachment = $this->attachments->findById($attachmentId);
        if ($attachment === null) {
            return;
        }

        $storagePath = $attachment->getStoragePath();
        if ($attachment->getStatus() === ImboxAttachmentStatus::DOWNLOADED
            && $storagePath !== null
            && $this->storage->exists($storagePath)
        ) {
            ++$result->attachmentsSkipped;

            return;
        }

        try {
            $file = $this->downloader->download($attachment->getOriginalUrl());
            $path = $this->buildStoragePath($file);
            $this->storage->write($path, $file->contents);

            $attachment->markDownloaded($file->fileName, $file->mimeType, $file->size, $path);
            try {
                $this->attachments->save($attachment);
            } catch (Throwable $exception) {
                try {
                    $this->storage->delete($path);
                } catch (Throwable) {
                }

                throw $exception;
            }

            ++$result->attachmentsDownloaded;
        } catch (Throwable $exception) {
            $message = $exception instanceof ImboxAttachmentDownloadException
                ? $exception->getMessage()
                : 'Не удалось сохранить вложение.';

            $attachment->markFailed($message);
            try {
                $this->attachments->save($attachment);
            } catch (Throwable) {
            }

            ++$result->attachmentsFailed;
            $result->attachmentError('Вложение #' . $attachmentId . ': ' . $message);
        }
    }

    private function buildStoragePath(ImboxDownloadedFile $file): string
    {
        $now = new DateTimeImmutable('now', new DateTimeZone('UTC'));
        $extension = $this->extensionFor($file);

        return sprintf(
            '%s/%s.%s',
            $now->format('Y/m'),
            bin2hex(random_bytes(16)),
            $extension,
        );
    }

    private function extensionFor(ImboxDownloadedFile $file): string
    {
        $fromName = strtolower(pathinfo($file->fileName, PATHINFO_EXTENSION));
        if ($fromName !== '' && preg_match('/^[a-z0-9]{1,8}$/', $fromName) === 1) {
            return $fromName;
        }

        $mime = strtolower($file->mimeType);
        if (isset(self::MIME_TO_EXTENSION[$mime])) {
            return self::MIME_TO_EXTENSION[$mime];
        }

        return 'bin';
    }
}

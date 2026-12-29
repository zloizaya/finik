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

namespace App\Module\Attachment\Application\Service;

use App\Module\Attachment\Domain\Entity\Attachment;
use App\Module\Attachment\Domain\Exception\AttachmentFileTooLargeException;
use App\Module\Attachment\Domain\Exception\AttachmentNotFoundException;
use App\Module\Attachment\Domain\Exception\AttachmentUnsupportedTypeException;
use App\Module\Attachment\Domain\Exception\AttachmentUploadFailedException;
use App\Module\Attachment\Domain\Exception\AttachmentValidationException;
use App\Module\Attachment\Domain\Repository\AttachmentRepositoryInterface;
use App\Module\Attachment\Domain\Service\AttachmentServiceInterface;
use App\Module\Attachment\Domain\Service\AttachmentTargetResolverInterface;
use App\Module\Attachment\Domain\Service\StorageInterface;
use App\Module\Audit\Domain\Enum\AuditAction;
use App\Module\Audit\Domain\Service\AuditServiceInterface;
use App\Shared\Api\Pagination\PaginatedResult;
use App\Shared\Api\Pagination\PaginationParams;
use DateTimeImmutable;
use DateTimeZone;
use finfo;
use Psr\Http\Message\UploadedFileInterface;
use Psr\Log\LoggerInterface;
use Throwable;

use function bin2hex;
use function in_array;
use function is_array;
use function is_string;
use function ctype_digit;
use function mb_substr;
use function preg_match;
use function preg_replace;
use function random_bytes;
use function sprintf;
use function strlen;
use function trim;

use const FILEINFO_MIME_TYPE;
use const UPLOAD_ERR_OK;

final readonly class AttachmentService implements AttachmentServiceInterface
{
    public const MAX_FILE_SIZE = 10_485_760;

    private const ENTITY_TYPE = 'attachment';

    /** @var list<string> допустимые MIME вложений приёмки */
    private const STOCK_RECEIPT_MIME_TYPES = [
        'application/pdf',
        'image/jpeg',
        'image/png',
        'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
        'application/vnd.openxmlformats-officedocument.wordprocessingml.document',
    ];

    /** @var array<string, string> mime → расширение */
    private const MIME_TO_EXTENSION = [
        'application/pdf' => 'pdf',
        'image/png' => 'png',
        'image/jpeg' => 'jpg',
        'image/gif' => 'gif',
        'image/webp' => 'webp',
        'image/heic' => 'heic',
        'text/csv' => 'csv',
        'text/plain' => 'txt',
        'text/xml' => 'xml',
        'application/xml' => 'xml',
        'application/zip' => 'zip',
        'application/msword' => 'doc',
        'application/vnd.ms-excel' => 'xls',
        'application/vnd.openxmlformats-officedocument.wordprocessingml.document' => 'docx',
        'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet' => 'xlsx',
    ];

    public function __construct(
        private AttachmentRepositoryInterface $attachments,
        private StorageInterface $storage,
        private AttachmentTargetResolverInterface $targetResolver,
        private AuditServiceInterface $auditService,
        private LoggerInterface $logger,
    ) {
    }

    public function upload(
        UploadedFileInterface $file,
        string $entityType,
        string $entityId,
        string $uploadedBy,
        ?array $meta = null,
    ): Attachment {
        // DoS: отклоняем заведомо большие тела ДО чтения потока.
        $contentLength = $_SERVER['CONTENT_LENGTH'] ?? '';
        if ($contentLength !== '' && ctype_digit($contentLength) && (int) $contentLength > self::MAX_FILE_SIZE) {
            throw AttachmentFileTooLargeException::forSize((int) $contentLength, self::MAX_FILE_SIZE);
        }

        $error = $file->getError();

        if ($error !== UPLOAD_ERR_OK) {
            throw AttachmentUploadFailedException::forError($error);
        }

        $contents = (string) $file->getStream();
        $size = $file->getSize() ?? strlen($contents);

        if ($size > self::MAX_FILE_SIZE) {
            throw AttachmentFileTooLargeException::forSize($size, self::MAX_FILE_SIZE);
        }

        $mimeType = $this->detectMimeType($contents);

        if (!isset(self::MIME_TO_EXTENSION[$mimeType])) {
            throw AttachmentUnsupportedTypeException::forMimeType($mimeType);
        }

        if ($entityType === Attachment::ENTITY_TYPE_STOCK_RECEIPT
            && !in_array($mimeType, self::STOCK_RECEIPT_MIME_TYPES, true)
        ) {
            throw AttachmentUnsupportedTypeException::forStockReceiptMimeType($mimeType);
        }

        $this->validateMeta($meta);
        $this->targetResolver->assertExists($entityType, $entityId);

        $fileName = $this->sanitizeFileName($file->getClientFilename() ?: 'file');
        $storagePath = $this->buildStoragePath($entityType, $mimeType);

        $this->storage->write($storagePath, $contents);

        $attachment = new Attachment(
            entityType: $entityType,
            entityId: $entityId,
            fileName: $fileName,
            mimeType: $mimeType,
            size: strlen($contents),
            storagePath: $storagePath,
            uploadedBy: $uploadedBy,
            meta: $meta,
        );

        try {
            $this->attachments->save($attachment);
        } catch (Throwable $exception) {
            $this->storage->delete($storagePath);

            throw $exception;
        }

        $this->auditService->log(
            self::ENTITY_TYPE,
            (string) $attachment->getId(),
            AuditAction::Create,
            $this->toUserId($uploadedBy),
            ['fileName' => $fileName, 'entityType' => $entityType, 'entityId' => $entityId, 'meta' => $meta],
        );

        return $attachment;
    }

    public function get(int $id): Attachment
    {
        return $this->attachments->findById($id)
            ?? throw AttachmentNotFoundException::forId($id);
    }

    /**
     * @return PaginatedResult<Attachment>
     */
    public function findPage(
        PaginationParams $params,
        ?string $entityType = null,
        ?string $entityId = null,
    ): PaginatedResult {
        return $this->attachments->findPage($params, $entityType, $entityId);
    }

    public function readContents(Attachment $attachment): string
    {
        return $this->storage->read($attachment->getStoragePath());
    }

    public function updateMeta(int $id, ?array $meta, ?int $actorId = null): Attachment
    {
        $attachment = $this->get($id);
        $this->validateMeta($meta);
        $before = $attachment->getMeta();
        $attachment->changeMeta($meta);
        $this->attachments->save($attachment);
        $this->auditService->log(
            self::ENTITY_TYPE,
            (string) $id,
            AuditAction::Update,
            $actorId,
            ['meta' => ['old' => $before, 'new' => $meta]],
        );

        return $attachment;
    }

    public function delete(int $id): void
    {
        $attachment = $this->get($id);
        $this->storage->delete($attachment->getStoragePath());
        $this->attachments->delete($attachment);

        $this->auditService->log(
            self::ENTITY_TYPE,
            (string) $id,
            AuditAction::Delete,
            null,
            ['fileName' => $attachment->getFileName()],
        );
    }

    /**
     * Каскадное удаление: все вложения владельца (записи + файлы на диске).
     * Вызывается слушателем доменных событий при удалении владельца
     * (Transaction/Invoice/Contract/Counterparty/VatInvoice), поэтому прямых
     * зависимостей на сервисы владельцев нет.
     *
     * Файл может отсутствовать (например, после ручной очистки): логируем и
     * продолжаем, чтобы строка вложений всё равно была удалена.
     */
    public function deleteByEntity(string $entityType, string $entityId): void
    {
        foreach ($this->attachments->findByEntity($entityType, $entityId) as $attachment) {
            try {
                $this->storage->delete($attachment->getStoragePath());
            } catch (Throwable $exception) {
                $this->logger->error('Failed to remove attachment file: ' . $exception->getMessage(), [
                    'storagePath' => $attachment->getStoragePath(),
                    'exception' => $exception,
                ]);
            }

            $this->attachments->delete($attachment);

            if ($attachment->getId() !== null) {
                $this->auditService->log(
                    self::ENTITY_TYPE,
                    (string) $attachment->getId(),
                    AuditAction::Delete,
                    null,
                    ['fileName' => $attachment->getFileName(), 'cascade' => $entityType . ':' . $entityId],
                );
            }
        }
    }

    /**
     * @param array<string, mixed>|null $meta
     */
    private function validateMeta(?array $meta): void
    {
        if ($meta === null || !array_key_exists('documentType', $meta) || $meta['documentType'] === null) {
            return;
        }

        $documentType = $meta['documentType'];
        if (!is_string($documentType) || !in_array($documentType, Attachment::DOCUMENT_TYPES, true)) {
            throw AttachmentValidationException::invalidDocumentType($documentType);
        }
    }

    private function detectMimeType(string $contents): string
    {
        $detected = (new finfo(FILEINFO_MIME_TYPE))->buffer($contents);

        return $detected === false ? 'application/octet-stream' : $detected;
    }

    private function sanitizeFileName(string $clientFileName): string
    {
        $name = preg_replace('/[\x00-\x1F\x7F\/\\\\]+/u', '_', $clientFileName) ?? 'file';
        $name = trim($name);
        $name = mb_substr($name, 0, 255);

        return $name === '' ? 'file' : $name;
    }

    private function buildStoragePath(string $entityType, string $mimeType): string
    {
        $now = new DateTimeImmutable('now', new DateTimeZone('UTC'));

        return sprintf(
            '%s/%s/%s.%s',
            $entityType,
            $now->format('Y/m'),
            bin2hex(random_bytes(16)),
            self::MIME_TO_EXTENSION[$mimeType],
        );
    }

    private function toUserId(string $userId): ?int
    {
        return ctype_digit($userId) ? (int) $userId : null;
    }
}

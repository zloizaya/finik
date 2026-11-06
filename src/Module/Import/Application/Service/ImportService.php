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

namespace App\Module\Import\Application\Service;

use App\Module\Audit\Domain\Enum\AuditAction;
use App\Module\Audit\Domain\Service\AuditServiceInterface;
use App\Module\Category\Domain\Entity\Category;
use App\Module\Category\Domain\Repository\CategoryRepositoryInterface;
use App\Module\Counterparty\Domain\Entity\Counterparty;
use App\Module\Counterparty\Domain\Repository\CounterpartyRepositoryInterface;
use App\Module\Import\Domain\Entity\ImportRowFingerprint;
use App\Module\Import\Domain\Entity\ImportSession;
use App\Module\Import\Domain\Enum\ImportSessionStatus;
use App\Module\Import\Domain\Exception\ImportFileNotFoundException;
use App\Module\Import\Domain\Exception\ImportFileTooLargeException;
use App\Module\Import\Domain\Exception\ImportInvalidMappingException;
use App\Module\Import\Domain\Exception\ImportRowException;
use App\Module\Import\Domain\Exception\ImportSessionAlreadyCommittedException;
use App\Module\Import\Domain\Exception\ImportSessionNotFoundException;
use App\Module\Import\Domain\Exception\ImportUnsupportedFileException;
use App\Module\Import\Domain\Exception\ImportUploadFailedException;
use App\Module\Import\Domain\Exception\ImportWalletNotFoundException;
use App\Module\Import\Domain\Repository\ImportRowFingerprintRepositoryInterface;
use App\Module\Import\Domain\Repository\ImportSessionRepositoryInterface;
use App\Module\Import\Domain\Service\ImportServiceInterface;
use App\Module\Import\Domain\Service\ImportStorageInterface;
use App\Module\Import\Domain\ValueObject\ImportMapping;
use App\Module\Import\Domain\ValueObject\ImportPreview;
use App\Module\Import\Domain\ValueObject\ImportResult;
use App\Module\Import\Domain\ValueObject\ImportRow;
use App\Module\Project\Domain\Repository\ProjectRepositoryInterface;
use App\Module\Transaction\Domain\Service\TransactionServiceInterface;
use App\Module\Wallet\Domain\Repository\WalletRepositoryInterface;
use App\Shared\Api\Pagination\PaginatedResult;
use App\Shared\Api\Pagination\PaginationParams;
use DateTimeImmutable;
use DateTimeZone;
use Psr\Http\Message\UploadedFileInterface;
use Throwable;

use function array_flip;
use function array_pad;
use function array_slice;
use function bin2hex;
use function count;
use function ctype_digit;
use function mb_substr;
use function preg_replace;
use function random_bytes;
use function sprintf;
use function strcasecmp;
use function strlen;
use function trim;

use const UPLOAD_ERR_OK;

/**
 * Мастер импорта операций: `preview` (шаг 1 — файл, колонки, маппинг) и
 * `commit` (шаг 2 — создание транзакций).
 *
 * Принципы:
 * - файл живёт в отдельном хранилище до успешного commit (затем удаляется);
 * - ошибка одной строки НЕ прерывает импорт — идёт в `errors[]` сессии;
 * - маппинг валидируется ПРОТИВ реального заголовка файла (не только формат).
 */
final readonly class ImportService implements ImportServiceInterface
{
    public const MAX_FILE_SIZE = 10_485_760;

    private const SAMPLE_ROWS = 10;

    private const ENTITY_TYPE = 'import';

    public function __construct(
        private ImportSessionRepositoryInterface $sessions,
        private ImportRowFingerprintRepositoryInterface $fingerprints,
        private ImportStorageInterface $storage,
        private ImportParserRegistry $parsers,
        private TransactionServiceInterface $transactions,
        private WalletRepositoryInterface $wallets,
        private CategoryRepositoryInterface $categories,
        private CounterpartyRepositoryInterface $counterparties,
        private ProjectRepositoryInterface $projects,
        private AuditServiceInterface $auditService,
    ) {
    }

    public function preview(UploadedFileInterface $file, string $createdBy): ImportPreview
    {
        // REPORT #14 (DoS): отклоняем заведомо большие тела ДО чтения потока.
        $contentLength = $_SERVER['CONTENT_LENGTH'] ?? '';
        if ($contentLength !== '' && ctype_digit($contentLength) && (int) $contentLength > self::MAX_FILE_SIZE) {
            throw ImportFileTooLargeException::forSize((int) $contentLength, self::MAX_FILE_SIZE);
        }

        $error = $file->getError();

        if ($error !== UPLOAD_ERR_OK) {
            throw ImportUploadFailedException::forError($error);
        }

        $contents = (string) $file->getStream();
        $size = $file->getSize() ?? strlen($contents);

        if ($size > self::MAX_FILE_SIZE) {
            throw ImportFileTooLargeException::forSize($size, self::MAX_FILE_SIZE);
        }

        $parser = $this->parsers->resolve($contents, $file->getClientFilename() ?: 'file');
        $parsed = $parser->parse($contents, $file->getClientFilename() ?: 'file');

        if ($parsed->rowCount() === 0) {
            throw ImportUnsupportedFileException::forReason('File has no data rows.');
        }

        $fileName = $this->sanitizeFileName($file->getClientFilename() ?: 'file');
        $storagePath = $this->buildStoragePath($this->parsers->extensionFor($contents));

        $this->storage->write($storagePath, $contents);

        $session = new ImportSession(
            fileName: $fileName,
            size: $size,
            storagePath: $storagePath,
            columns: $parsed->columns,
            suggestedMapping: ImportMapping::suggest($parsed->columns),
            createdBy: $createdBy,
        );

        try {
            $this->sessions->save($session);
        } catch (Throwable $exception) {
            $this->storage->delete($storagePath);

            throw $exception;
        }

        $sample = [];

        foreach (array_slice($parsed->rows, 0, self::SAMPLE_ROWS) as $row) {
            /** @var list<string> $values */
            $values = array_pad($row->values, count($parsed->columns), '');
            $sample[] = array_slice($values, 0, count($parsed->columns));
        }

        return new ImportPreview(
            sessionId: (int) $session->getId(),
            fileName: $fileName,
            columns: $parsed->columns,
            sampleRows: $sample,
            suggestedMapping: $session->getSuggestedMapping(),
            detectedEncoding: $parsed->detectedEncoding,
            detectedDelimiter: $parsed->detectedDelimiter,
            rowCount: $parsed->rowCount(),
        );
    }

    public function commit(int $sessionId, ImportMapping $mapping, string $userId): ImportResult
    {
        $session = $this->sessions->findById($sessionId)
            ?? throw ImportSessionNotFoundException::forId($sessionId);

        if ($session->getStatus() !== ImportSessionStatus::Previewed) {
            throw ImportSessionAlreadyCommittedException::create($session->getStatusValue());
        }

        $contents = $this->storage->read($session->getStoragePath());
        $parser = $this->parsers->resolve($contents, $session->getFileName());
        $parsed = $parser->parse($contents, $session->getFileName());

        $mapping->assertValidFor($parsed->columns);

        $walletId = $mapping->walletId();
        $wallet = $this->wallets->findById($walletId)
            ?? throw ImportWalletNotFoundException::forId($walletId);

        $defaultCategory = null;
        $defaultCategoryId = $mapping->categoryId();

        if ($defaultCategoryId !== null) {
            $defaultCategory = $this->categories->findById($defaultCategoryId)
                ?? throw ImportInvalidMappingException::forMessage(sprintf(
                    'default category %d not found.',
                    $defaultCategoryId,
                ));
        }

        $walletCurrency = $wallet->getCurrency();
        $imported = 0;
        $skipped = 0;
        $skippedDuplicates = 0;
        /** @var list<string> $errors */
        $errors = [];

        // Фаза 1: разобрать строки и собрать отпечатки — без записи в БД.
        /** @var list<ImportRow|ImportRowException> $prepared */
        $prepared = [];
        /** @var list<string> $fingerprints */
        $fingerprints = [];

        foreach ($parsed->rows as $parsedRow) {
            try {
                $row = ImportRow::fromParsed($parsedRow, $mapping);
                $this->assertRowCurrency($row, $walletCurrency);
                $prepared[] = $row;
                $fingerprints[] = $row->fingerprint($walletId);
            } catch (ImportRowException $exception) {
                $prepared[] = $exception;
            } catch (Throwable $exception) {
                // Ошибка строки не прерывает импорт (как в CommerceMlParser).
                $reason = $exception->getMessage() !== '' ? $exception->getMessage() : 'unexpected error.';
                $prepared[] = ImportRowException::forRow($parsedRow->rowNumber, $reason);
            }
        }

        // Один запрос: какие отпечатки уже импортированы в прошлых сессиях.
        $existing = array_flip($this->fingerprints->findExisting($fingerprints));

        // Фаза 2: создаём операции в исходном порядке строк, чтобы порядок
        // счётчиков/ошибок остался прежним. Дубли в пределах файла не
        // импортируются повторно (seenInRun).
        /** @var list<ImportRowFingerprint> $toRecord */
        $toRecord = [];
        /** @var array<string, true> $seenInRun */
        $seenInRun = [];

        foreach ($prepared as $entry) {
            if ($entry instanceof ImportRowException) {
                $skipped++;
                $errors[] = sprintf('row %d: %s', $entry->getRowNumber(), $entry->getMessage());
                continue;
            }

            $row = $entry;
            $fingerprint = $row->fingerprint($walletId);

            if (isset($existing[$fingerprint]) || isset($seenInRun[$fingerprint])) {
                $skippedDuplicates++;
                continue;
            }

            try {
                $counterpartyId = $this->resolveOrCreateCounterparty($row);
                $categoryId = $this->resolveCategoryId($row, $defaultCategory);
                $projectId = $this->resolveProjectId($row);

                $transaction = $row->type === 'income'
                    ? $this->transactions->createIncome(
                        walletId: $walletId,
                        amount: $row->amount,
                        date: $row->date,
                        categoryId: $categoryId,
                        description: $row->description,
                        counterpartyId: $counterpartyId,
                        projectId: $projectId,
                    )
                    : $this->transactions->createExpense(
                        walletId: $walletId,
                        amount: $row->amount,
                        date: $row->date,
                        categoryId: $categoryId,
                        description: $row->description,
                        counterpartyId: $counterpartyId,
                        projectId: $projectId,
                    );

                $toRecord[] = new ImportRowFingerprint(
                    $fingerprint,
                    (int) $session->getId(),
                    $transaction->getId(),
                );
                $seenInRun[$fingerprint] = true;
                $imported++;
            } catch (Throwable $exception) {
                // Ошибка строки не прерывает импорт (как в CommerceMlParser).
                $skipped++;
                $reason = $exception->getMessage() !== '' ? $exception->getMessage() : 'unexpected error.';
                $errors[] = sprintf('row %d: %s', $row->rowNumber, $reason);
            }
        }

        // Отпечатки новых операций — одной пачкой (защита от повторного импорта).
        $this->fingerprints->saveMany($toRecord);

        $session->markCommitted($imported, $skipped, $skippedDuplicates, $errors);
        $this->sessions->save($session);

        // Файл стейджа больше не нужен — журналом остаётся сессия.
        $this->storage->delete($session->getStoragePath());

        $this->auditService->log(
            self::ENTITY_TYPE,
            (string) $sessionId,
            AuditAction::Update,
            $this->toUserId($userId),
            [
                'imported' => $imported,
                'skipped' => $skipped,
                'skippedDuplicates' => $skippedDuplicates,
                'errors' => count($errors),
            ],
        );

        return new ImportResult(
            imported: $imported,
            skipped: $skipped,
            skippedDuplicates: $skippedDuplicates,
            errors: $errors,
        );
    }

    /**
     * @return PaginatedResult<ImportSession>
     */
    public function findPage(PaginationParams $params): PaginatedResult
    {
        return $this->sessions->findPage($params);
    }

    public function find(int $id): ImportSession
    {
        return $this->sessions->findById($id)
            ?? throw ImportSessionNotFoundException::forId($id);
    }

    public function purgeOlderThan(int $days): int
    {
        $cutoff = $days > 0
            ? (new DateTimeImmutable())->modify("-{$days} days")
            // days=0 — «всё, что лежит в стейдже»: завтрашняя дата покрывает
            // и записи с сегодняшней секундой (datetime в БД без микросекунд).
            : new DateTimeImmutable('tomorrow');

        $deleted = 0;

        foreach ($this->sessions->findOlderThan($cutoff) as $session) {
            $this->storage->delete($session->getStoragePath());
            $this->sessions->delete($session);
            $deleted++;
        }

        return $deleted;
    }

    /** Валюта файла обязана совпадать с валютой кошелька (операции в одной валюте). */
    private function assertRowCurrency(ImportRow $row, string $walletCurrency): void
    {
        if ($row->currency !== null && strcasecmp($row->currency, $walletCurrency) !== 0) {
            throw ImportRowException::forRow(
                $row->rowNumber,
                sprintf('currency "%s" does not match wallet currency "%s".', $row->currency, $walletCurrency),
            );
        }
    }

    /** Контрагент: resolve по ИНН/имени, иначе создаётся из реквизитов строки. */
    private function resolveOrCreateCounterparty(ImportRow $row): ?int
    {
        if ($row->counterpartyName === null && $row->counterpartyInn === null && $row->counterpartyOgrn === null) {
            return null;
        }

        $name = $row->counterpartyName !== null ? self::normalizeCounterpartyName($row->counterpartyName) : null;
        $existing = $this->counterparties->resolveForOperation(
            $row->counterpartyInn,
            $name,
            ogrn: $row->counterpartyOgrn,
        );

        if ($existing !== null) {
            return $existing->getId();
        }

        $counterparty = new Counterparty(null, $name, $row->counterpartyInn, ogrn: $row->counterpartyOgrn);
        $this->counterparties->save($counterparty);

        return $counterparty->getId();
    }

    private static function normalizeCounterpartyName(string $name): string
    {
        $normalized = preg_replace('/\s+/u', ' ', trim($name));

        return $normalized === null || $normalized === '' ? trim($name) : $normalized;
    }

    /**
     * Категория: по имени строки (только типа строки) → дефолт (только если его тип
     * совпадает) → «Без категории». Неизвестное имя молча уходит в дефолт/пусто —
     * импорт не должен вставать из-за незнакомой статьи.
     */
    private function resolveCategoryId(ImportRow $row, ?Category $defaultCategory): ?int
    {
        if ($row->category !== null) {
            $found = $this->categories->findByNameAndType($row->category, $row->type);

            if ($found !== null) {
                return $found->getId();
            }
        }

        if ($defaultCategory !== null && $defaultCategory->getType() === $row->type) {
            return $defaultCategory->getId();
        }

        return null;
    }

    /** Проект по имени; неизвестный/удалённый проект → без проекта (не ошибка). */
    private function resolveProjectId(ImportRow $row): ?int
    {
        if ($row->project === null) {
            return null;
        }

        $project = $this->projects->findByName($row->project);

        if ($project === null || $project->getDeletedAt() !== null) {
            return null;
        }

        return $project->getId();
    }

    private function sanitizeFileName(string $clientFileName): string
    {
        $name = preg_replace('/[\x00-\x1F\x7F\/\\\\]+/u', '_', $clientFileName) ?? 'file';
        $name = trim($name);
        $name = mb_substr($name, 0, 255);

        return $name === '' ? 'file' : $name;
    }

    private function buildStoragePath(string $extension): string
    {
        $now = new DateTimeImmutable('now', new DateTimeZone('UTC'));

        return sprintf(
            'import/%s/%s.%s',
            $now->format('Y/m'),
            bin2hex(random_bytes(16)),
            $extension,
        );
    }

    private function toUserId(string $userId): ?int
    {
        return ctype_digit($userId) ? (int) $userId : null;
    }
}

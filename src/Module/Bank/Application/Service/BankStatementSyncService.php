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

namespace App\Module\Bank\Application\Service;

use App\Module\Bank\Domain\Entity\BankConnection;
use App\Module\Bank\Domain\Entity\BankStatementImport;
use App\Module\Bank\Domain\Entity\BankSyncLog;
use App\Module\Bank\Domain\Enum\BankSyncStatus;
use App\Module\Bank\Domain\Exception\BankAuthenticationException;
use App\Module\Bank\Domain\Exception\BankConnectionNotFoundException;
use App\Module\Bank\Domain\Exception\BankInvalidPeriodException;
use App\Module\Bank\Domain\Exception\BankProviderSystemException;
use App\Module\Bank\Domain\Repository\BankConnectionRepositoryInterface;
use App\Module\Bank\Domain\Repository\BankStatementImportRepositoryInterface;
use App\Module\Bank\Domain\Repository\BankSyncLogRepositoryInterface;
use App\Module\Bank\Domain\Service\BankConnectionServiceInterface;
use App\Module\Bank\Domain\Service\BankOperationDto;
use App\Module\Bank\Domain\Service\BankStatementSyncResult;
use App\Module\Bank\Domain\Service\BankStatementSyncServiceInterface;
use App\Module\Categorization\Application\Service\CategorizationServiceInterface;
use App\Module\Transaction\Domain\Entity\Transaction;
use App\Module\Transaction\Domain\Service\TransactionServiceInterface;
use App\Module\Transaction\Domain\ValueObject\TransactionOrigin;
use Cycle\Database\DatabaseInterface;
use DateInterval;
use DatePeriod;
use DateTimeImmutable;
use Psr\Log\LoggerInterface;
use RuntimeException;
use Throwable;

use function abs;
use function implode;

/**
 * Синхронизация банковских выписок в транзакции Finik.
 *
 * Период разбивается на дни; каждый день провайдер возвращает все страницы
 * пагинации (lazy iterable). Идемпотентность обеспечивает уникальная пара
 * (подключение, externalOperationId) в bank_statement_imports.
 */
final class BankStatementSyncService implements BankStatementSyncServiceInterface
{
    private const MAX_AGE_YEARS = 5;
    private const SYNC_TYPE = 'statement';

    public function __construct(
        private readonly BankConnectionRepositoryInterface $connectionRepository,
        private readonly BankStatementImportRepositoryInterface $importRepository,
        private readonly BankSyncLogRepositoryInterface $syncLogRepository,
        private readonly BankProviderRegistry $providerRegistry,
        private readonly BankConnectionServiceInterface $connectionService,
        private readonly BankStatementMappingService $mappingService,
        private readonly BankInvoiceMatcher $invoiceMatcher,
        private readonly CategorizationServiceInterface $categorizationService,
        private readonly TransactionServiceInterface $transactionService,
        private readonly DatabaseInterface $database,
        private readonly LoggerInterface $logger,
    ) {
    }

    public function syncConnection(
        int $connectionId,
        DateTimeImmutable $from,
        DateTimeImmutable $to,
    ): BankStatementSyncResult {
        $connection = $this->connectionRepository->findById($connectionId);
        if ($connection === null) {
            throw BankConnectionNotFoundException::forId($connectionId);
        }

        $this->assertValidPeriod($from, $to);

        $credentials = $this->connectionService->decryptCredentials($connection);
        $provider = $this->providerRegistry->get($connection->getProviderCode());
        $accessToken = $provider->authenticate($credentials);

        $imported = 0;
        $skipped = 0;
        $matchedInvoices = 0;
        $errors = [];

        $fromDay = $from->setTime(0, 0);
        $toDay = $to->setTime(0, 0)->modify('+1 day');
        $period = new DatePeriod($fromDay, new DateInterval('P1D'), $toDay);

        foreach ($period as $day) {
            try {
                foreach ($provider->fetchStatement(
                    $credentials,
                    $accessToken,
                    $connection->getExternalAccountNumber(),
                    $day,
                ) as $operation) {
                    if ($this->importRepository->exists($connectionId, $operation->getOperationId())) {
                        ++$skipped;
                        continue;
                    }

                    if ($this->importOperation($connection, $operation)) {
                        ++$matchedInvoices;
                    }

                    ++$imported;
                }
            } catch (BankAuthenticationException | BankProviderSystemException $e) {
                // Системный сбой провайдера (неверный токен, лимит, 5xx, счёт
                // не найден) повторится в каждый день периода — прерываем
                // синхронизацию со статусом FAILED, контроллер отдаст
                // подходящий HTTP-код (422/404/502/503).
                $this->saveLog(
                    $connection,
                    BankSyncStatus::FAILED->value,
                    $from,
                    $to,
                    $imported,
                    $e->getMessage(),
                );
                throw $e;
            } catch (Throwable $e) {
                $errors[] = $day->format('Y-m-d') . ': ' . $e->getMessage();
                $this->logger->error(
                    'Bank day sync failed.',
                    ['date' => $day->format('Y-m-d'), 'error' => $e->getMessage()],
                );
            }
        }

        $status = $errors === []
            ? BankSyncStatus::SUCCESS->value
            : ($imported > 0 || $skipped > 0
                ? BankSyncStatus::PARTIAL->value
                : BankSyncStatus::FAILED->value);

        $this->saveLog(
            $connection,
            $status,
            $from,
            $to,
            $imported,
            $errors === [] ? null : implode("\n", $errors),
        );

        return new BankStatementSyncResult($status, $imported, $skipped, $errors, $matchedInvoices);
    }

    public function syncAllActive(DateTimeImmutable $from, DateTimeImmutable $to): array
    {
        $reports = [];
        foreach ($this->connectionRepository->findActive() as $connection) {
            $connectionId = (int) $connection->getId();

            try {
                $reports[] = [
                    'connectionId' => $connectionId,
                    'result' => $this->syncConnection($connectionId, $from, $to),
                ];
            } catch (Throwable $e) {
                $this->logger->error('Bank statement sync failed for connection.', [
                    'connectionId' => $connectionId,
                    'error' => $e->getMessage(),
                ]);
                $reports[] = [
                    'connectionId' => $connectionId,
                    'result' => new BankStatementSyncResult(
                        BankSyncStatus::FAILED->value,
                        0,
                        0,
                        [$e->getMessage()],
                    ),
                ];
            }
        }

        return $reports;
    }

    /**
     * Импортирует операцию и пытается автоматически оплатить подходящий счёт.
     *
     * @return bool true, если операция закрыла (полностью или частично) счёт
     */
    private function importOperation(BankConnection $connection, BankOperationDto $operation): bool
    {
        $mapped = $this->mappingService->mapOperation($operation);
        $amount = abs($operation->getAmount());
        $walletId = $connection->getWalletId();
        $description = $this->mappingService->sanitize($operation->getPaymentPurpose(), 255);

        $transactionId = $this->database->transaction(
            function () use ($connection, $operation, $mapped, $amount, $walletId, $description): int {
                $transaction = $mapped->getTransactionType() === Transaction::TYPE_INCOME
                    ? $this->transactionService->createIncome(
                        $walletId,
                        $amount,
                        $operation->getDate(),
                        null,
                        $description,
                        null,
                        $mapped->getCounterpartyId(),
                        origin: TransactionOrigin::bank((int) $connection->getId()),
                        contactId: $mapped->getContactId(),
                    )
                    : $this->transactionService->createExpense(
                        $walletId,
                        $amount,
                        $operation->getDate(),
                        null,
                        $description,
                        null,
                        $mapped->getCounterpartyId(),
                        origin: TransactionOrigin::bank((int) $connection->getId()),
                        contactId: $mapped->getContactId(),
                    );

                // Категория проставляется автоматически по правилам категоризации
                // (у импортированной операции она всегда пустая).
                $this->categorizationService->apply($transaction);

                $transactionId = $transaction->getId();
                if ($transactionId === null) {
                    throw new RuntimeException('Failed to persist imported transaction.');
                }

                $this->importRepository->save(
                    new BankStatementImport($connection, $operation->getOperationId(), $transactionId),
                );

                return $transactionId;
            },
        );

        if ($mapped->getTransactionType() !== Transaction::TYPE_INCOME || $operation->getAmount() <= 0) {
            return false;
        }

        // Автоплатёж выполняем после фиксации импорта: сбой/неоднозначность
        // матчинга не должен откатывать созданную операцию и запись импорта.
        try {
            $match = $this->invoiceMatcher->matchAndRegister(
                $operation,
                $transactionId,
                $walletId,
                $mapped->getCounterpartyId(),
            );

            return $match !== null;
        } catch (Throwable $e) {
            $this->logger->warning('Bank operation invoice auto-match failed.', [
                'operationId' => $operation->getOperationId(),
                'transactionId' => $transactionId,
                'error' => $e->getMessage(),
            ]);

            return false;
        }
    }

    public function validatePeriod(DateTimeImmutable $from, DateTimeImmutable $to): void
    {
        $this->assertValidPeriod($from, $to);
    }

    private function assertValidPeriod(DateTimeImmutable $from, DateTimeImmutable $to): void
    {
        if ($to < $from) {
            throw BankInvalidPeriodException::forReversedRange($from, $to);
        }

        $now = new DateTimeImmutable();
        $minDate = $now
            ->modify('-' . self::MAX_AGE_YEARS . ' years')
            ->setTime(0, 0);

        if ($from < $minDate) {
            throw BankInvalidPeriodException::forTooOldRange(self::MAX_AGE_YEARS);
        }
    }

    private function saveLog(
        BankConnection $connection,
        string $status,
        DateTimeImmutable $from,
        DateTimeImmutable $to,
        int $operationsCount,
        ?string $errorMessage,
    ): void {
        $this->syncLogRepository->save(
            new BankSyncLog(
                $connection,
                self::SYNC_TYPE,
                $status,
                $from,
                $to,
                $operationsCount,
                $errorMessage,
            ),
        );
    }
}

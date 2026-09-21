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

namespace App\Module\SberStatement\Application\Service;

use App\Module\SberStatement\Domain\Entity\SberAccount;
use App\Module\SberStatement\Domain\Entity\SberStatementImport;
use App\Module\SberStatement\Domain\Entity\SberSyncLog;
use App\Module\SberStatement\Domain\Exception\SberAccountNotFoundException;
use App\Module\SberStatement\Domain\Exception\SberInvalidPeriodException;
use App\Module\SberStatement\Domain\Repository\SberAccountRepositoryInterface;
use App\Module\SberStatement\Domain\Repository\SberStatementImportRepositoryInterface;
use App\Module\SberStatement\Domain\Repository\SberSyncLogRepositoryInterface;
use App\Module\SberStatement\Domain\Service\SberAccessTokenProviderInterface;
use App\Module\SberStatement\Domain\Service\SberStatementFetcherInterface;
use App\Module\SberStatement\Domain\Service\SberStatementSyncServiceInterface;
use App\Module\SberStatement\Domain\Service\SberSyncResult;
use App\Module\Transaction\Domain\Entity\Transaction;
use App\Module\Transaction\Domain\Service\TransactionServiceInterface;
use App\Shared\Domain\Exception\SberAuthenticationException;
use DateInterval;
use DatePeriod;
use DateTimeImmutable;
use Psr\Log\LoggerInterface;
use Throwable;

final class SberStatementSyncService implements SberStatementSyncServiceInterface
{
    private const MAX_AGE_YEARS = 5;
    private const MAX_PAGES_PER_DAY = 1000;

    public function __construct(
        private readonly SberStatementFetcherInterface $fetcher,
        private readonly SberAccessTokenProviderInterface $tokenProvider,
        private readonly SberAccountRepositoryInterface $accountRepository,
        private readonly SberStatementImportRepositoryInterface $importRepository,
        private readonly SberSyncLogRepositoryInterface $syncLogRepository,
        private readonly SberStatementMappingService $mappingService,
        private readonly TransactionServiceInterface $transactionService,
        private readonly LoggerInterface $logger,
    ) {
    }

    public function syncAccount(
        int $sberAccountId,
        DateTimeImmutable $from,
        DateTimeImmutable $to,
    ): SberSyncResult {
        $account = $this->accountRepository->findById($sberAccountId);
        if ($account === null) {
            throw SberAccountNotFoundException::forId($sberAccountId);
        }

        $this->assertValidPeriod($from, $to);

        $token = $this->tokenProvider->getAccessToken();

        $imported = 0;
        $skipped = 0;
        $errors = [];

        $fromDay = $from->setTime(0, 0);
        $toDay = $to->setTime(0, 0)->modify('+1 day');
        $period = new DatePeriod($fromDay, new DateInterval('P1D'), $toDay);

        foreach ($period as $day) {
            try {
                $report = $this->syncDay($token, $account, $day);
                $imported += $report['imported'];
                $skipped += $report['skipped'];
            } catch (SberAuthenticationException $e) {
                $this->saveLog($account, SberSyncResult::STATUS_FAILED, $from, $to, $imported, $e->getMessage());
                throw $e;
            } catch (Throwable $e) {
                $errors[] = $day->format('Y-m-d') . ': ' . $e->getMessage();
                $this->logger->error(
                    'Sber day sync failed.',
                    ['date' => $day->format('Y-m-d'), 'error' => $e->getMessage()],
                );
            }
        }

        $status = $errors === []
            ? SberSyncResult::STATUS_SUCCESS
            : ($imported > 0 || $skipped > 0 ? SberSyncResult::STATUS_PARTIAL : SberSyncResult::STATUS_FAILED);

        $this->saveLog(
            $account,
            $status,
            $from,
            $to,
            $imported,
            $errors === [] ? null : implode("\n", $errors),
        );

        return new SberSyncResult($status, $imported, $skipped, $errors);
    }

    public function syncAllActive(DateTimeImmutable $from, DateTimeImmutable $to): array
    {
        $reports = [];
        foreach ($this->accountRepository->findActive() as $account) {
            $accountId = (int) $account->getId();
            $reports[] = [
                'accountId' => $accountId,
                'result' => $this->syncAccount($accountId, $from, $to),
            ];
        }

        return $reports;
    }

    /**
     * Синхронизирует один день выписки (со всеми страницами пагинации).
     *
     * @return array{imported: int, skipped: int}
     */
    private function syncDay(string $token, SberAccount $account, DateTimeImmutable $day): array
    {
        $imported = 0;
        $skipped = 0;
        $page = 1;
        $accountId = (int) $account->getId();

        do {
            $statementPage = $this->fetcher->fetchTransactions(
                $token,
                $account->getAccountNumber(),
                $day,
                $page,
            );

            foreach ($statementPage->operations() as $operation) {
                if ($this->importRepository->exists($accountId, $operation->getOperationId())) {
                    ++$skipped;
                    continue;
                }

                $mapped = $this->mappingService->mapOperation($operation);

                $transaction = $mapped->getTransactionType() === Transaction::TYPE_INCOME
                    ? $this->transactionService->createIncome(
                        (int) $account->getWallet()->getId(),
                        abs($operation->getAmount()),
                        $operation->getDate(),
                        null,
                        $this->mappingService->sanitize($operation->getPaymentPurpose()),
                        null,
                        $mapped->getCounterparty(),
                        $mapped->getSberCorrespondentId(),
                    )
                    : $this->transactionService->createExpense(
                        (int) $account->getWallet()->getId(),
                        abs($operation->getAmount()),
                        $operation->getDate(),
                        null,
                        $this->mappingService->sanitize($operation->getPaymentPurpose()),
                        null,
                        $mapped->getCounterparty(),
                        $mapped->getSberCorrespondentId(),
                    );

                $transactionId = $transaction->getId();
                if ($transactionId === null) {
                    throw new \RuntimeException('Failed to persist imported transaction.');
                }

                $this->importRepository->save(
                    new SberStatementImport($account, $operation->getOperationId(), $transactionId),
                );

                ++$imported;
            }

            ++$page;
        } while ($statementPage->hasNext() && $page <= self::MAX_PAGES_PER_DAY);

        return ['imported' => $imported, 'skipped' => $skipped];
    }

    private function assertValidPeriod(DateTimeImmutable $from, DateTimeImmutable $to): void
    {
        if ($to < $from) {
            throw SberInvalidPeriodException::forReversedRange($from, $to);
        }

        $now = new DateTimeImmutable();
        $minDate = $now
            ->setDate((int) $now->format('Y') - self::MAX_AGE_YEARS, 1, 1)
            ->setTime(0, 0);

        if ($from < $minDate) {
            throw SberInvalidPeriodException::forTooOldRange();
        }
    }

    private function saveLog(
        SberAccount $account,
        string $status,
        DateTimeImmutable $from,
        DateTimeImmutable $to,
        int $operationsCount,
        ?string $errorMessage,
    ): void {
        $this->syncLogRepository->save(
            new SberSyncLog($account, $status, $from, $to, $operationsCount, $errorMessage),
        );
    }
}
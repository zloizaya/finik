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

namespace App\Module\Counterparty\Application\Service;

use App\Module\Audit\Domain\Enum\AuditAction;
use App\Module\Audit\Domain\Service\AuditServiceInterface;
use App\Module\Counterparty\Domain\Entity\Counterparty;
use App\Module\Counterparty\Domain\Exception\CounterpartyNotFoundException;
use App\Module\Counterparty\Domain\Exception\CounterpartyValidationException;
use App\Module\Counterparty\Domain\Repository\CounterpartyRepositoryInterface;
use App\Module\Counterparty\Domain\Service\ReconciliationStatementServiceInterface;
use App\Module\Transaction\Domain\Entity\Transaction;
use App\Module\Transaction\Domain\Repository\TransactionRepositoryInterface;
use App\Module\Wallet\Domain\Repository\WalletRepositoryInterface;
use DateTimeImmutable;

use function abs;
use function array_unique;
use function array_values;
use function count;
use function sprintf;
use function usort;

/**
 * Акт сверки взаиморасчётов с контрагентом.
 *
 * В расчёт входят только доходные и расходные операции; переводы между
 * кошельками исключены. Суммы — в копейках, валюта строки — валюта кошелька.
 */
final readonly class ReconciliationStatementService implements ReconciliationStatementServiceInterface
{
    private const MAX_PERIOD_DAYS = 731;

    public function __construct(
        private CounterpartyRepositoryInterface $counterpartyRepository,
        private TransactionRepositoryInterface $transactionRepository,
        private WalletRepositoryInterface $walletRepository,
        private AuditServiceInterface $auditService,
    ) {
    }

    public function statement(int $counterpartyId, string $from, string $to): array
    {
        $counterparty = $this->counterpartyRepository->findById($counterpartyId);
        if ($counterparty === null) {
            throw CounterpartyNotFoundException::forId($counterpartyId);
        }

        $fromDate = $this->parseDate($from);
        $toDate = $this->parseDate($to);
        if ($fromDate > $toDate) {
            throw CounterpartyValidationException::invalidPeriod($from, $to);
        }
        if ($fromDate->diff($toDate)->days > self::MAX_PERIOD_DAYS) {
            throw CounterpartyValidationException::periodTooLong();
        }

        $transactions = $this->transactionRepository->findByCounterparty($counterpartyId);
        usort($transactions, static function (Transaction $a, Transaction $b): int {
            return [$a->getDate(), (int) $a->getId()] <=> [$b->getDate(), (int) $b->getId()];
        });

        $opening = 0;
        $income = 0;
        $expense = 0;
        $rows = [];
        $running = 0;
        $currencies = [];

        foreach ($transactions as $transaction) {
            if ($transaction->getTransferGroupId() !== null) {
                continue;
            }

            $signed = $this->signedAmount($transaction);
            $currency = ($this->walletRepository->findById($transaction->getWalletId())?->getCurrency() ?? "RUB");
            $currencies[$currency] = true;

            if ($transaction->getDate() < $fromDate) {
                $opening += $signed;
                continue;
            }
            if ($transaction->getDate() > $toDate) {
                continue;
            }

            if ($signed > 0) {
                $income += $signed;
            } else {
                $expense += abs($signed);
            }
            $running += $signed;
            $rows[] = [
                'transactionId' => $transaction->getId(),
                'date' => $transaction->getDate()->format('Y-m-d'),
                'type' => $transaction->getType(),
                'amount' => $signed,
                'currency' => $currency,
                'originalAmount' => abs($transaction->getAmount()),
                'description' => $transaction->getDescription(),
                'counterpartyName' => $counterparty->getName(),
                'runningBalance' => $opening + $running,
            ];
        }

        $warnings = [];
        if (count($currencies) > 1) {
            $warnings[] = 'Statement contains transactions in multiple currencies; amounts are not converted.';
        }

        $closing = $opening + $running;
        $statement = [
            'counterparty' => [
                'id' => $counterparty->getId(),
                'name' => $counterparty->getName(),
                'inn' => $counterparty->getInn(),
            ],
            'period' => ['from' => $fromDate->format('Y-m-d'), 'to' => $toDate->format('Y-m-d')],
            'openingBalance' => $opening,
            'closingBalance' => $closing,
            'rows' => $rows,
            'totals' => [
                'income' => $income,
                'expense' => $expense,
                'net' => $income - $expense,
            ],
            'warnings' => $warnings,
        ];

        $this->auditService->log(
            'counterparty',
            (string) $counterpartyId,
            AuditAction::Update,
            null,
            ['action' => 'reconciliation-statement', 'from' => $from, 'to' => $to],
        );

        return $statement;
    }

    private function signedAmount(Transaction $transaction): int
    {
        return $transaction->getType() === 'income'
            ? abs($transaction->getAmount())
            : -abs($transaction->getAmount());
    }

    private function parseDate(string $value): DateTimeImmutable
    {
        $date = DateTimeImmutable::createFromFormat('!Y-m-d', $value);
        if ($date === false || $date->format('Y-m-d') !== $value) {
            throw new CounterpartyValidationException(sprintf('Invalid date "%s". Expected YYYY-MM-DD.', $value));
        }

        return $date;
    }
}

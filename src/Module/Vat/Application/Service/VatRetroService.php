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

namespace App\Module\Vat\Application\Service;

use App\Module\Category\Domain\Repository\CategoryRepositoryInterface;
use App\Module\Counterparty\Domain\Entity\Counterparty;
use App\Module\Counterparty\Domain\Repository\CounterpartyRepositoryInterface;
use App\Module\Settings\Domain\Service\SettingsServiceInterface;
use App\Module\Transaction\Domain\Entity\Transaction;
use App\Module\Transaction\Domain\Repository\TransactionRepositoryInterface;
use App\Module\Wallet\Domain\Repository\WalletRepositoryInterface;
use App\Module\Transaction\Domain\Service\TransactionServiceInterface;
use App\Module\Transaction\Domain\ValueObject\VatRetroCandidateRow;
use App\Module\Vat\Domain\Service\VatRetroServiceInterface;
use App\Module\Vat\Domain\ValueObject\VatRetroApplyResult;
use App\Module\Vat\Domain\ValueObject\VatRetroReport;
use App\Module\Vat\Domain\ValueObject\VatRetroRules;
use App\Module\Vat\Domain\ValueObject\VatRetroSuggestion;
use DateTimeImmutable;
use InvalidArgumentException;
use Throwable;

/**
 * Ретро-разбор НДС: dry-run по SQL-строкам (без гидратации периода)
 * и точечное применение к выбранным операциям.
 */
final readonly class VatRetroService implements VatRetroServiceInterface
{
    public function __construct(
        private TransactionRepositoryInterface $transactionRepository,
        private TransactionServiceInterface $transactionService,
        private CounterpartyRepositoryInterface $counterpartyRepository,
        private CategoryRepositoryInterface $categoryRepository,
        private WalletRepositoryInterface $walletRepository,
        private SettingsServiceInterface $settingsService,
        private VatRetroAnalyzer $analyzer,
    ) {
    }

    public function analyze(DateTimeImmutable $from, DateTimeImmutable $to): VatRetroReport
    {
        $this->assertPeriod($from, $to);

        $rules = VatRetroRules::fromArray($this->settingsService->getVatRetroRules());

        // +1 строка: по ней видно, что период обрезан лимитом.
        $rows = $this->transactionRepository->findVatRetroCandidates($from, $to, self::ANALYZE_LIMIT + 1);

        $truncated = count($rows) > self::ANALYZE_LIMIT;

        if ($truncated) {
            $rows = array_slice($rows, 0, self::ANALYZE_LIMIT);
        }

        $suggestions = [];
        $suggested = 0;
        $unchanged = 0;
        $noRule = 0;

        foreach ($rows as $row) {
            $match = $this->analyzer->match($row, $rules);

            if ($match === null) {
                ++$noRule;

                continue;
            }

            if ($match->rate === $row->currentRate && $match->included === $row->currentIncluded) {
                ++$unchanged;

                continue;
            }

            $suggestions[] = new VatRetroSuggestion(
                transactionId: $row->id,
                date: $row->date,
                amount: $row->amount,
                description: $row->description,
                currentRate: $row->currentRate,
                currentIncluded: $row->currentIncluded,
                suggestedRate: $match->rate,
                suggestedIncluded: $match->included,
                confidence: $match->confidence,
                matchedRule: $match->source,
                reason: $match->reason,
            );
            ++$suggested;
        }

        return new VatRetroReport(
            suggestions: $suggestions,
            total: count($rows),
            suggested: $suggested,
            unchanged: $unchanged,
            noRule: $noRule,
            truncated: $truncated,
        );
    }

    public function apply(array $transactionIds): VatRetroApplyResult
    {
        if (count($transactionIds) > self::APPLY_LIMIT) {
            throw new InvalidArgumentException(
                sprintf('Too many transaction ids: %d (max %d).', count($transactionIds), self::APPLY_LIMIT),
            );
        }

        $rules = VatRetroRules::fromArray($this->settingsService->getVatRetroRules());

        $applied = 0;
        $skipped = 0;
        /** @var list<array{transactionId: int, message: string}> $errors */
        $errors = [];

        // Кэш реквизитов: в батче контрагенты повторяются.
        /** @var array<int, ?Counterparty> $counterparties */
        $counterparties = [];

        foreach ($transactionIds as $transactionId) {
            $transaction = $this->transactionService->findById($transactionId);

            if ($transaction === null) {
                $errors[] = ['transactionId' => $transactionId, 'message' => 'Transaction not found.'];

                continue;
            }

            if ($transaction->getType() === 'transfer') {
                $errors[] = ['transactionId' => $transactionId, 'message' => 'Transfer cannot have VAT.'];

                continue;
            }

            $match = $this->analyzer->match(
                $this->candidateFromEntity($transaction, $counterparties),
                $rules,
            );

            if ($match === null) {
                ++$skipped;

                continue;
            }

            if ($match->rate === $transaction->getVatRate() && $match->included === $transaction->isVatIncluded()) {
                ++$skipped;

                continue;
            }

            try {
                $this->transactionService->update(
                    $transactionId,
                    vatRate: $match->rate,
                    vatIncluded: $match->included,
                );
                ++$applied;
            } catch (Throwable $exception) {
                // Ошибка одного элемента не прерывает батч.
                $errors[] = ['transactionId' => $transactionId, 'message' => $exception->getMessage()];
            }
        }

        return new VatRetroApplyResult(applied: $applied, skipped: $skipped, errors: $errors);
    }

    /**
     * @param array<int, ?Counterparty> $counterparties Кэш по id (by-ref)
     */
    private function candidateFromEntity(
        Transaction $transaction,
        array &$counterparties,
    ): VatRetroCandidateRow {
        $counterpartyId = $transaction->getCounterpartyId();

        if ($counterpartyId !== null && !array_key_exists($counterpartyId, $counterparties)) {
            $counterparties[$counterpartyId] = $this->counterpartyRepository->findById($counterpartyId);
        }

        $counterparty = $counterpartyId !== null ? ($counterparties[$counterpartyId] ?? null) : null;
        $categoryId = $transaction->getCategoryId();
        $category = $categoryId === null ? null : $this->categoryRepository->findById($categoryId);

        return new VatRetroCandidateRow(
            id: (int) $transaction->getId(),
            type: $transaction->getType(),
            date: $transaction->getDate()->format('Y-m-d'),
            amount: $transaction->getAmount(),
            currency: ($this->walletRepository->findById($transaction->getWalletId())?->getCurrency() ?? "RUB"),
            description: $transaction->getDescription(),
            currentRate: $transaction->getVatRate(),
            currentIncluded: $transaction->isVatIncluded(),
            counterpartyId: $counterpartyId,
            counterpartyName: $counterparty?->getName(),
            counterpartyInn: $counterparty?->getInn(),
            categoryId: $category?->getId(),
            categoryName: $category?->getName(),
        );
    }

    private function assertPeriod(DateTimeImmutable $from, DateTimeImmutable $to): void
    {
        if ($from > $to) {
            throw new InvalidArgumentException('Period start must not be after end.');
        }

        if (($to->getTimestamp() - $from->getTimestamp()) > self::MAX_PERIOD_DAYS * 86400) {
            throw new InvalidArgumentException(
                sprintf('Period too long: max %d days.', self::MAX_PERIOD_DAYS),
            );
        }
    }
}

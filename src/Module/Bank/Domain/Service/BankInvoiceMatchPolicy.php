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

namespace App\Module\Bank\Domain\Service;

use function count;
use function in_array;
use function preg_match;
use function strtoupper;
use function trim;

/**
 * Правила автоматического сопоставления входящей банковской операции со счётом.
 *
 * Счёт подходит, только если одновременно выполнены условия:
 *  - статус sent / partially_paid / overdue (черновики, оплаченные и отменённые
 *    не трогаем);
 *  - счёт выставлен (kind = receivable — входящая оплата закрывает дебиторку);
 *  - номер счёта встречается в назначении платежа как отдельный токен;
 *  - валюта операции совпадает с валютой счёта (пустая валюта = RUB);
 *  - контрагент подтверждён: при наличии корректного ИНН плательщика ИНН
 *    контрагента счёта должен совпасть; без ИНН — должен совпасть
 *    counterpartyId, вычисленный маппингом операции;
 *  - сумма операции не превышает остаток по счёту и покрывает его полностью
 *    или частично (переплату не разносим автоматически).
 *
 * Если подходит больше одного счёта, возвращается null: неоднозначность
 * лучше оставить бухгалтеру, чем оплатить не тот счёт.
 */
final readonly class BankInvoiceMatchPolicy
{
    /** Статусы InvoiceStatus, доступные для автоматической оплаты. */
    private const ELIGIBLE_STATUSES = ['sent', 'partially_paid', 'overdue'];

    private const RECEIVABLE_KIND = 'receivable';

    public function __construct(
        private InvoiceNumberMatcher $numberMatcher,
    ) {
    }

    /**
     * @param list<BankInvoiceCandidate> $candidates
     */
    public function select(
        ?string $paymentPurpose,
        int $amount,
        string $operationCurrency,
        ?int $operationCounterpartyId,
        ?string $operationInn,
        array $candidates,
    ): ?BankInvoiceCandidate {
        if ($amount <= 0 || $paymentPurpose === null || trim($paymentPurpose) === '') {
            return null;
        }

        $normalizedOperationCurrency = $this->normalizeCurrency($operationCurrency);
        $normalizedOperationInn = $this->normalizeInn($operationInn);

        $matches = [];

        foreach ($candidates as $candidate) {
            if (!in_array($candidate->getStatus(), self::ELIGIBLE_STATUSES, true)) {
                continue;
            }
            if ($candidate->getKind() !== self::RECEIVABLE_KIND) {
                continue;
            }
            if ($candidate->getCounterpartyId() === null) {
                continue;
            }
            if (!$this->numberMatcher->appearsIn($candidate->getNumber(), $paymentPurpose)) {
                continue;
            }
            if ($this->normalizeCurrency($candidate->getCurrency()) !== $normalizedOperationCurrency) {
                continue;
            }
            if (!$this->counterpartyMatches($candidate, $operationCounterpartyId, $normalizedOperationInn)) {
                continue;
            }

            $outstanding = $candidate->getOutstanding();
            if ($outstanding <= 0 || $amount > $outstanding) {
                continue;
            }

            $matches[] = $candidate;
        }

        return count($matches) === 1 ? $matches[0] : null;
    }

    public function normalizeCurrency(string $currency, string $fallback = 'RUB'): string
    {
        $normalized = strtoupper(trim($currency));
        if ($normalized === '') {
            $normalized = strtoupper(trim($fallback));
        }
        if ($normalized === '') {
            $normalized = 'RUB';
        }

        return $normalized === 'RUR' ? 'RUB' : $normalized;
    }

    public function normalizeInn(?string $inn): ?string
    {
        if ($inn === null) {
            return null;
        }

        $trimmed = trim($inn);
        if ($trimmed === '') {
            return null;
        }

        return preg_match('/^[0-9]{10}([0-9]{2})?$/', $trimmed) === 1 ? $trimmed : null;
    }

    private function counterpartyMatches(
        BankInvoiceCandidate $candidate,
        ?int $operationCounterpartyId,
        ?string $operationInn,
    ): bool {
        if ($candidate->getCounterpartyId() === null) {
            return false;
        }

        // У операции есть валидный ИНН — он должен совпасть с ИНН
        // контрагента счёта (отсутствие ИНН у счёта не подтверждает плательщика).
        if ($operationInn !== null) {
            $candidateInn = $this->normalizeInn($candidate->getCounterpartyInn());

            return $candidateInn !== null && $candidateInn === $operationInn;
        }

        // Без ИНН доверяем только однозначной привязке из маппинга операции.
        return $operationCounterpartyId !== null
            && $operationCounterpartyId === $candidate->getCounterpartyId();
    }
}

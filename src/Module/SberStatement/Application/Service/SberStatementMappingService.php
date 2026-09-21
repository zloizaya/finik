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

use App\Module\SberCorrespondent\Domain\Entity\SberCorrespondent;
use App\Module\SberCorrespondent\Domain\Repository\SberCorrespondentRepositoryInterface;
use App\Module\SberStatement\Domain\Exception\SberInvalidOperationException;
use App\Module\SberStatement\Domain\Service\SberMappedOperation;
use App\Module\SberStatement\Domain\Service\SberOperation;
use App\Module\Transaction\Domain\Entity\Transaction;

/**
 * Маппинг операции Sber в транзакцию Finik.
 *
 * Направление определяется знаком суммы: дебет (расход) → expense,
 * кредит (доход) → income. Категория не проставляется автоматически
 * (нужна ручная классификация или будущий движок правил).
 */
final readonly class SberStatementMappingService
{
    public function __construct(
        private SberCorrespondentRepositoryInterface $correspondentRepository,
    ) {
    }

    public function mapOperation(SberOperation $operation): SberMappedOperation
    {
        $amount = $operation->getAmount();

        if ($amount > 0) {
            $type = Transaction::TYPE_INCOME;
        } elseif ($amount < 0) {
            $type = Transaction::TYPE_EXPENSE;
        } else {
            throw SberInvalidOperationException::forZeroAmount($operation->getOperationId());
        }

        $counterparty = $type === Transaction::TYPE_EXPENSE
            ? $operation->getRecipientName()
            : $operation->getPayerName();

        $inn = $type === Transaction::TYPE_EXPENSE
            ? $operation->getRecipientInn()
            : $operation->getPayerInn();

        $sberCorrespondent = $this->resolveCorrespondent($inn, $counterparty);

        $resolvedCounterparty = $sberCorrespondent?->getName() ?? $counterparty;

        return new SberMappedOperation(
            $operation,
            $type,
            $resolvedCounterparty !== null ? $this->sanitize($resolvedCounterparty) : null,
            $sberCorrespondent?->getId(),
        );
    }

    /**
     * Очищает произвольный текст от переводов строк и схлопывает множественные пробелы.
     */
    public function sanitize(?string $value): ?string
    {
        if ($value === null) {
            return null;
        }

        $value = str_replace(["\r", "\n"], ' ', $value);
        $value = preg_replace('/\s+/u', ' ', $value);
        $value = trim($value ?? '');

        return $value === '' ? null : $value;
    }

    private function resolveCorrespondent(?string $inn, ?string $name): ?SberCorrespondent
    {
        $trimmedInn = $inn !== null ? trim($inn) : '';
        if ($trimmedInn !== '') {
            $found = $this->correspondentRepository->findByInn($trimmedInn);
            if ($found !== null) {
                return $found;
            }
        }

        return $this->correspondentRepository->findByName($name);
    }
}
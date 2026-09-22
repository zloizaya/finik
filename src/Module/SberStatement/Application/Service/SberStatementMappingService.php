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

use App\Module\Counterparty\Domain\Entity\Counterparty;
use App\Module\Counterparty\Domain\Repository\CounterpartyRepositoryInterface;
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
 *
 * Контрагент операции резолвится в справочнике Counterparty; если его ещё
 * нет — запись создаётся из реквизитов операции (наименование/ИНН).
 */
final readonly class SberStatementMappingService
{
    public function __construct(
        private CounterpartyRepositoryInterface $counterpartyRepository,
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

        $name = $type === Transaction::TYPE_EXPENSE
            ? $operation->getRecipientName()
            : $operation->getPayerName();

        $inn = $type === Transaction::TYPE_EXPENSE
            ? $operation->getRecipientInn()
            : $operation->getPayerInn();

        $name = $this->sanitize($name);

        $counterpartyId = $this->resolveOrCreateCounterparty($inn, $name);

        return new SberMappedOperation($operation, $type, $counterpartyId);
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

    private function resolveOrCreateCounterparty(?string $inn, ?string $name): ?int
    {
        if ($inn === null && $name === null) {
            return null;
        }

        $existing = $this->counterpartyRepository->resolveForOperation($inn, $name);
        if ($existing !== null) {
            return $existing->getId();
        }

        $counterparty = new Counterparty(null, $name, $inn);
        $this->counterpartyRepository->save($counterparty);

        return $counterparty->getId();
    }
}

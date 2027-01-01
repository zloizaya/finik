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

use App\Module\Bank\Domain\Exception\BankInvalidOperationException;
use App\Module\Bank\Domain\Service\BankMappedOperation;
use App\Module\Bank\Domain\Service\BankOperationDto;
use App\Module\Bank\Domain\Service\BankPartyClassifier;
use App\Module\Contact\Domain\Repository\ContactRepositoryInterface;
use App\Module\Contact\Domain\Service\ContactServiceInterface;
use App\Module\Counterparty\Domain\Entity\Counterparty;
use App\Module\Counterparty\Domain\Repository\CounterpartyRepositoryInterface;
use App\Module\Transaction\Domain\Entity\Transaction;

use function mb_strlen;
use function mb_substr;
use function preg_match;
use function preg_replace;
use function str_replace;
use function trim;

/**
 * Маппинг банковской операции в транзакцию Finik.
 *
 * Направление определяется знаком суммы: дебет (расход) → expense,
 * кредит (доход) → income. Категория не проставляется автоматически
 * (нужна ручная классификация или будущий движок правил).
 *
 * Юридические лица и ИП резолвятся в справочнике Counterparty; физические
 * лица — в справочнике Contact. Если записи ещё нет, она создаётся из
 * реквизитов операции (наименование/ИНН).
 */
final readonly class BankStatementMappingService
{
    public function __construct(
        private CounterpartyRepositoryInterface $counterpartyRepository,
        private BankPartyClassifier $partyClassifier,
        private ContactRepositoryInterface $contactRepository,
        private ContactServiceInterface $contactService,
    ) {
    }

    public function mapOperation(BankOperationDto $operation): BankMappedOperation
    {
        $amount = $operation->getAmount();

        if ($amount > 0) {
            $type = Transaction::TYPE_INCOME;
        } elseif ($amount < 0) {
            $type = Transaction::TYPE_EXPENSE;
        } else {
            throw BankInvalidOperationException::forZeroAmount($operation->getOperationId());
        }

        $name = $type === Transaction::TYPE_EXPENSE
            ? $operation->getRecipientName()
            : $operation->getPayerName();

        $inn = $type === Transaction::TYPE_EXPENSE
            ? $operation->getRecipientInn()
            : $operation->getPayerInn();

        $name = $this->sanitize($name, 500);
        $inn = $this->normalizeInn($inn);

        if ($this->partyClassifier->isLegalEntity($name, $inn)) {
            $counterpartyId = $this->resolveOrCreateCounterparty($inn, $name);

            return new BankMappedOperation($type, $counterpartyId);
        }

        $contactId = $this->resolveOrCreateContact($name);

        return new BankMappedOperation($type, null, $contactId);
    }

    /**
     * Очищает произвольный текст от переводов строк и схлопывает множественные пробелы.
     */
    public function sanitize(?string $value, ?int $maxLength = null): ?string
    {
        if ($value === null) {
            return null;
        }

        $value = str_replace(["\r", "\n"], ' ', $value);
        $value = preg_replace('/\s+/u', ' ', $value);
        $value = trim($value ?? '');

        if ($maxLength !== null && $maxLength > 0) {
            $value = mb_substr($value, 0, $maxLength);
        }

        return $value === '' ? null : $value;
    }

    /**
     * Пустой или некорректный ИНН не должен нарушать CHECK-ограничение БД.
     */
    private function normalizeInn(?string $inn): ?string
    {
        if ($inn === null) {
            return null;
        }

        $inn = trim($inn);
        if ($inn === '') {
            return null;
        }

        return preg_match('/^[0-9]{10}([0-9]{2})?$/', $inn) === 1 ? $inn : null;
    }

    private function resolveOrCreateContact(?string $name): ?int
    {
        if ($name === null) {
            return null;
        }

        // Контакт валидирует ФИО минимум из двух символов; короткие/пустые
        // наименования банковских операций просто не создают карточку.
        $fullName = trim(mb_substr($name, 0, 255));
        if (mb_strlen($fullName) < 2) {
            return null;
        }

        $existing = $this->contactRepository->findByFullName($fullName);
        if ($existing !== null) {
            return $existing->getId();
        }

        $contact = $this->contactService->create($fullName);

        return $contact->getId();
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
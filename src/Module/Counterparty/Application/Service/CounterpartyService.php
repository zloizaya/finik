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

use App\Module\Counterparty\Domain\Entity\Counterparty;
use App\Module\Counterparty\Domain\Exception\CounterpartyNotFoundException;
use App\Module\Counterparty\Domain\Repository\CounterpartyRepositoryInterface;
use App\Module\Counterparty\Domain\Service\CounterpartyServiceInterface;

use function trim;

final class CounterpartyService implements CounterpartyServiceInterface
{
    public function __construct(
        private readonly CounterpartyRepositoryInterface $counterpartyRepository,
    ) {
    }

    public function create(
        string $name,
        ?string $inn = null,
        ?string $kpp = null,
        ?string $ogrn = null,
        ?string $accountNumber = null,
        ?string $bankName = null,
        ?string $bik = null,
        ?string $correspondentAccount = null,
        bool $isCustomer = false,
        bool $isSupplier = false,
        ?int $creditLimit = null,
        ?int $paymentTermDays = null,
        ?string $notes = null,
    ): Counterparty {
        $counterparty = new Counterparty(
            null,
            trim($name),
            $this->nullableOrNull($inn),
            $this->nullableOrNull($kpp),
            $this->nullableOrNull($ogrn),
            $this->nullableOrNull($accountNumber),
            $this->nullableOrNull($bankName),
            $this->nullableOrNull($bik),
            $this->nullableOrNull($correspondentAccount),
            null,
            null,
            $isCustomer,
            $isSupplier,
            $creditLimit,
            $paymentTermDays,
            $this->nullableOrNull($notes),
        );
        $this->counterpartyRepository->save($counterparty);

        return $counterparty;
    }

    public function search(string $search, int $limit, int $offset, ?string $role = null): array
    {
        return $this->counterpartyRepository->search($search, $limit, $offset, $role);
    }

    public function findById(int $id): ?Counterparty
    {
        return $this->counterpartyRepository->findById($id);
    }

    public function update(int $id, array $fields): Counterparty
    {
        $counterparty = $this->counterpartyRepository->findById($id);

        if ($counterparty === null) {
            throw CounterpartyNotFoundException::forId($id);
        }

        $setters = [
            'name' => 'changeName',
            'inn' => 'changeInn',
            'kpp' => 'changeKpp',
            'ogrn' => 'changeOgrn',
            'accountNumber' => 'changeAccountNumber',
            'bankName' => 'changeBankName',
            'bik' => 'changeBik',
            'correspondentAccount' => 'changeCorrespondentAccount',
            'creditLimit' => 'changeCreditLimit',
            'paymentTermDays' => 'changePaymentTermDays',
            'notes' => 'changeNotes',
        ];

        foreach ($setters as $field => $setter) {
            if (\array_key_exists($field, $fields)) {
                $value = $fields[$field];
                $counterparty->{$setter}(\is_string($value) ? $this->nullableOrNull($value) : $value);
            }
        }

        if (\array_key_exists('isCustomer', $fields) || \array_key_exists('isSupplier', $fields)) {
            $counterparty->changeRoles(
                (bool) ($fields['isCustomer'] ?? $counterparty->isCustomer()),
                (bool) ($fields['isSupplier'] ?? $counterparty->isSupplier()),
            );
        }

        $this->counterpartyRepository->save($counterparty);

        return $counterparty;
    }

    private function nullableOrNull(?string $value): ?string
    {
        if ($value === null) {
            return null;
        }

        $trimmed = trim($value);

        return $trimmed === '' ? null : $trimmed;
    }
}
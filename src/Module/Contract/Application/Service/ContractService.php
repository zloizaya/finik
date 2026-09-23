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

namespace App\Module\Contract\Application\Service;

use App\Module\Contract\Domain\Entity\Contract;
use App\Module\Contract\Domain\Enum\ContractStatus;
use App\Module\Contract\Domain\Exception\ContractCannotBeTerminatedException;
use App\Module\Contract\Domain\Exception\ContractInvalidPeriodException;
use App\Module\Contract\Domain\Exception\ContractNotFoundException;
use App\Module\Contract\Domain\Exception\ContractNumberAlreadyExistsException;
use App\Module\Contract\Domain\Repository\ContractRepositoryInterface;
use App\Module\Contract\Domain\Service\ContractServiceInterface;
use DateTimeImmutable;

use function array_key_exists;
use function in_array;

final class ContractService implements ContractServiceInterface
{
    public function __construct(
        private readonly ContractRepositoryInterface $contractRepository,
    ) {
    }

    public function findAll(?int $counterpartyId = null, ?string $status = null, ?int $expiringDays = null): array
    {
        return $this->contractRepository->findAll($counterpartyId, $status, $expiringDays);
    }

    public function findById(int $id): ?Contract
    {
        return $this->contractRepository->findById($id);
    }

    public function findByCounterparty(int $counterpartyId): array
    {
        return $this->contractRepository->findByCounterparty($counterpartyId);
    }

    public function create(
        string $number,
        int $counterpartyId,
        DateTimeImmutable $signedAt,
        DateTimeImmutable $validFrom,
        ?DateTimeImmutable $validTo,
        ?int $amount,
        string $currency,
        string $subject,
        ?string $description,
    ): Contract {
        $this->assertValidPeriod($validFrom, $validTo);
        if ($amount !== null && $amount <= 0) {
            throw new \InvalidArgumentException('Contract amount must be positive.');
        }
        if ($this->contractRepository->existsNumber($counterpartyId, $number)) {
            throw ContractNumberAlreadyExistsException::forNumber($number);
        }

        $contract = new Contract(
            number: trim($number),
            counterpartyId: $counterpartyId,
            signedAt: $signedAt,
            validFrom: $validFrom,
            validTo: $validTo,
            amount: $amount,
            currency: strtoupper(trim($currency)),
            subject: trim($subject),
            description: $this->nullableOrNull($description),
        );
        $this->contractRepository->save($contract);

        return $contract;
    }

    public function update(int $id, array $fields): Contract
    {
        $contract = $this->requireContract($id);

        if (array_key_exists('number', $fields)) {
            $number = trim((string) $fields['number']);
            if ($this->contractRepository->existsNumber($contract->getCounterpartyId(), $number, $id)) {
                throw ContractNumberAlreadyExistsException::forNumber($number);
            }
            $contract->changeNumber($number);
        }

        $signedAt = $contract->getSignedAt();
        $validFrom = $contract->getValidFrom();
        $validTo = $contract->getValidTo();

        $start = $this->makeDate($fields['validFrom'] ?? null);
        if ($start !== null) {
            $validFrom = $start;
        }
        $end = $this->makeDate($fields['validTo'] ?? null);
        if ($fields['validTo'] === null && array_key_exists('validTo', $fields)) {
            $validTo = null;
        } elseif ($end !== null) {
            $validTo = $end;
        }

        $signed = $this->makeDate($fields['signedAt'] ?? null);
        if ($signed !== null) {
            $signedAt = $signed;
        }

        $this->assertValidPeriod($validFrom, $validTo);

        $amount = array_key_exists('amount', $fields)
            ? ($fields['amount'] === null ? null : (int) $fields['amount'])
            : $contract->getAmount();
        if ($amount !== null && $amount <= 0) {
            throw new \InvalidArgumentException('Contract amount must be positive.');
        }

        $currency = array_key_exists('currency', $fields)
            ? strtoupper(trim((string) $fields['currency']))
            : $contract->getCurrency();
        $subject = array_key_exists('subject', $fields)
            ? trim((string) $fields['subject'])
            : $contract->getSubject();
        $description = array_key_exists('description', $fields)
            ? $this->nullableOrNull($fields['description'])
            : $contract->getDescription();

        $contract->changeDetails($signedAt, $validFrom, $validTo, $amount, $currency, $subject, $description);
        $this->contractRepository->save($contract);

        return $contract;
    }

    public function activate(int $id): Contract
    {
        $contract = $this->requireContract($id);

        if (in_array($contract->getStatus(), [ContractStatus::TERMINATED->value], true)) {
            throw ContractCannotBeTerminatedException::create();
        }

        $contract->activate();
        $this->contractRepository->save($contract);

        return $contract;
    }

    public function terminate(int $id): Contract
    {
        $contract = $this->requireContract($id);

        if (!in_array($contract->getStatus(), [ContractStatus::ACTIVE->value, ContractStatus::EXPIRED->value], true)) {
            throw ContractCannotBeTerminatedException::create();
        }

        $contract->terminate();
        $this->contractRepository->save($contract);

        return $contract;
    }

    public function changeStatus(int $id, ContractStatus $status): Contract
    {
        $contract = $this->requireContract($id);

        $contract->changeStatus($status);
        $this->contractRepository->save($contract);

        return $contract;
    }

    public function delete(int $id): void
    {
        $contract = $this->requireContract($id);
        $this->contractRepository->delete($contract);
    }

    private function assertValidPeriod(DateTimeImmutable $validFrom, ?DateTimeImmutable $validTo): void
    {
        if ($validTo !== null && $validFrom >= $validTo) {
            throw ContractInvalidPeriodException::create();
        }
    }

    private function requireContract(int $id): Contract
    {
        $contract = $this->contractRepository->findById($id);
        if ($contract === null) {
            throw ContractNotFoundException::forId($id);
        }

        return $contract;
    }

    private function makeDate(mixed $value): ?DateTimeImmutable
    {
        if ($value === null || $value === '') {
            return null;
        }

        return new DateTimeImmutable((string) $value);
    }

    private function nullableOrNull(mixed $value): ?string
    {
        if (\is_string($value)) {
            $value = trim($value);
            if ($value === '') {
                return null;
            }

            return $value;
        }

        return null;
    }
}
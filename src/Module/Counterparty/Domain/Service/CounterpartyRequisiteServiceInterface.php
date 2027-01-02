<?php

declare(strict_types=1);

namespace App\Module\Counterparty\Domain\Service;

use App\Module\Counterparty\Domain\Entity\CounterpartyRequisite;

interface CounterpartyRequisiteServiceInterface
{
    /**
     * @return list<CounterpartyRequisite>
     */
    public function findAll(?int $counterpartyId = null): array;

    /**
     * @return list<CounterpartyRequisite>
     */
    public function listByCounterparty(int $counterpartyId): array;

    public function findById(int $id): ?CounterpartyRequisite;

    public function findDefault(int $counterpartyId): ?CounterpartyRequisite;

    /**
     * Явно выбранные реквизиты контрагента, иначе реквизиты по умолчанию.
     */
    public function resolve(?int $counterpartyId, ?int $requisiteId = null): ?CounterpartyRequisite;

    /**
     * @param array<string, mixed> $data
     */
    public function create(int $counterpartyId, array $data): CounterpartyRequisite;

    /**
     * @param array<string, mixed> $changes
     */
    public function update(int $counterpartyId, int $id, array $changes): CounterpartyRequisite;

    public function delete(int $counterpartyId, int $id): void;
}

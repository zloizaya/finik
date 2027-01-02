<?php

declare(strict_types=1);

namespace App\Module\Counterparty\Domain\Repository;

use App\Module\Counterparty\Domain\Entity\CounterpartyRequisite;

interface CounterpartyRequisiteRepositoryInterface
{
    public function findById(int $id): ?CounterpartyRequisite;

    /**
     * @return list<CounterpartyRequisite>
     */
    public function findAll(?int $counterpartyId = null): array;

    /**
     * @return list<CounterpartyRequisite>
     */
    public function findByCounterpartyId(int $counterpartyId): array;

    public function findDefaultByCounterpartyId(int $counterpartyId): ?CounterpartyRequisite;

    public function save(CounterpartyRequisite $requisite): void;

    public function delete(CounterpartyRequisite $requisite): void;
}

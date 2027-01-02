<?php

declare(strict_types=1);

namespace App\Module\Pdf\Application\Service;

use App\Module\Counterparty\Domain\Entity\Counterparty;
use App\Module\Counterparty\Domain\Entity\CounterpartyRequisite;
use App\Module\Counterparty\Domain\Repository\CounterpartyRequisiteRepositoryInterface;
use App\Module\Counterparty\Domain\Repository\CounterpartyRepositoryInterface;
use App\Module\LegalEntity\Domain\Entity\LegalEntity;
use App\Module\LegalEntity\Domain\Entity\LegalEntityRequisite;
use App\Module\LegalEntity\Domain\Repository\LegalEntityRepositoryInterface;
use App\Module\LegalEntity\Domain\Repository\LegalEntityRequisiteRepositoryInterface;

final readonly class RepositoryPartyRequisitesProvider implements PartyRequisitesProviderInterface
{
    public function __construct(
        private LegalEntityRepositoryInterface $legalEntities,
        private CounterpartyRepositoryInterface $counterparties,
        private LegalEntityRequisiteRepositoryInterface $requisites,
        private CounterpartyRequisiteRepositoryInterface $counterpartyRequisites,
    ) {
    }

    public function legalEntity(?int $id): ?LegalEntity
    {
        if ($id !== null) {
            return $this->legalEntities->findById($id);
        }

        foreach ($this->legalEntities->findAll() as $entity) {
            if ($entity->isActive()) {
                return $entity;
            }
        }

        return null;
    }

    public function counterparty(?int $id): ?Counterparty
    {
        if ($id === null) {
            return null;
        }

        return $this->counterparties->findById($id);
    }

    public function requisite(?int $legalEntityId, ?int $requisiteId = null): ?LegalEntityRequisite
    {
        if ($legalEntityId === null) {
            return null;
        }

        if ($requisiteId !== null) {
            $requisite = $this->requisites->findById($requisiteId);

            if ($requisite !== null && $requisite->getLegalEntityId() === $legalEntityId) {
                return $requisite;
            }
        }

        return $this->requisites->findDefaultByLegalEntityId($legalEntityId);
    }

    public function counterpartyRequisite(?int $counterpartyId, ?int $requisiteId = null): ?CounterpartyRequisite
    {
        if ($counterpartyId === null) {
            return null;
        }

        if ($requisiteId !== null) {
            $requisite = $this->counterpartyRequisites->findById($requisiteId);

            if ($requisite !== null && $requisite->getCounterpartyId() === $counterpartyId) {
                return $requisite;
            }
        }

        return $this->counterpartyRequisites->findDefaultByCounterpartyId($counterpartyId);
    }
}

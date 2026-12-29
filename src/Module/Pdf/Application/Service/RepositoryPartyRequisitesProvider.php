<?php

declare(strict_types=1);

namespace App\Module\Pdf\Application\Service;

use App\Module\Counterparty\Domain\Entity\Counterparty;
use App\Module\Counterparty\Domain\Repository\CounterpartyRepositoryInterface;
use App\Module\LegalEntity\Domain\Entity\LegalEntity;
use App\Module\LegalEntity\Domain\Repository\LegalEntityRepositoryInterface;

final readonly class RepositoryPartyRequisitesProvider implements PartyRequisitesProviderInterface
{
    public function __construct(
        private LegalEntityRepositoryInterface $legalEntities,
        private CounterpartyRepositoryInterface $counterparties,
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
}

<?php

declare(strict_types=1);

namespace App\Shared\CustomField\Infrastructure\Service;

use App\Module\Auth\Domain\Repository\UserRepositoryInterface;
use App\Module\Contact\Domain\Repository\ContactRepositoryInterface;
use App\Module\Contract\Domain\Repository\ContractRepositoryInterface;
use App\Module\Counterparty\Domain\Repository\CounterpartyRepositoryInterface;
use App\Module\LegalEntity\Domain\Repository\LegalEntityRepositoryInterface;
use App\Module\Project\Domain\Repository\ProjectRepositoryInterface;
use App\Shared\CustomField\Domain\Enum\CustomFieldReferenceTarget;
use App\Shared\CustomField\Domain\Service\CustomFieldReferenceValidatorInterface;

/**
 * Проверка reference-значений по репозиториям модулей-владельцев.
 */
final readonly class CycleCustomFieldReferenceValidator implements CustomFieldReferenceValidatorInterface
{
    public function __construct(
        private UserRepositoryInterface $users,
        private ContactRepositoryInterface $contacts,
        private CounterpartyRepositoryInterface $counterparties,
        private ProjectRepositoryInterface $projects,
        private ContractRepositoryInterface $contracts,
        private LegalEntityRepositoryInterface $legalEntities,
    ) {
    }

    public function exists(CustomFieldReferenceTarget $target, int $id): bool
    {
        return match ($target) {
            CustomFieldReferenceTarget::User => $this->users->findById($id) !== null,
            CustomFieldReferenceTarget::Contact => $this->contacts->findById($id) !== null,
            CustomFieldReferenceTarget::Counterparty => $this->counterparties->findById($id) !== null,
            CustomFieldReferenceTarget::Project => $this->projects->findById($id) !== null,
            CustomFieldReferenceTarget::Contract => $this->contracts->findById($id) !== null,
            CustomFieldReferenceTarget::LegalEntity => $this->legalEntities->findById($id) !== null,
        };
    }
}

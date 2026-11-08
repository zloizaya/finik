<?php

declare(strict_types=1);

namespace App\Module\Department\Api\Presenter;

use App\Api\Shared\Presenter\PresenterInterface;
use App\Module\Department\Domain\Entity\Department;
use App\Module\Department\Domain\Repository\DepartmentRepositoryInterface;
use App\Module\LegalEntity\Domain\Repository\LegalEntityRepositoryInterface;
use App\Module\Auth\Domain\Repository\UserRepositoryInterface;

/**
 * @implements PresenterInterface<Department>
 */
final readonly class DepartmentPresenter implements PresenterInterface
{
    public function __construct(
        private DepartmentRepositoryInterface $departments,
        private LegalEntityRepositoryInterface $legalEntities,
        private UserRepositoryInterface $users,
    ) {
    }

    public function present(mixed $value): array
    {
        if (!$value instanceof Department) {
            return [];
        }

        $parentId = $value->getParentId();
        $legalEntityId = $value->getLegalEntityId();
        $responsibleUserId = $value->getResponsibleUserId();

        return [
            'id' => $value->getId(),
            'name' => $value->getName(),
            'code' => $value->getCode(),
            'legalEntityId' => $legalEntityId,
            'legalEntityName' => $legalEntityId === null ? null : $this->legalEntities->findById($legalEntityId)?->getName(),
            'parentId' => $parentId,
            'parentName' => $parentId === null ? null : $this->departments->findById($parentId)?->getName(),
            'responsibleUserId' => $responsibleUserId,
            'responsibleUserName' => $responsibleUserId === null ? null : $this->users->findById($responsibleUserId)?->getEmail(),
            'isActive' => $value->isActive(),
            'description' => $value->getDescription(),
            'createdAt' => $value->getCreatedAt()->format(DATE_ATOM),
            'updatedAt' => $value->getUpdatedAt()?->format(DATE_ATOM),
        ];
    }
}

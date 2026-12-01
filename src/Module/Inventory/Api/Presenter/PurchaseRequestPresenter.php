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

namespace App\Module\Inventory\Api\Presenter;

use App\Api\Shared\Presenter\CollectionPresenter;
use App\Api\Shared\Presenter\PresenterInterface;
use App\Module\Auth\Domain\Entity\User;
use App\Module\Auth\Domain\Repository\UserRepositoryInterface;
use App\Module\Department\Domain\Repository\DepartmentRepositoryInterface;
use App\Module\Inventory\Domain\Entity\PurchaseRequest;
use App\Module\Inventory\Domain\Entity\PurchaseRequestApproval;
use App\Module\Inventory\Domain\Entity\PurchaseRequestItem;
use App\Module\Inventory\Domain\Enum\PurchaseApprovalStatus;
use App\Module\Project\Domain\Repository\ProjectRepositoryInterface;

/**
 * @implements PresenterInterface<PurchaseRequest>
 */
final readonly class PurchaseRequestPresenter implements PresenterInterface
{
    public function __construct(
        private UserRepositoryInterface $users,
        private DepartmentRepositoryInterface $departments,
        private ProjectRepositoryInterface $projects,
        private PurchaseRequestItemPresenter $items,
        private PurchaseRequestApprovalPresenter $approvals,
    ) {
    }

    public function present(mixed $value): array
    {
        if (!$value instanceof PurchaseRequest) {
            return [];
        }

        $requestedByUserId = $value->getRequestedByUserId();
        $departmentId = $value->getDepartmentId();
        $projectId = $value->getProjectId();
        $decidedByUserId = $value->getDecidedByUserId();

        return [
            'id' => $value->getId(),
            'number' => $value->getNumber(),
            'status' => $value->getStatus()->value,
            'statusLabel' => $value->getStatus()->label(),
            'priority' => $value->getPriority()->value,
            'priorityLabel' => $value->getPriority()->label(),
            'requestedByUserId' => $requestedByUserId,
            'requestedByName' => $this->userName($requestedByUserId),
            'departmentId' => $departmentId,
            'departmentName' => $departmentId === null
                ? null
                : $this->departments->findById($departmentId)?->getName(),
            'projectId' => $projectId,
            'projectName' => $projectId === null
                ? null
                : $this->projects->findById($projectId)?->getName(),
            'justification' => $value->getJustification(),
            'totalAmount' => $value->getTotalAmount(),
            'currency' => $value->getCurrency(),
            'decidedByUserId' => $decidedByUserId,
            'decidedByName' => $this->userName($decidedByUserId),
            'decidedAt' => $value->getDecidedAt()?->format(DATE_ATOM),
            'createdAt' => $value->getCreatedAt()->format(DATE_ATOM),
            'updatedAt' => $value->getUpdatedAt()?->format(DATE_ATOM),
        ];
    }

    /**
     * @param list<PurchaseRequestItem> $items
     * @param list<PurchaseRequestApproval> $approvals
     * @return array<string, mixed>
     */
    public function presentDetail(PurchaseRequest $request, array $items, array $approvals): array
    {
        /** @var array<string, mixed> $result */
        $result = $this->present($request);
        $result['items'] = (new CollectionPresenter($this->items))->present($items);
        $result['approvals'] = (new CollectionPresenter($this->approvals))->present($approvals);

        $currentStep = null;
        foreach ($approvals as $approval) {
            if ($approval->getStatus() === PurchaseApprovalStatus::PENDING) {
                $currentStep = $approval->getStep();
                break;
            }
        }

        $result['currentApprovalStep'] = $currentStep;
        $result['approvalStepsTotal'] = count($approvals);
        $result['currentApproverPermission'] = $currentStep === null
            ? null
            : 'purchase-request/approve';

        return $result;
    }

    private function userName(?int $userId): ?string
    {
        if ($userId === null) {
            return null;
        }

        $user = $this->users->findById($userId);
        if (!$user instanceof User) {
            return null;
        }

        $name = trim(($user->getLastName() ?? '') . ' ' . ($user->getFirstName() ?? ''));

        return $name !== '' ? $name : $user->getEmail();
    }
}

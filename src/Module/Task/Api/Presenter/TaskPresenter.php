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

namespace App\Module\Task\Api\Presenter;

use App\Api\Shared\Presenter\PresenterInterface;
use App\Module\Auth\Domain\Entity\User;
use App\Module\Auth\Domain\Repository\UserRepositoryInterface;
use App\Module\Task\Domain\Entity\Task;

use function array_filter;
use function implode;
use function trim;

/**
 * Задача для API. Поля исполнителя/автора — аддитивные: старые клиенты
 * продолжают работать, а карточка проекта не зависит от admin-only `/users`.
 *
 * @implements PresenterInterface<Task>
 */
final class TaskPresenter implements PresenterInterface
{
    /** @var array<int, string>|null */
    private ?array $userNames = null;

    public function __construct(
        private readonly UserRepositoryInterface $users,
    ) {
    }

    public function present(mixed $value): array
    {
        if (!$value instanceof Task) {
            return [];
        }

        return [
            'id' => $value->getId(),
            'title' => $value->getTitle(),
            'description' => $value->getDescription(),
            'status' => $value->getStatus()->value,
            'priority' => $value->getPriority()->value,
            'dueDate' => $value->getDueDate()?->format('Y-m-d'),
            'completedAt' => $value->getCompletedAt()?->format(DATE_ATOM),
            'assigneeId' => $value->getAssigneeId(),
            'assigneeName' => $this->userName($value->getAssigneeId()),
            'authorId' => $value->getAuthorId(),
            'authorName' => $this->userName($value->getAuthorId()),
            'projectId' => $value->getProjectId(),
            'counterpartyId' => $value->getCounterpartyId(),
            'documentId' => $value->getDocumentId(),
            'legalEntityId' => $value->getLegalEntityId(),
            'entityType' => $value->getEntityType(),
            'entityId' => $value->getEntityId(),
            'boardPosition' => $value->getBoardPosition(),
            'createdAt' => $value->getCreatedAt()->format(DATE_ATOM),
            'updatedAt' => $value->getUpdatedAt()?->format(DATE_ATOM),
            'deletedAt' => $value->getDeletedAt()?->format(DATE_ATOM),
        ];
    }

    private function userName(?int $userId): ?string
    {
        if ($userId === null) {
            return null;
        }

        $names = $this->userNames ?? $this->loadUserNames();

        return $names[$userId] ?? null;
    }

    /**
     * @return array<int, string>
     */
    private function loadUserNames(): array
    {
        $names = [];
        foreach ($this->users->findAll() as $user) {
            $id = $user->getId();
            if ($id !== null) {
                $names[$id] = $this->formatName($user);
            }
        }
        $this->userNames = $names;

        return $names;
    }

    private function formatName(User $user): string
    {
        $parts = array_filter(
            [$user->getLastName(), $user->getFirstName(), $user->getMiddleName()],
            static fn(?string $part): bool => $part !== null && trim($part) !== '',
        );
        $name = trim(implode(' ', $parts));

        return $name !== '' ? $name : $user->getEmail();
    }
}

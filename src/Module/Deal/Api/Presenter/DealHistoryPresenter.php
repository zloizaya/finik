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

namespace App\Module\Deal\Api\Presenter;

use App\Module\Audit\Domain\Entity\AuditLog;
use App\Module\Auth\Domain\Entity\User;
use App\Module\Auth\Domain\Repository\UserRepositoryInterface;
use App\Module\Contact\Domain\Repository\ContactRepositoryInterface;
use App\Module\Contract\Domain\Repository\ContractRepositoryInterface;
use App\Module\Counterparty\Domain\Repository\CounterpartyRepositoryInterface;
use App\Module\Deal\Domain\Repository\DealPipelineRepositoryInterface;
use App\Module\Deal\Domain\Repository\DealStageRepositoryInterface;
use App\Module\Deal\Domain\Repository\DealTagRepositoryInterface;
use App\Module\Deal\Domain\Repository\DealTypeRepositoryInterface;
use App\Module\Project\Domain\Repository\ProjectRepositoryInterface;
use App\Module\Rbac\Domain\Service\RbacServiceInterface;

use function array_filter;
use function array_key_exists;
use function array_values;
use function ctype_digit;
use function implode;
use function is_array;
use function is_int;
use function is_string;
use function trim;

final readonly class DealHistoryPresenter
{
    public function __construct(
        private UserRepositoryInterface $users,
        private RbacServiceInterface $rbac,
        private DealPipelineRepositoryInterface $pipelines,
        private DealStageRepositoryInterface $stages,
        private DealTypeRepositoryInterface $types,
        private DealTagRepositoryInterface $tags,
        private CounterpartyRepositoryInterface $counterparties,
        private ContactRepositoryInterface $contacts,
        private ProjectRepositoryInterface $projects,
        private ContractRepositoryInterface $contracts,
    ) {}

    /**
     * @param list<AuditLog> $logs
     * @return list<array<string, mixed>>
     */
    public function presentMany(array $logs): array
    {
        $userIds = [];
        $pipelineIds = [];
        $stageIds = [];
        $typeIds = [];
        $tagIds = [];
        $counterpartyIds = [];
        $contactIds = [];
        $projectIds = [];
        $contractIds = [];

        foreach ($logs as $log) {
            $userId = $log->getUserId();
            if ($userId !== null) {
                $userIds[(int) $userId] = true;
            }

            $changes = $log->getChanges();

            foreach (
                [
                    'pipelineId' => &$pipelineIds,
                    'stageId' => &$stageIds,
                    'typeId' => &$typeIds,
                    'counterpartyId' => &$counterpartyIds,
                    'responsibleId' => &$userIds,
                    'contactId' => &$contactIds,
                    'projectId' => &$projectIds,
                    'contractId' => &$contractIds,
                ] as $field => &$bucket
            ) {
                if (!array_key_exists($field, $changes)) {
                    continue;
                }

                foreach ($this->extractIds($changes[$field]) as $id) {
                    $bucket[$id] = true;
                }
            }
            unset($bucket);

            if (array_key_exists('tags', $changes)) {
                foreach ($this->extractIds($changes['tags']) as $id) {
                    $tagIds[$id] = true;
                }
            }
        }

        $userMap = $this->loadMap(array_keys($userIds), fn(int $id) => $this->users->findById($id));
        $pipelineMap = $this->loadMap(array_keys($pipelineIds), fn(int $id) => $this->pipelines->findById($id));
        $stageMap = $this->loadMap(array_keys($stageIds), fn(int $id) => $this->stages->findById($id));
        $typeMap = $this->loadMap(array_keys($typeIds), fn(int $id) => $this->types->findById($id));
        $tagMap = $this->loadMap(array_keys($tagIds), fn(int $id) => $this->tags->findById($id));
        $counterpartyMap = $this->loadMap(array_keys($counterpartyIds), fn(int $id) => $this->counterparties->findById($id));
        $contactMap = $this->loadMap(array_keys($contactIds), fn(int $id) => $this->contacts->findById($id));
        $projectMap = $this->loadMap(array_keys($projectIds), fn(int $id) => $this->projects->findById($id));
        $contractMap = $this->loadMap(array_keys($contractIds), fn(int $id) => $this->contracts->findById($id));

        $rolesByUser = [];
        foreach (array_keys($userIds) as $userId) {
            $rolesByUser[$userId] = $this->rbac->getRolesByUser($userId);
        }

        $result = [];

        foreach ($logs as $log) {
            $userId = $log->getUserId();
            $user = $userId === null ? null : ($userMap[(int) $userId] ?? null);

            $result[] = [
                'id' => $log->getId(),
                'entityType' => $log->getEntityType(),
                'entityId' => $log->getEntityId(),
                'action' => $log->getAction(),
                'userId' => $userId,
                'userName' => $this->userName($user),
                'userRoles' => $userId === null ? [] : ($rolesByUser[(int) $userId] ?? []),
                'changes' => $log->getChanges(),
                'labels' => $this->labels(
                    $log->getChanges(),
                    $userMap,
                    $pipelineMap,
                    $stageMap,
                    $typeMap,
                    $tagMap,
                    $counterpartyMap,
                    $contactMap,
                    $projectMap,
                    $contractMap,
                ),
                'createdAt' => $log->getCreatedAt()->format('Y-m-d H:i:s'),
            ];
        }

        return $result;
    }

    /**
     * @param list<int> $ids
     * @param callable(int): ?object $loader
     * @return array<int, object>
     */
    private function loadMap(array $ids, callable $loader): array
    {
        $map = [];
        foreach ($ids as $id) {
            $entity = $loader($id);
            if ($entity !== null) {
                $map[$id] = $entity;
            }
        }

        return $map;
    }

    /**
     * @param array<string, mixed> $change
     * @return list<int>
     */
    private function extractIds(mixed $change): array
    {
        $ids = [];

        if (is_array($change)) {
            foreach (['old', 'new', 'from', 'to'] as $key) {
                if (!array_key_exists($key, $change)) {
                    continue;
                }

                $value = $change[$key];
                if (is_array($value)) {
                    foreach (array_values($value) as $item) {
                        $id = $this->toInt($item);
                        if ($id !== null) {
                            $ids[] = $id;
                        }
                    }
                } else {
                    $id = $this->toInt($value);
                    if ($id !== null) {
                        $ids[] = $id;
                    }
                }
            }

            return $ids;
        }

        $id = $this->toInt($change);
        if ($id !== null) {
            $ids[] = $id;
        }

        return $ids;
    }

    private function userName(?User $user): ?string
    {
        if ($user === null) {
            return null;
        }

        $parts = array_filter(
            [$user->getLastName(), $user->getFirstName(), $user->getMiddleName()],
            static fn(?string $part): bool => $part !== null && trim($part) !== '',
        );
        $name = trim(implode(' ', $parts));

        return $name !== '' ? $name : $user->getEmail();
    }

    /**
     * @param array<string, mixed> $changes
     * @param array<int, User> $userMap
     * @param array<int, object> $pipelineMap
     * @param array<int, object> $stageMap
     * @param array<int, object> $typeMap
     * @param array<int, object> $tagMap
     * @param array<int, object> $counterpartyMap
     * @param array<int, object> $contactMap
     * @param array<int, object> $projectMap
     * @param array<int, object> $contractMap
     * @return array<string, array<string, mixed>>
     */
    private function labels(
        array $changes,
        array $userMap,
        array $pipelineMap,
        array $stageMap,
        array $typeMap,
        array $tagMap,
        array $counterpartyMap,
        array $contactMap,
        array $projectMap,
        array $contractMap,
    ): array {
        $labels = [];

        foreach (
            [
                'pipelineId' => ['pipeline', $pipelineMap],
                'stageId' => ['stage', $stageMap],
                'typeId' => ['type', $typeMap],
                'counterpartyId' => ['counterparty', $counterpartyMap],
                'responsibleId' => ['user', $userMap],
                'contactId' => ['contact', $contactMap],
                'projectId' => ['project', $projectMap],
                'contractId' => ['contract', $contractMap],
            ] as $field => [$kind, $map]
        ) {
            if (!array_key_exists($field, $changes)) {
                continue;
            }

            $labels[$field] = $this->labelPair($kind, $changes[$field], $map);
        }

        if (array_key_exists('tags', $changes)) {
            $labels['tags'] = $this->tagPair($changes['tags'], $tagMap);
        }

        return $labels;
    }

    /**
     * @param array<int, object> $map
     * @return array<string, string|null>
     */
    private function labelPair(string $kind, mixed $change, array $map): array
    {
        if (
            is_array($change)
            && (
                array_key_exists('old', $change)
                || array_key_exists('new', $change)
                || array_key_exists('from', $change)
                || array_key_exists('to', $change)
            )
        ) {
            $labels = [];
            if (array_key_exists('old', $change) || array_key_exists('from', $change)) {
                $labels['old'] = $this->resolveLabel($kind, $change['old'] ?? $change['from'], $map);
            }
            if (array_key_exists('new', $change) || array_key_exists('to', $change)) {
                $labels['new'] = $this->resolveLabel($kind, $change['new'] ?? $change['to'], $map);
            }

            return $labels;
        }

        return ['new' => $this->resolveLabel($kind, $change, $map)];
    }

    /**
     * @param array<int, object> $map
     */
    private function resolveLabel(string $kind, mixed $value, array $map): ?string
    {
        $id = $this->toInt($value);
        if ($id === null) {
            return null;
        }

        $entity = $map[$id] ?? null;
        if ($entity === null) {
            return null;
        }

        return match ($kind) {
            'pipeline' => $entity->getName(),
            'stage' => $entity->getName(),
            'type' => $entity->getName(),
            'counterparty' => $entity->getName(),
            'user' => $entity instanceof User ? $this->userName($entity) : null,
            'contact' => $this->contactName($entity),
            'project' => $entity->getName(),
            'contract' => $this->contractLabel($entity),
            default => null,
        };
    }

    private function contactName(object $contact): ?string
    {
        $name = trim($contact->getFullName());

        return $name !== '' ? $name : null;
    }

    private function contractLabel(object $contract): ?string
    {
        return '№ ' . $contract->getNumber();
    }

    /**
     * @param array<int, object> $tagMap
     * @return array<string, list<string>>
     */
    private function tagPair(mixed $change, array $tagMap): array
    {
        if (is_array($change) && (array_key_exists('old', $change) || array_key_exists('new', $change))) {
            $labels = [];
            if (array_key_exists('old', $change)) {
                $labels['old'] = $this->tagNames($change['old'], $tagMap);
            }
            if (array_key_exists('new', $change)) {
                $labels['new'] = $this->tagNames($change['new'], $tagMap);
            }

            return $labels;
        }

        return ['new' => $this->tagNames($change, $tagMap)];
    }

    /**
     * @param array<int, object> $tagMap
     * @return list<string>
     */
    private function tagNames(mixed $value, array $tagMap): array
    {
        if (!is_array($value)) {
            return [];
        }

        $names = [];
        foreach (array_values($value) as $item) {
            $id = $this->toInt($item);
            if ($id === null) {
                continue;
            }

            $tag = $tagMap[$id] ?? null;
            if ($tag === null) {
                continue;
            }

            $names[] = $tag->getName();
        }

        /** @var list<string> $names */
        return $names;
    }

    private function toInt(mixed $value): ?int
    {
        if (is_int($value)) {
            return $value > 0 ? $value : null;
        }

        if (is_string($value) && $value !== '' && ctype_digit($value)) {
            $id = (int) $value;

            return $id > 0 ? $id : null;
        }

        return null;
    }
}
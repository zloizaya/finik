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
use App\Module\Contact\Domain\Entity\Contact;
use App\Module\Contact\Domain\Repository\ContactRepositoryInterface;
use App\Module\Contract\Domain\Entity\Contract;
use App\Module\Contract\Domain\Repository\ContractRepositoryInterface;
use App\Module\Counterparty\Domain\Entity\Counterparty;
use App\Module\Counterparty\Domain\Repository\CounterpartyRepositoryInterface;
use App\Module\Deal\Domain\Entity\DealPipeline;
use App\Module\Deal\Domain\Entity\DealStage;
use App\Module\Deal\Domain\Entity\DealTag;
use App\Module\Deal\Domain\Entity\DealType;
use App\Module\Deal\Domain\Repository\DealPipelineRepositoryInterface;
use App\Module\Deal\Domain\Repository\DealStageRepositoryInterface;
use App\Module\Deal\Domain\Repository\DealTagRepositoryInterface;
use App\Module\Deal\Domain\Repository\DealTypeRepositoryInterface;
use App\Module\Project\Domain\Entity\Project;
use App\Module\Project\Domain\Repository\ProjectRepositoryInterface;
use App\Module\Rbac\Domain\Service\RbacServiceInterface;

use function array_filter;
use function array_key_exists;
use function array_keys;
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
    ) {
    }

    /**
     * @param list<AuditLog> $logs
     * @return list<array<string, mixed>>
     */
    public function presentMany(array $logs): array
    {
        $userIds = $this->collectIds($logs, 'responsibleId');
        foreach ($logs as $log) {
            $userId = $log->getUserId();
            if ($userId !== null) {
                $userIds[(int) $userId] = true;
            }
        }

        $pipelineIds = $this->collectIds($logs, 'pipelineId');
        $stageIds = $this->collectIds($logs, 'stageId');
        $typeIds = $this->collectIds($logs, 'typeId');
        $tagIds = $this->collectIds($logs, 'tags');
        $counterpartyIds = $this->collectIds($logs, 'counterpartyId');
        $contactIds = $this->collectIds($logs, 'contactId');
        $projectIds = $this->collectIds($logs, 'projectId');
        $contractIds = $this->collectIds($logs, 'contractId');

        $userMap = $this->loadMap(
            array_keys($userIds),
            fn(int $id): ?User => $this->users->findById($id),
        );
        $pipelineMap = $this->loadMap(
            array_keys($pipelineIds),
            fn(int $id): ?DealPipeline => $this->pipelines->findById($id),
        );
        $stageMap = $this->loadMap(
            array_keys($stageIds),
            fn(int $id): ?DealStage => $this->stages->findById($id),
        );
        $typeMap = $this->loadMap(
            array_keys($typeIds),
            fn(int $id): ?DealType => $this->types->findById($id),
        );
        $tagMap = $this->loadMap(
            array_keys($tagIds),
            fn(int $id): ?DealTag => $this->tags->findById($id),
        );
        $counterpartyMap = $this->loadMap(
            array_keys($counterpartyIds),
            fn(int $id): ?Counterparty => $this->counterparties->findById($id),
        );
        $contactMap = $this->loadMap(
            array_keys($contactIds),
            fn(int $id): ?Contact => $this->contacts->findById($id),
        );
        $projectMap = $this->loadMap(
            array_keys($projectIds),
            fn(int $id): ?Project => $this->projects->findById($id),
        );
        $contractMap = $this->loadMap(
            array_keys($contractIds),
            fn(int $id): ?Contract => $this->contracts->findById($id),
        );

        /** @var array<int, list<string>> $rolesByUser */
        $rolesByUser = [];
        foreach (array_keys($userIds) as $userId) {
            $rolesByUser[$userId] = $this->rbac->getRolesByUser((string) $userId);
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
     * @param list<AuditLog> $logs
     * @return array<int, true>
     */
    private function collectIds(array $logs, string $field): array
    {
        $ids = [];

        foreach ($logs as $log) {
            $changes = $log->getChanges();
            if (!array_key_exists($field, $changes)) {
                continue;
            }

            foreach ($this->extractIds($changes[$field]) as $id) {
                $ids[$id] = true;
            }
        }

        return $ids;
    }

    /**
     * @template T of object
     * @param list<int> $ids
     * @param callable(int): ?T $loader
     * @return array<int, T>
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
     * @return list<int>
     */
    private function extractIds(mixed $change): array
    {
        $ids = [];

        if (is_array($change)) {
            $hasPair = array_key_exists('old', $change)
                || array_key_exists('new', $change)
                || array_key_exists('from', $change)
                || array_key_exists('to', $change);

            if (!$hasPair) {
                foreach (array_values($change) as $item) {
                    $id = $this->toInt($item);
                    if ($id !== null) {
                        $ids[] = $id;
                    }
                }

                return $ids;
            }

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
     * @param array<int, DealPipeline> $pipelineMap
     * @param array<int, DealStage> $stageMap
     * @param array<int, DealType> $typeMap
     * @param array<int, DealTag> $tagMap
     * @param array<int, Counterparty> $counterpartyMap
     * @param array<int, Contact> $contactMap
     * @param array<int, Project> $projectMap
     * @param array<int, Contract> $contractMap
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

        $this->addLabel(
            $labels,
            $changes,
            'pipelineId',
            $pipelineMap,
            static fn(DealPipeline $pipeline): string => $pipeline->getName(),
        );
        $this->addLabel(
            $labels,
            $changes,
            'stageId',
            $stageMap,
            static fn(DealStage $stage): string => $stage->getName(),
        );
        $this->addLabel(
            $labels,
            $changes,
            'typeId',
            $typeMap,
            static fn(DealType $type): string => $type->getName(),
        );
        $this->addLabel(
            $labels,
            $changes,
            'counterpartyId',
            $counterpartyMap,
            static fn(Counterparty $counterparty): ?string => $counterparty->getName(),
        );
        $this->addLabel(
            $labels,
            $changes,
            'responsibleId',
            $userMap,
            fn(User $user): ?string => $this->userName($user),
        );
        $this->addLabel(
            $labels,
            $changes,
            'contactId',
            $contactMap,
            fn(Contact $contact): ?string => $this->contactName($contact),
        );
        $this->addLabel(
            $labels,
            $changes,
            'projectId',
            $projectMap,
            static fn(Project $project): string => $project->getName(),
        );
        $this->addLabel(
            $labels,
            $changes,
            'contractId',
            $contractMap,
            fn(Contract $contract): string => $this->contractLabel($contract),
        );

        if (array_key_exists('tags', $changes)) {
            $labels['tags'] = $this->tagPair($changes['tags'], $tagMap);
        }

        return $labels;
    }

    /**
     * @template T of object
     * @param array<string, array<string, mixed>> $labels
     * @param array<string, mixed> $changes
     * @param array<int, T> $map
     * @param callable(T): ?string $resolver
     */
    private function addLabel(
        array &$labels,
        array $changes,
        string $field,
        array $map,
        callable $resolver,
    ): void {
        if (!array_key_exists($field, $changes)) {
            return;
        }

        $labels[$field] = $this->labelPair($changes[$field], $map, $resolver);
    }

    /**
     * @template T of object
     * @param array<int, T> $map
     * @param callable(T): ?string $resolver
     * @return array<string, string|null>
     */
    private function labelPair(mixed $change, array $map, callable $resolver): array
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
                $labels['old'] = $this->resolveLabel(
                    $change['old'] ?? $change['from'] ?? null,
                    $map,
                    $resolver,
                );
            }
            if (array_key_exists('new', $change) || array_key_exists('to', $change)) {
                $labels['new'] = $this->resolveLabel(
                    $change['new'] ?? $change['to'] ?? null,
                    $map,
                    $resolver,
                );
            }

            return $labels;
        }

        return ['new' => $this->resolveLabel($change, $map, $resolver)];
    }

    /**
     * @template T of object
     * @param array<int, T> $map
     * @param callable(T): ?string $resolver
     */
    private function resolveLabel(mixed $value, array $map, callable $resolver): ?string
    {
        $id = $this->toInt($value);
        if ($id === null) {
            return null;
        }

        $entity = $map[$id] ?? null;
        if ($entity === null) {
            return null;
        }

        return $resolver($entity);
    }

    private function contactName(Contact $contact): ?string
    {
        $name = trim($contact->getFullName());

        return $name !== '' ? $name : null;
    }

    private function contractLabel(Contract $contract): string
    {
        return '№ ' . $contract->getNumber();
    }

    /**
     * @param array<int, DealTag> $tagMap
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
     * @param array<int, DealTag> $tagMap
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

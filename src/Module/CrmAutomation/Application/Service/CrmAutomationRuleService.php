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

namespace App\Module\CrmAutomation\Application\Service;

use App\Module\CrmAutomation\Domain\Action\ActionValidatorInterface;
use App\Module\CrmAutomation\Domain\Condition\ConditionEngineInterface;
use App\Module\CrmAutomation\Domain\Entity\CrmAutomationRule;
use App\Module\CrmAutomation\Domain\Enum\CrmAutomationEntity;
use App\Module\CrmAutomation\Domain\Enum\CrmAutomationEvent;
use App\Module\CrmAutomation\Domain\Exception\CrmAutomationRuleNameConflictException;
use App\Module\CrmAutomation\Domain\Exception\CrmAutomationRuleNotFoundException;
use App\Module\CrmAutomation\Domain\Exception\CrmAutomationRuleValidationException;
use App\Module\CrmAutomation\Domain\Exception\CrmAutomationRuleVersionConflictException;
use App\Module\CrmAutomation\Domain\Repository\CrmAutomationRuleRepositoryInterface;
use App\Module\CrmAutomation\Domain\Service\CrmAutomationRuleServiceInterface;
use App\Module\LegalEntity\Domain\Exception\LegalEntityNotFoundException;
use App\Module\LegalEntity\Domain\Repository\LegalEntityRepositoryInterface;
use App\Shared\Api\Pagination\PaginatedResult;
use App\Shared\Api\Pagination\PaginationParams;
use InvalidArgumentException;

use function array_key_exists;
use function array_keys;
use function in_array;
use function is_array;
use function mb_substr;
use function trim;

/**
 * Управление правилами автоматизации (CRUD, активация, копия, reorder).
 *
 * Движок условий/действий сюда не входит: сервис отвечает только за
 * целостность правила (уникальное имя, совместимость entity+event,
 * существование юрлица) и инкремент `version` для оптимистической блокировки.
 */
final readonly class CrmAutomationRuleService implements CrmAutomationRuleServiceInterface
{
    private const MAX_NAME_LENGTH = 255;
    private const COPY_NAME_RESERVE = 20;
    public const MAX_ACTIVE_RULES_PER_TRIGGER = 100;

    /**
     * @var list<string>
     */
    private const UPDATABLE_FIELDS = [
        'name',
        'description',
        'entity',
        'event',
        'conditions',
        'actions',
        'isActive',
        'priority',
        'stopOnMatch',
        'runOnce',
        'legalEntityId',
        'targetFilter',
        'version',
    ];

    public function __construct(
        private CrmAutomationRuleRepositoryInterface $ruleRepository,
        private LegalEntityRepositoryInterface $legalEntityRepository,
        private ConditionEngineInterface $conditions,
        private ActionValidatorInterface $actions,
    ) {}

    public function list(
        ?bool $isActive = null,
        ?string $entity = null,
        ?string $event = null,
        ?string $search = null,
        ?int $legalEntityId = null,
        PaginationParams $params = new PaginationParams(),
    ): PaginatedResult {
        return $this->ruleRepository->findAll($isActive, $entity, $event, $search, $legalEntityId, $params);
    }

    public function get(int $id): CrmAutomationRule
    {
        return $this->ruleRepository->findById($id)
            ?? throw CrmAutomationRuleNotFoundException::forId($id);
    }

    public function create(
        string $name,
        string $entity,
        string $event,
        array $conditions,
        array $actions,
        int $createdByUserId,
        ?string $description = null,
        bool $isActive = true,
        int $priority = 100,
        bool $stopOnMatch = false,
        bool $runOnce = false,
        ?int $legalEntityId = null,
        ?array $targetFilter = null,
    ): CrmAutomationRule {
        if ($this->ruleRepository->nameExists($name)) {
            throw CrmAutomationRuleNameConflictException::forName(trim($name));
        }

        $this->assertLegalEntityExists($legalEntityId);
        $this->assertRulePayload($entity, $conditions, $actions, $targetFilter);

        if ($isActive) {
            $this->assertActiveLimit($entity, $event, $legalEntityId, null);
        }

        try {
            $rule = new CrmAutomationRule(
                name: $name,
                entity: $entity,
                event: $event,
                conditions: $conditions,
                actions: $actions,
                createdByUserId: $createdByUserId,
                description: $description,
                isActive: $isActive,
                priority: $priority,
                stopOnMatch: $stopOnMatch,
                runOnce: $runOnce,
                legalEntityId: $legalEntityId,
                targetFilter: $targetFilter,
            );
        } catch (InvalidArgumentException) {
            throw CrmAutomationRuleValidationException::invalidTrigger($event, $entity);
        }

        $this->ruleRepository->save($rule);

        return $rule;
    }

    public function update(int $id, array $changes): CrmAutomationRule
    {
        $rule = $this->get($id);
        if (array_key_exists('version', $changes)) {
            $expectedVersion = (int) $changes['version'];
            if ($expectedVersion !== $rule->getVersion()) {
                throw CrmAutomationRuleVersionConflictException::forVersion($expectedVersion, $rule->getVersion());
            }
            unset($changes['version']);
        }

        $limitRelevant = array_key_exists('entity', $changes)
            || array_key_exists('event', $changes)
            || array_key_exists('legalEntityId', $changes)
            || (array_key_exists('isActive', $changes) && (bool) $changes['isActive']);
        $hasKnownField = false;

        foreach (array_keys($changes) as $field) {
            if (in_array($field, self::UPDATABLE_FIELDS, true)) {
                $hasKnownField = true;
                break;
            }
        }

        if (!$hasKnownField) {
            throw CrmAutomationRuleValidationException::emptyChanges();
        }

        if (array_key_exists('name', $changes)) {
            $name = (string) $changes['name'];
            if ($this->ruleRepository->nameExists($name, $id)) {
                throw CrmAutomationRuleNameConflictException::forName(trim($name));
            }
            $rule->changeName($name);
        }

        if (array_key_exists('description', $changes)) {
            $rule->changeDescription(
                $changes['description'] === null ? null : (string) $changes['description'],
            );
        }

        if (array_key_exists('entity', $changes) || array_key_exists('event', $changes)) {
            $entity = array_key_exists('entity', $changes)
                ? (string) $changes['entity']
                : $rule->getEntity()->value;
            $event = array_key_exists('event', $changes)
                ? (string) $changes['event']
                : $rule->getEvent()->value;

            try {
                $rule->changeTrigger($entity, $event);
            } catch (InvalidArgumentException) {
                throw CrmAutomationRuleValidationException::invalidTrigger($event, $entity);
            }
        }

        if (array_key_exists('conditions', $changes)) {
            if (!is_array($changes['conditions'])) {
                throw CrmAutomationRuleValidationException::invalidConditions();
            }
            $rule->changeConditions($changes['conditions']);
        }

        if (array_key_exists('actions', $changes)) {
            if (!is_array($changes['actions'])) {
                throw CrmAutomationRuleValidationException::invalidActions();
            }
            $rule->changeActions($changes['actions']);
        }

        if (array_key_exists('isActive', $changes)) {
            if ((bool) $changes['isActive']) {
                $rule->activate();
            } else {
                $rule->deactivate();
            }
        }

        if (array_key_exists('priority', $changes)) {
            $rule->changePriority((int) $changes['priority']);
        }

        if (array_key_exists('stopOnMatch', $changes) || array_key_exists('runOnce', $changes)) {
            $rule->changeFlags(
                array_key_exists('stopOnMatch', $changes) ? (bool) $changes['stopOnMatch'] : $rule->isStopOnMatch(),
                array_key_exists('runOnce', $changes) ? (bool) $changes['runOnce'] : $rule->isRunOnce(),
            );
        }

        if (array_key_exists('legalEntityId', $changes)) {
            $legalEntityId = $changes['legalEntityId'] === null ? null : (int) $changes['legalEntityId'];
            $this->assertLegalEntityExists($legalEntityId);
            $rule->changeLegalEntity($legalEntityId);
        }

        if (array_key_exists('targetFilter', $changes)) {
            $targetFilter = $changes['targetFilter'];
            if ($targetFilter !== null && !is_array($targetFilter)) {
                throw CrmAutomationRuleValidationException::invalidConditions();
            }
            $rule->changeTargetFilter($targetFilter);
        }

        $this->assertRulePayload(
            $rule->getEntity()->value,
            $rule->getConditions(),
            $rule->getActions(),
            $rule->getTargetFilter(),
        );

        if ($limitRelevant && $rule->isActive()) {
            $this->assertActiveLimit(
                $rule->getEntity()->value,
                $rule->getEvent()->value,
                $rule->getLegalEntityId(),
                $id,
            );
        }

        $rule->bumpVersion();
        $this->ruleRepository->save($rule);

        return $rule;
    }

    public function delete(int $id): void
    {
        $rule = $this->get($id);
        $rule->softDelete();
        $this->ruleRepository->save($rule);
    }

    public function activate(int $id): CrmAutomationRule
    {
        $rule = $this->get($id);
        if (!$rule->isActive()) {
            $this->assertActiveLimit(
                $rule->getEntity()->value,
                $rule->getEvent()->value,
                $rule->getLegalEntityId(),
                $id,
            );
        }
        $rule->activate();
        $rule->bumpVersion();
        $this->ruleRepository->save($rule);

        return $rule;
    }

    public function deactivate(int $id): CrmAutomationRule
    {
        $rule = $this->get($id);
        $rule->deactivate();
        $rule->bumpVersion();
        $this->ruleRepository->save($rule);

        return $rule;
    }

    public function duplicate(int $id, int $createdByUserId): CrmAutomationRule
    {
        $source = $this->get($id);
        $baseName = mb_substr(
            $source->getName(),
            0,
            self::MAX_NAME_LENGTH - self::COPY_NAME_RESERVE,
        );

        $copy = new CrmAutomationRule(
            name: $this->uniqueCopyName($baseName),
            entity: $source->getEntity()->value,
            event: $source->getEvent()->value,
            conditions: $source->getConditions(),
            actions: $source->getActions(),
            createdByUserId: $createdByUserId,
            description: $source->getDescription(),
            isActive: false,
            priority: $source->getPriority(),
            stopOnMatch: $source->isStopOnMatch(),
            runOnce: $source->isRunOnce(),
            legalEntityId: $source->getLegalEntityId(),
            targetFilter: $source->getTargetFilter(),
        );

        $this->ruleRepository->save($copy);

        return $copy;
    }

    public function reorder(array $items): void
    {
        $rules = [];
        foreach ($items as $item) {
            $rules[] = $this->get($item['id']);
        }

        foreach ($items as $index => $item) {
            $rule = $rules[$index];
            $rule->changePriority($item['priority']);
            $rule->bumpVersion();
            $this->ruleRepository->save($rule);
        }
    }

    /**
     * @param array<array-key, mixed> $conditions
     * @param array<array-key, mixed> $actions
     * @param array<array-key, mixed>|null $targetFilter
     */
    private function assertRulePayload(string $entity, array $conditions, array $actions, ?array $targetFilter): void
    {
        $entityEnum = CrmAutomationEntity::tryFrom($entity);
        if ($entityEnum === null) {
            throw CrmAutomationRuleValidationException::fromErrors([[
                'path' => 'entity',
                'message' => sprintf('Unknown entity "%s".', $entity),
            ]]);
        }

        $errors = [];
        foreach ($this->conditions->validate($entityEnum, $conditions) as $error) {
            $errors[] = $error->toArray();
        }
        foreach ($this->actions->validate($entityEnum, $actions) as $error) {
            $errors[] = $error->toArray();
        }
        if ($targetFilter !== null) {
            foreach ($this->conditions->validate($entityEnum, $targetFilter) as $error) {
                $errors[] = [
                    'path' => 'targetFilter' . substr($error->path, strlen('conditions')),
                    'message' => $error->message,
                ];
            }
        }

        if ($errors !== []) {
            throw CrmAutomationRuleValidationException::fromErrors($errors);
        }
    }

    private function assertActiveLimit(
        string $entity,
        string $event,
        ?int $legalEntityId,
        ?int $exceptId,
    ): void {
        $entityEnum = CrmAutomationEntity::tryFrom($entity);
        $eventEnum = CrmAutomationEvent::tryFrom($event);
        if ($entityEnum === null || $eventEnum === null) {
            return;
        }

        if (
            $this->ruleRepository->countActiveForEventExact($entityEnum, $eventEnum, $legalEntityId, $exceptId)
            >= self::MAX_ACTIVE_RULES_PER_TRIGGER
        ) {
            throw CrmAutomationRuleValidationException::fromErrors([[
                'path' => 'rule',
                'message' => sprintf(
                    'At most %d active rules are allowed per entity, event and legal entity.',
                    self::MAX_ACTIVE_RULES_PER_TRIGGER,
                ),
            ]]);
        }
    }

    private function uniqueCopyName(string $baseName): string
    {
        $candidate = $baseName . ' (копия)';
        $suffix = 2;

        while ($this->ruleRepository->nameExists($candidate)) {
            $candidate = $baseName . ' (копия ' . $suffix . ')';
            ++$suffix;
        }

        return $candidate;
    }

    private function assertLegalEntityExists(?int $legalEntityId): void
    {
        if ($legalEntityId === null) {
            return;
        }

        if ($this->legalEntityRepository->findById($legalEntityId) === null) {
            throw LegalEntityNotFoundException::forId($legalEntityId);
        }
    }
}

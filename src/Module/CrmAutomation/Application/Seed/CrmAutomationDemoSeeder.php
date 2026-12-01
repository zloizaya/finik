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

namespace App\Module\CrmAutomation\Application\Seed;

use App\Module\Auth\Domain\Repository\UserRepositoryInterface;
use App\Module\CrmAutomation\Domain\Enum\CrmAutomationEntity;
use App\Module\CrmAutomation\Domain\Enum\CrmAutomationEvent;
use App\Module\CrmAutomation\Domain\Repository\CrmAutomationRuleRepositoryInterface;
use App\Module\CrmAutomation\Domain\Service\CrmAutomationRuleServiceInterface;
use App\Module\Deal\Domain\Repository\DealPipelineRepositoryInterface;
use App\Module\Deal\Domain\Repository\DealStageRepositoryInterface;
use RuntimeException;

use function sprintf;

/**
 * Идемпотентный сид демо-правил автоматизации CRM.
 *
 * Правила привязаны к сценариям текущих демо-сделок (`seed-deal-*`) и
 * используют только события/поля/действия из публичных схем. Повторный
 * запуск пропускает правила с теми же именами и не создаёт дублей.
 *
 * Правила глобальные (`legalEntityId = null`): демо-сделки в основном без
 * юрлица, а событие без юрлица не применяет правила конкретного юрлица.
 */
final readonly class CrmAutomationDemoSeeder
{
    private const ADMIN_EMAIL = 'admin@finik.local';
    private const NEGOTIATION_STAGE_NAME = 'Переговоры';

    public function __construct(
        private CrmAutomationRuleServiceInterface $ruleService,
        private CrmAutomationRuleRepositoryInterface $rules,
        private UserRepositoryInterface $users,
        private DealPipelineRepositoryInterface $pipelines,
        private DealStageRepositoryInterface $stages,
    ) {}

    /**
     * @return array{created: int, skipped: int, warnings: list<string>}
     */
    public function seed(): array
    {
        $admin = $this->users->findByEmail(self::ADMIN_EMAIL);
        $adminId = $admin?->getId();
        if ($adminId === null) {
            throw new RuntimeException(sprintf(
                'Demo automation rules require the seeded admin user "%s".',
                self::ADMIN_EMAIL,
            ));
        }

        $created = 0;
        $skipped = 0;
        $warnings = [];

        if ($this->createRuleIfMissing(
            createdByUserId: $adminId,
            name: 'CRM: первый контакт по новой сделке',
            description: 'Демо-правило: создаёт задачу связаться с клиентом и квалифицировать сделку.',
            entity: CrmAutomationEntity::Deal,
            event: CrmAutomationEvent::DealCreated,
            conditions: [],
            actions: [[
                'type' => 'create_task',
                'params' => [
                    'title' => 'Первый контакт: {entity.title}',
                    'description' => 'Связаться с клиентом по сделке «{entity.title}» на сумму {entity.amount}. '
                        . 'Уточнить потребность, сроки и ответственного.',
                    'priority' => 'high',
                ],
            ]],
            priority: 10,
            runOnce: true,
        )) {
            ++$created;
        } else {
            ++$skipped;
        }

        if ($this->createRuleIfMissing(
            createdByUserId: $adminId,
            name: 'CRM: уведомление о крупной сделке',
            description: 'Демо-правило: уведомляет руководителя о сделке от 1 000 000 ₽ '
                . '(как «Аренда склада — ПАО Газпром»).',
            entity: CrmAutomationEntity::Deal,
            event: CrmAutomationEvent::DealCreated,
            conditions: [
                ['field' => 'amount', 'operator' => 'gte', 'value' => 100_000_000],
            ],
            actions: [[
                'type' => 'send_notification',
                'params' => [
                    'role' => 'manager',
                    'channel' => 'in_app',
                    'subject' => 'Крупная сделка: {entity.title}',
                    'body' => 'Создана крупная сделка «{entity.title}» на сумму {entity.amount}. '
                        . 'Ответственный: {user.fullName}.',
                ],
            ]],
            priority: 20,
        )) {
            ++$created;
        } else {
            ++$skipped;
        }

        $stageId = $this->negotiationStageId();
        if ($stageId === null) {
            $warnings[] = 'Стадия «Переговоры» не найдена — правило комментария при смене этапа пропущено.';
            ++$skipped;
        } elseif ($this->createRuleIfMissing(
            createdByUserId: $adminId,
            name: 'CRM: комментарий при переходе в «Переговоры»',
            description: 'Демо-правило: фиксирует переход сделки в этап «Переговоры» '
                . '(как «Поставка стройматериалов — АО СтройМатериалы»).',
            entity: CrmAutomationEntity::Deal,
            event: CrmAutomationEvent::DealStageChanged,
            conditions: [
                ['field' => 'stageId', 'operator' => 'changed_to', 'value' => $stageId],
            ],
            actions: [[
                'type' => 'add_comment',
                'params' => [
                    'text' => 'Сделка перешла в этап «Переговоры». '
                        . 'Проверьте условия, сроки и согласуйте следующий шаг с клиентом.',
                ],
            ]],
            priority: 30,
        )) {
            ++$created;
        } else {
            ++$skipped;
        }

        if ($this->createRuleIfMissing(
            createdByUserId: $adminId,
            name: 'CRM: счёт после успешной сделки',
            description: 'Демо-правило: выставляет счёт на полную сумму после успешного закрытия сделки '
                . '(как «Продление лицензии — ООО Ромашка»).',
            entity: CrmAutomationEntity::Deal,
            event: CrmAutomationEvent::DealClosedWon,
            conditions: [
                ['field' => 'amount', 'operator' => 'gt', 'value' => 0],
            ],
            actions: [[
                'type' => 'create_invoice',
                'params' => [
                    'kind' => 'sale',
                    'dueDays' => 14,
                    'description' => 'Оплата по сделке «{entity.title}»',
                ],
            ]],
            priority: 40,
            runOnce: true,
        )) {
            ++$created;
        } else {
            ++$skipped;
        }

        if ($this->createRuleIfMissing(
            createdByUserId: $adminId,
            name: 'CRM: анализ причин проигрыша',
            description: 'Демо-правило: создаёт задачу разобрать причины проигрыша '
                . '(как «Модернизация склада — ПАО Газпром»).',
            entity: CrmAutomationEntity::Deal,
            event: CrmAutomationEvent::DealClosedLost,
            conditions: [],
            actions: [[
                'type' => 'create_task',
                'params' => [
                    'title' => 'Разобрать причины проигрыша: {entity.title}',
                    'description' => 'Сделка «{entity.title}» на сумму {entity.amount} закрыта как проигранная. '
                        . 'Зафиксируйте причину, конкурента и выводы для воронки.',
                    'priority' => 'high',
                ],
            ]],
            priority: 50,
            runOnce: true,
        )) {
            ++$created;
        } else {
            ++$skipped;
        }

        return [
            'created' => $created,
            'skipped' => $skipped,
            'warnings' => $warnings,
        ];
    }

    /**
     * @param array<array-key, mixed> $conditions
     * @param list<array{type: string, params: array<string, mixed>}> $actions
     */
    private function createRuleIfMissing(
        int $createdByUserId,
        string $name,
        string $description,
        CrmAutomationEntity $entity,
        CrmAutomationEvent $event,
        array $conditions,
        array $actions,
        int $priority,
        bool $runOnce = false,
    ): bool {
        if ($this->rules->nameExists($name)) {
            return false;
        }

        $this->ruleService->create(
            name: $name,
            entity: $entity->value,
            event: $event->value,
            conditions: $conditions,
            actions: $actions,
            createdByUserId: $createdByUserId,
            description: $description,
            isActive: true,
            priority: $priority,
            stopOnMatch: false,
            runOnce: $runOnce,
            legalEntityId: null,
        );

        return true;
    }

    private function negotiationStageId(): ?int
    {
        foreach ($this->pipelines->findAll() as $pipeline) {
            $pipelineId = $pipeline->getId();
            if ($pipelineId === null) {
                continue;
            }

            foreach ($this->stages->findByPipeline($pipelineId) as $stage) {
                if ($stage->getName() === self::NEGOTIATION_STAGE_NAME) {
                    return $stage->getId();
                }
            }
        }

        return null;
    }
}

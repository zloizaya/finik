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

namespace App\Module\CrmAutomation\Api\Controller;

use App\Api\Shared\Presenter\CollectionPresenter;
use App\Api\Shared\ResponseFactory;
use App\Module\CrmAutomation\Api\Presenter\CrmAutomationActionTypePresenter;
use App\Module\CrmAutomation\Application\Condition\CrmAutomationFieldCatalog;
use App\Module\CrmAutomation\Domain\Condition\ConditionOperator;
use App\Module\CrmAutomation\Domain\Condition\EntityFieldCatalog;
use App\Module\CrmAutomation\Domain\Enum\CrmAutomationEntity;
use App\Module\CrmAutomation\Domain\Enum\CrmAutomationEvent;
use App\Module\CrmAutomation\Domain\Repository\CrmAutomationActionTypeRepositoryInterface;
use App\Module\CrmAutomation\Domain\Service\ActionTypeRegistryInterface;
use App\Module\CrmAutomation\Domain\Service\ActionTypeSyncServiceInterface;
use App\Module\CrmAutomation\Domain\ValueObject\ActionTypeDefinition;
use OpenApi\Attributes as OA;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Yiisoft\Validator\Rule\BooleanValue;
use Yiisoft\Validator\ValidatorInterface;

use function array_keys;
use function array_map;
use function array_merge;
use function array_unique;
use function array_values;
use function filter_var;

use const FILTER_VALIDATE_BOOL;

/**
 * Справочник действий автоматизации, идемпотентная синхронизация и meta
 * для визуального конструктора.
 *
 * `meta` намеренно отдаёт структуру из кода: новые события, поля и действия
 * появляются без релиза фронтенда.
 */
final readonly class CrmAutomationActionTypeController
{
    public function __construct(
        private CrmAutomationActionTypeRepositoryInterface $actionTypeRepository,
        private ActionTypeRegistryInterface $registry,
        private ActionTypeSyncServiceInterface $syncService,
        private CrmAutomationFieldCatalog $fieldCatalog,
        private ResponseFactory $responseFactory,
        private ValidatorInterface $validator,
    ) {}

    #[OA\Get(
        path: '/crm/automation/action-types',
        summary: 'Справочник действий автоматизации',
        tags: ['CRM Automation'],
        responses: [
            new OA\Response(response: 200, description: 'Список action-types с paramsSchema', content: new OA\JsonContent(type: 'object', additionalProperties: true)),
            new OA\Response(response: 401, description: 'Требуется аутентификация', content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
        ],
        security: [['bearerAuth' => []]],
    )]
    public function index(ServerRequestInterface $request): ResponseInterface
    {
        $query = $request->getQueryParams();
        $result = $this->validator->validate($query, [
            'isEnabled' => [new BooleanValue(skipOnEmpty: true)],
        ]);

        if (!$result->isValid()) {
            return $this->responseFactory->failValidation($result);
        }

        $isEnabled = null;
        if (isset($query['isEnabled'])) {
            $isEnabled = filter_var($query['isEnabled'], FILTER_VALIDATE_BOOL);
        }

        return $this->responseFactory->success(
            $this->actionTypeRepository->findAll($isEnabled),
            new CollectionPresenter(new CrmAutomationActionTypePresenter()),
        );
    }

    #[OA\Post(
        path: '/crm/automation/sync',
        summary: 'Синхронизировать справочник действий из кода',
        tags: ['CRM Automation'],
        responses: [
            new OA\Response(response: 200, description: 'Результат идемпотентной синхронизации', content: new OA\JsonContent(type: 'object', additionalProperties: true)),
            new OA\Response(response: 403, description: 'Только admin', content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
        ],
        security: [['bearerAuth' => []]],
    )]
    public function sync(): ResponseInterface
    {
        $result = $this->syncService->sync();

        return $this->responseFactory->success($result->toArray());
    }

    #[OA\Get(
        path: '/crm/automation/meta',
        summary: 'Метаданные конструктора правил',
        description: 'Сущности, события, операторы, типы полей, whitelist полей и action-types.',
        tags: ['CRM Automation'],
        responses: [
            new OA\Response(response: 200, description: 'Метаданные', content: new OA\JsonContent(type: 'object', additionalProperties: true)),
        ],
        security: [['bearerAuth' => []]],
    )]
    public function meta(): ResponseInterface
    {
        return $this->responseFactory->success([
            'entities' => $this->entitiesMeta(),
            'scheduleEvents' => $this->scheduleEventsMeta(),
            'operators' => ConditionOperator::values(),
            'operatorLabels' => array_combine(
                ConditionOperator::values(),
                array_map(
                    static fn(ConditionOperator $operator): string => $operator->label(),
                    ConditionOperator::cases(),
                ),
            ),
            'fieldTypes' => [
                EntityFieldCatalog::TYPE_STRING,
                EntityFieldCatalog::TYPE_TEXT,
                EntityFieldCatalog::TYPE_INTEGER,
                EntityFieldCatalog::TYPE_MONEY,
                EntityFieldCatalog::TYPE_NUMBER,
                EntityFieldCatalog::TYPE_BOOLEAN,
                EntityFieldCatalog::TYPE_DATE,
                EntityFieldCatalog::TYPE_DATETIME,
                EntityFieldCatalog::TYPE_ENUM,
                EntityFieldCatalog::TYPE_ARRAY,
                EntityFieldCatalog::TYPE_REFERENCE,
            ],
            'fields' => $this->fieldCatalog->meta(),
            'customFields' => $this->customFieldWhitelists(),
            'supportsCustomFields' => true,
            'actions' => array_map(
                fn(ActionTypeDefinition $definition): array => $this->actionMeta($definition),
                $this->registry->all(),
            ),
        ]);
    }

    /**
     * @return list<array{code: string, label: string, events: list<array{code: string, label: string}>}>
     */
    private function entitiesMeta(): array
    {
        $entities = [];

        foreach (CrmAutomationEntity::cases() as $entity) {
            $entities[] = [
                'code' => $entity->value,
                'label' => $entity->label(),
                'events' => array_map(
                    static fn(CrmAutomationEvent $event): array => [
                        'code' => $event->value,
                        'label' => $event->label(),
                    ],
                    CrmAutomationEvent::forEntity($entity),
                ),
            ];
        }

        return $entities;
    }

    /**
     * @return list<array{code: string, label: string}>
     */
    private function scheduleEventsMeta(): array
    {
        $events = [];

        foreach (CrmAutomationEvent::cases() as $event) {
            if (!$event->isSchedule()) {
                continue;
            }

            $events[] = ['code' => $event->value, 'label' => $event->label()];
        }

        return $events;
    }

    /**
     * @return array<string, list<string>>
     */
    private function customFieldWhitelists(): array
    {
        $fields = [];
        foreach (CrmAutomationEntity::cases() as $entity) {
            $fields[$entity->value] = $this->fieldCatalog->activeCustomFieldNames($entity);
        }

        return $fields;
    }

    /**
     * Копия схемы действия для meta: у `set_field` поле дополняется
     * актуальными `custom.<code>` без изменения статического реестра.
     *
     * @return array{code: string, label: string, paramsSchema: array<array-key, mixed>, isEnabled: bool}
     */
    private function actionMeta(ActionTypeDefinition $definition): array
    {
        $action = $definition->toArray();
        if ($definition->code !== 'set_field') {
            return $action;
        }

        $customNames = [
            ...$this->fieldCatalog->activeCustomFieldNames(CrmAutomationEntity::Deal),
            ...$this->fieldCatalog->activeCustomFieldNames(CrmAutomationEntity::Counterparty),
        ];
        if ($customNames === []) {
            return $action;
        }

        $schema = $action['paramsSchema'];
        $properties = $schema['properties'] ?? null;
        if (!is_array($properties)) {
            return $action;
        }

        $fieldSchema = $properties['field'] ?? null;
        if (!is_array($fieldSchema)) {
            return $action;
        }

        $fieldSchema['enum'] = array_values(array_unique(array_merge(
            array_keys($this->fieldCatalog->forEntity(CrmAutomationEntity::Deal)),
            $customNames,
        )));
        $fieldSchema['x-customFields'] = $customNames;
        $properties['field'] = $fieldSchema;
        $schema['properties'] = $properties;
        $action['paramsSchema'] = $schema;

        return $action;
    }
}

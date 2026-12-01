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

use App\Api\Shared\ResponseFactory;
use App\Module\CrmAutomation\Api\Presenter\CrmAutomationRulePresenter;
use App\Module\CrmAutomation\Api\Presenter\CrmAutomationSecretMasker;
use App\Module\CrmAutomation\Domain\Entity\CrmAutomationRule;
use App\Module\CrmAutomation\Domain\Enum\CrmAutomationEntity;
use App\Module\CrmAutomation\Domain\Enum\CrmAutomationEvent;
use App\Module\CrmAutomation\Domain\Enum\CrmAutomationTriggerType;
use App\Module\CrmAutomation\Domain\Exception\CrmAutomationRuleNameConflictException;
use App\Module\CrmAutomation\Domain\Exception\CrmAutomationRuleNotFoundException;
use App\Module\CrmAutomation\Domain\Exception\CrmAutomationRuleValidationException;
use App\Module\CrmAutomation\Domain\Exception\CrmAutomationRuleVersionConflictException;
use App\Module\CrmAutomation\Domain\Execution\CrmAutomationExecutionServiceInterface;
use App\Module\CrmAutomation\Domain\Execution\ExecutionRequest;
use App\Module\CrmAutomation\Domain\Service\CrmAutomationEntityGatewayInterface;
use App\Module\CrmAutomation\Domain\Service\CrmAutomationRuleServiceInterface;
use App\Module\Job\Domain\Enum\JobType;
use App\Module\Job\Domain\Service\JobServiceInterface;
use App\Module\LegalEntity\Domain\Exception\LegalEntityNotFoundException;
use App\Shared\Api\Pagination\PaginationParams;
use App\Shared\CurrentUser\CurrentUserIdHolder;
use LogicException;
use OpenApi\Attributes as OA;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Yiisoft\Http\Status;
use Yiisoft\Router\HydratorAttribute\RouteArgument;
use Yiisoft\Validator\Rule\BooleanValue;
use Yiisoft\Validator\Rule\In;
use Yiisoft\Validator\Rule\Integer;
use Yiisoft\Validator\Rule\Length;
use Yiisoft\Validator\Rule\Required;
use Yiisoft\Validator\Rule\StringValue;
use Yiisoft\Validator\ValidatorInterface;

use function array_is_list;
use function array_key_exists;
use function count;
use function filter_var;
use function in_array;
use function is_array;
use function is_bool;
use function strtolower;

use const FILTER_VALIDATE_BOOL;

/**
 * Управление правилами автоматизации CRM.
 *
 * CRUD, активация, копия, reorder, dry-run (`test`) и ручной запуск (`run`).
 * Dry-run не пишет в БД; ручной запуск ставит `crm:automation:run` в очередь
 * и поддерживает `Idempotency-Key`.
 */
final readonly class CrmAutomationRuleController
{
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
        private CrmAutomationRuleServiceInterface $service,
        private CrmAutomationExecutionServiceInterface $execution,
        private CrmAutomationEntityGatewayInterface $gateway,
        private JobServiceInterface $jobs,
        private CurrentUserIdHolder $currentUser,
        private ResponseFactory $responseFactory,
        private ValidatorInterface $validator,
    ) {}

    public function index(ServerRequestInterface $request): ResponseInterface
    {
        $query = $request->getQueryParams();

        $result = $this->validator->validate(
            $query,
            [
                'isActive' => [new BooleanValue(skipOnEmpty: true)],
                'entity' => [new In(CrmAutomationEntity::values(), skipOnEmpty: true)],
                'event' => [new In(CrmAutomationEvent::values(), skipOnEmpty: true)],
                'legalEntityId' => [new Integer(min: 1, skipOnEmpty: true)],
                'search' => [new StringValue(skipOnEmpty: true)],
            ] + PaginationParams::rules(),
        );

        if (!$result->isValid()) {
            return $this->responseFactory->failValidation($result);
        }

        $page = $this->service->list(
            isActive: isset($query['isActive']) ? $this->queryBool($query['isActive']) : null,
            entity: isset($query['entity']) ? (string) $query['entity'] : null,
            event: isset($query['event']) ? (string) $query['event'] : null,
            search: isset($query['search']) ? (string) $query['search'] : null,
            legalEntityId: isset($query['legalEntityId']) ? (int) $query['legalEntityId'] : null,
            params: PaginationParams::fromQuery($query),
        );

        return $this->responseFactory->paginated($page, new CrmAutomationRulePresenter());
    }

    public function view(#[RouteArgument] int $id): ResponseInterface
    {
        try {
            $rule = $this->service->get($id);
        } catch (CrmAutomationRuleNotFoundException) {
            return $this->responseFactory->notFound('Automation rule not found.');
        }

        return $this->responseFactory->success($rule, new CrmAutomationRulePresenter());
    }

    public function create(ServerRequestInterface $request): ResponseInterface
    {
        $data = $this->body($request);

        $result = $this->validator->validate($data, [
            'name' => [new Required(), new StringValue(), new Length(min: 1, max: 255)],
            'description' => [new StringValue(skipOnEmpty: true)],
            'entity' => [new Required(), new In(CrmAutomationEntity::values())],
            'event' => [new Required(), new In(CrmAutomationEvent::values())],
            'isActive' => [new BooleanValue(skipOnEmpty: true)],
            'priority' => [new Integer(min: 0, max: 100000, skipOnEmpty: true)],
            'stopOnMatch' => [new BooleanValue(skipOnEmpty: true)],
            'runOnce' => [new BooleanValue(skipOnEmpty: true)],
            'legalEntityId' => [new Integer(min: 1, skipOnEmpty: true)],
        ]);

        if (!$result->isValid()) {
            return $this->responseFactory->failValidation($result);
        }

        $conditions = $data['conditions'] ?? [];
        $actions = $data['actions'] ?? [];
        $targetFilter = $data['targetFilter'] ?? null;

        if (!is_array($conditions)) {
            return $this->validationFailure('Field "conditions" must be a JSON array/object.');
        }
        if (!is_array($actions)) {
            return $this->validationFailure('Field "actions" must be a JSON array.');
        }
        if ($targetFilter !== null && !is_array($targetFilter)) {
            return $this->validationFailure('Field "targetFilter" must be a JSON object or null.');
        }

        try {
            $rule = $this->service->create(
                name: (string) $data['name'],
                entity: (string) $data['entity'],
                event: (string) $data['event'],
                conditions: $conditions,
                actions: $actions,
                createdByUserId: $this->currentUserId(),
                description: isset($data['description']) ? (string) $data['description'] : null,
                isActive: isset($data['isActive']) ? $this->boolValue($data['isActive']) : true,
                priority: isset($data['priority']) ? (int) $data['priority'] : 100,
                stopOnMatch: isset($data['stopOnMatch']) ? $this->boolValue($data['stopOnMatch']) : false,
                runOnce: isset($data['runOnce']) ? $this->boolValue($data['runOnce']) : false,
                legalEntityId: isset($data['legalEntityId']) ? (int) $data['legalEntityId'] : null,
                targetFilter: $targetFilter,
            );
        } catch (CrmAutomationRuleNameConflictException $exception) {
            return $this->conflict($exception->getMessage());
        } catch (CrmAutomationRuleValidationException $exception) {
            return $this->validationFailure($exception->getMessage(), $exception->getErrors());
        } catch (LegalEntityNotFoundException $exception) {
            return $this->responseFactory->notFound($exception->getMessage());
        }

        return $this->responseFactory
            ->success($rule, new CrmAutomationRulePresenter())
            ->withStatus(Status::CREATED);
    }

    public function update(#[RouteArgument] int $id, ServerRequestInterface $request): ResponseInterface
    {
        $data = $this->body($request);

        $rules = [];
        if (array_key_exists('name', $data)) {
            $rules['name'] = [new StringValue(), new Length(min: 1, max: 255)];
        }
        if (array_key_exists('entity', $data)) {
            $rules['entity'] = [new In(CrmAutomationEntity::values())];
        }
        if (array_key_exists('event', $data)) {
            $rules['event'] = [new In(CrmAutomationEvent::values())];
        }
        if (array_key_exists('priority', $data)) {
            $rules['priority'] = [new Integer(min: 0, max: 100000)];
        }
        if (array_key_exists('isActive', $data)) {
            $rules['isActive'] = [new BooleanValue()];
        }
        if (array_key_exists('stopOnMatch', $data)) {
            $rules['stopOnMatch'] = [new BooleanValue()];
        }
        if (array_key_exists('runOnce', $data)) {
            $rules['runOnce'] = [new BooleanValue()];
        }
        if (array_key_exists('legalEntityId', $data) && $data['legalEntityId'] !== null) {
            $rules['legalEntityId'] = [new Integer(min: 1)];
        }
        if (array_key_exists('description', $data) && $data['description'] !== null) {
            $rules['description'] = [new StringValue()];
        }

        $result = $this->validator->validate($data, $rules);
        if (!$result->isValid()) {
            return $this->responseFactory->failValidation($result);
        }

        $changes = [];
        foreach (self::UPDATABLE_FIELDS as $field) {
            if (array_key_exists($field, $data)) {
                $changes[$field] = $data[$field];
            }
        }

        if ($changes === []) {
            return $this->validationFailure('At least one rule field must be provided.');
        }

        if (array_key_exists('conditions', $changes) && !is_array($changes['conditions'])) {
            return $this->validationFailure('Field "conditions" must be a JSON array/object.');
        }
        if (array_key_exists('actions', $changes) && !is_array($changes['actions'])) {
            return $this->validationFailure('Field "actions" must be a JSON array.');
        }
        if (
            array_key_exists('targetFilter', $changes)
            && $changes['targetFilter'] !== null
            && !is_array($changes['targetFilter'])
        ) {
            return $this->validationFailure('Field "targetFilter" must be a JSON object or null.');
        }

        try {
            $rule = $this->service->update($id, $changes);
        } catch (CrmAutomationRuleNotFoundException) {
            return $this->responseFactory->notFound('Automation rule not found.');
        } catch (CrmAutomationRuleNameConflictException $exception) {
            return $this->conflict($exception->getMessage());
        } catch (CrmAutomationRuleVersionConflictException $exception) {
            return $this->conflict($exception->getMessage());
        } catch (CrmAutomationRuleValidationException $exception) {
            return $this->validationFailure($exception->getMessage(), $exception->getErrors());
        } catch (LegalEntityNotFoundException $exception) {
            return $this->responseFactory->notFound($exception->getMessage());
        }

        return $this->responseFactory->success($rule, new CrmAutomationRulePresenter());
    }

    public function delete(#[RouteArgument] int $id): ResponseInterface
    {
        try {
            $this->service->delete($id);
        } catch (CrmAutomationRuleNotFoundException) {
            return $this->responseFactory->notFound('Automation rule not found.');
        }

        return $this->responseFactory->success(['deleted' => true]);
    }

    public function activate(#[RouteArgument] int $id): ResponseInterface
    {
        return $this->changeActivation($id, true);
    }

    public function deactivate(#[RouteArgument] int $id): ResponseInterface
    {
        return $this->changeActivation($id, false);
    }

    public function duplicate(#[RouteArgument] int $id): ResponseInterface
    {
        try {
            $rule = $this->service->duplicate($id, $this->currentUserId());
        } catch (CrmAutomationRuleNotFoundException) {
            return $this->responseFactory->notFound('Automation rule not found.');
        }

        return $this->responseFactory
            ->success($rule, new CrmAutomationRulePresenter())
            ->withStatus(Status::CREATED);
    }

    public function reorder(ServerRequestInterface $request): ResponseInterface
    {
        $data = $this->body($request);
        $items = array_is_list($data) ? $data : ($data['items'] ?? null);

        if (!is_array($items) || $items === []) {
            return $this->validationFailure('Body must be a non-empty array of {id, priority}.');
        }

        $normalized = [];
        foreach ($items as $item) {
            if (!is_array($item) || !isset($item['id'], $item['priority'])) {
                return $this->validationFailure('Each item must contain integer id and priority.');
            }

            $id = (int) $item['id'];
            $priority = (int) $item['priority'];
            if ($id < 1 || $priority < 0) {
                return $this->validationFailure('Each item must contain integer id >= 1 and priority >= 0.');
            }

            $normalized[] = ['id' => $id, 'priority' => $priority];
        }

        try {
            $this->service->reorder($normalized);
        } catch (CrmAutomationRuleNotFoundException $exception) {
            return $this->responseFactory->notFound($exception->getMessage());
        }

        return $this->responseFactory->success(['reordered' => count($normalized)]);
    }

    #[OA\Post(
        path: '/crm/automation/rules/{id}/test',
        summary: 'Dry-run правила на сущности',
        description: 'Проверяет условия и действия без записи в БД и без внешних вызовов. '
            . 'Возвращает matched, skippedReason, matchedPaths и plannedActions с ошибками по путям.',
        tags: ['CRM Automation'],
        parameters: [new OA\Parameter(name: 'id', in: 'path', required: true, schema: new OA\Schema(type: 'integer'))],
        requestBody: new OA\RequestBody(
            required: true,
            content: new OA\JsonContent(
                required: ['entityId'],
                properties: [new OA\Property(property: 'entityId', type: 'integer', minimum: 1)],
                type: 'object',
            ),
        ),
        responses: [
            new OA\Response(response: 200, description: 'Результат dry-run', content: new OA\JsonContent(type: 'object', additionalProperties: true)),
            new OA\Response(response: 403, description: 'Недостаточно прав', content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
            new OA\Response(response: 404, description: 'Правило или сущность не найдены', content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
            new OA\Response(response: 422, description: 'Ошибка валидации', content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
        ],
        security: [['bearerAuth' => []]],
    )]
    public function test(#[RouteArgument] int $id, ServerRequestInterface $request): ResponseInterface
    {
        try {
            $rule = $this->service->get($id);
        } catch (CrmAutomationRuleNotFoundException) {
            return $this->responseFactory->notFound('Automation rule not found.');
        }

        $data = $this->body($request);
        $entityId = isset($data['entityId']) ? (int) $data['entityId'] : 0;
        if ($entityId < 1) {
            return $this->validationFailure('Field "entityId" is required and must be positive.');
        }

        $snapshot = $this->gateway->snapshot($rule->getEntity(), $entityId);
        if ($snapshot === null) {
            return $this->responseFactory->notFound('Entity not found.');
        }

        $requestModel = $this->executionRequest($rule, $entityId, $snapshot, null, true);

        $dryRun = $this->execution->dryRun($rule, $requestModel);
        $dryRun['plannedActions'] = array_map(
            static function (array $planned): array {
                $planned['params'] = CrmAutomationSecretMasker::maskParams($planned['type'], $planned['params']);

                return $planned;
            },
            $dryRun['plannedActions'],
        );

        return $this->responseFactory->success($dryRun);
    }

    #[OA\Post(
        path: '/crm/automation/rules/{id}/run',
        summary: 'Ручной запуск правила',
        description: 'Ставит в очередь crm:automation:run. Поддерживает Idempotency-Key; '
            . 'повторный job с тем же ключом пропускается.',
        tags: ['CRM Automation'],
        parameters: [new OA\Parameter(name: 'id', in: 'path', required: true, schema: new OA\Schema(type: 'integer'))],
        requestBody: new OA\RequestBody(
            required: true,
            content: new OA\JsonContent(
                required: ['entityId'],
                properties: [new OA\Property(property: 'entityId', type: 'integer', minimum: 1)],
                type: 'object',
            ),
        ),
        responses: [
            new OA\Response(response: 202, description: 'Задача поставлена в очередь', content: new OA\JsonContent(type: 'object', additionalProperties: true)),
            new OA\Response(response: 403, description: 'Недостаточно прав', content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
            new OA\Response(response: 404, description: 'Правило или сущность не найдены', content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
            new OA\Response(response: 422, description: 'Ошибка валидации', content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
        ],
        security: [['bearerAuth' => []]],
    )]
    public function run(#[RouteArgument] int $id, ServerRequestInterface $request): ResponseInterface
    {
        try {
            $rule = $this->service->get($id);
        } catch (CrmAutomationRuleNotFoundException) {
            return $this->responseFactory->notFound('Automation rule not found.');
        }

        $data = $this->body($request);
        $entityId = isset($data['entityId']) ? (int) $data['entityId'] : 0;
        if ($entityId < 1) {
            return $this->validationFailure('Field "entityId" is required and must be positive.');
        }

        $snapshot = $this->gateway->snapshot($rule->getEntity(), $entityId);
        if ($snapshot === null) {
            return $this->responseFactory->notFound('Entity not found.');
        }

        $requestModel = $this->executionRequest(
            $rule,
            $entityId,
            $snapshot,
            $request->getHeaderLine('Idempotency-Key'),
            false,
        );
        $payload = [
            'entity' => $rule->getEntity()->value,
            'event' => $rule->getEvent()->value,
            'entityId' => $entityId,
            'legalEntityId' => $requestModel->legalEntityId,
            'before' => [],
            'after' => $snapshot,
            'eventVersion' => 1,
            'triggeredByType' => CrmAutomationTriggerType::User->value,
            'triggeredByUserId' => $this->currentUserId(),
            'ruleId' => $id,
            'idempotencyKey' => $requestModel->idempotencyKey,
            'causationChain' => [],
            'resumed' => false,
        ];

        $job = $this->jobs->enqueue(JobType::CrmAutomationRun, $payload, 3);

        return $this->responseFactory
            ->success([
                'jobId' => $job->getId(),
                'status' => 'queued',
                'idempotencyKey' => $requestModel->idempotencyKey,
            ])
            ->withStatus(Status::ACCEPTED);
    }

    /**
     * @param array<array-key, mixed> $snapshot
     */
    private function executionRequest(
        CrmAutomationRule $rule,
        int $entityId,
        array $snapshot,
        ?string $idempotencyKey,
        bool $dryRun,
    ): ExecutionRequest {
        $key = $idempotencyKey !== null && trim($idempotencyKey) !== ''
            ? $idempotencyKey
            : sprintf(
                'manual:%d:%d:%d:%s',
                $rule->getId() ?? 0,
                $entityId,
                $this->currentUserId(),
                bin2hex(random_bytes(8)),
            );

        return new ExecutionRequest(
            entity: $rule->getEntity(),
            event: $rule->getEvent(),
            entityId: $entityId,
            legalEntityId: isset($snapshot['legalEntityId']) ? (int) $snapshot['legalEntityId'] : $rule->getLegalEntityId(),
            before: [],
            after: $snapshot,
            eventVersion: 1,
            idempotencyKey: $key,
            triggeredByType: CrmAutomationTriggerType::User,
            triggeredByUserId: $this->currentUserId(),
            ruleId: (int) $rule->getId(),
            dryRun: $dryRun,
        );
    }

    private function changeActivation(int $id, bool $active): ResponseInterface
    {
        try {
            $rule = $active ? $this->service->activate($id) : $this->service->deactivate($id);
        } catch (CrmAutomationRuleNotFoundException) {
            return $this->responseFactory->notFound('Automation rule not found.');
        }

        return $this->responseFactory->success($rule, new CrmAutomationRulePresenter());
    }

    /**
     * @param array<string, string> $errors
     */
    private function validationFailure(string $message, array $errors = []): ResponseInterface
    {
        return $this->responseFactory->fail(
            $message,
            $errors === [] ? null : $errors,
            httpCode: Status::UNPROCESSABLE_ENTITY,
        );
    }

    private function conflict(string $message): ResponseInterface
    {
        return $this->responseFactory->fail($message, httpCode: Status::CONFLICT);
    }

    private function currentUserId(): int
    {
        $userId = $this->currentUser->get();
        if ($userId === null) {
            throw new LogicException('Authenticated user is required to mutate automation rules.');
        }

        return $userId;
    }

    /**
     * @return array<array-key, mixed>
     */
    private function body(ServerRequestInterface $request): array
    {
        $body = $request->getParsedBody();

        return is_array($body) ? $body : [];
    }

    private function boolValue(mixed $value): bool
    {
        return is_bool($value) ? $value : filter_var($value, FILTER_VALIDATE_BOOL);
    }

    /**
     * Query-параметр булева значения (`?isActive=false`) после валидации.
     */
    private function queryBool(mixed $value): bool
    {
        if (is_bool($value)) {
            return $value;
        }

        return !in_array(strtolower((string) $value), ['false', 'off', 'no', '0'], true);
    }
}

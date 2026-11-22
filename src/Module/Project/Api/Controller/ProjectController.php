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

namespace App\Module\Project\Api\Controller;

use App\Api\Shared\Presenter\CollectionPresenter;
use App\Api\Shared\ResponseFactory;
use App\Module\Auth\Domain\Exception\UserNotFoundException;
use App\Module\Auth\Domain\Repository\UserRepositoryInterface;
use App\Module\Counterparty\Domain\Exception\CounterpartyNotFoundException;
use App\Module\Counterparty\Domain\Repository\CounterpartyRepositoryInterface;
use App\Module\Project\Api\Presenter\ProjectMemberPresenter;
use App\Module\Project\Api\Presenter\ProjectNamePresenter;
use App\Module\Project\Api\Presenter\ProjectPresenter;
use App\Module\Project\Domain\Enum\ProjectMemberRole;
use App\Module\Project\Domain\Enum\ProjectStatus;
use App\Module\Project\Domain\Exception\ProjectAlreadyExistsException;
use App\Module\Project\Domain\Exception\ProjectInvalidPeriodException;
use App\Module\Project\Domain\Exception\ProjectMemberAlreadyExistsException;
use App\Module\Project\Domain\Exception\ProjectMemberNotFoundException;
use App\Module\Project\Domain\Exception\ProjectNotFoundException;
use App\Module\Project\Domain\Service\ProjectServiceInterface;
use App\Shared\Api\Pagination\PaginationParams;
use DateTimeImmutable;
use DateTimeZone;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Yiisoft\Http\Status;
use Yiisoft\Router\HydratorAttribute\RouteArgument;
use Yiisoft\Validator\Rule\Date\Date;
use Yiisoft\Validator\Rule\In;
use Yiisoft\Validator\Rule\Integer;
use Yiisoft\Validator\Rule\Length;
use Yiisoft\Validator\Rule\Regex;
use Yiisoft\Validator\Rule\Required;
use Yiisoft\Validator\Rule\StringValue;
use Yiisoft\Validator\RuleInterface;
use Yiisoft\Validator\ValidatorInterface;

use function array_filter;
use function array_key_exists;
use function array_map;
use function array_slice;
use function array_unique;
use function array_values;
use function ctype_digit;
use function explode;
use function is_array;
use function is_scalar;
use function intval;
use function trim;

use OpenApi\Attributes as OA;

final readonly class ProjectController
{
    private const PROFILE_FIELDS_MAX = 10000;

    private const NAMES_MAX = 200;

    public function __construct(
        private ProjectServiceInterface $projectService,
        private CounterpartyRepositoryInterface $counterpartyRepository,
        private UserRepositoryInterface $userRepository,
        private ResponseFactory $responseFactory,
        private ValidatorInterface $validator,
    ) {
    }

    #[OA\Get(
        path: '/projects',
        summary: 'Список проектов',
        description: 'Постраничный ответ: data = {items, total, page, perPage, pages}.',
        tags: ['Project'],
        parameters: [
            new OA\Parameter(name: 'page', in: 'query', required: false, schema: new OA\Schema(type: 'integer', minimum: 1, default: 1), description: 'Номер страницы (с 1)'),
            new OA\Parameter(name: 'perPage', in: 'query', required: false, schema: new OA\Schema(type: 'integer', minimum: 1, maximum: 200, default: 50), description: 'Размер страницы (1..200)'),
            new OA\Parameter(name: 'status', in: 'query', required: false, schema: new OA\Schema(type: 'string', enum: ProjectStatus::class), description: 'Фильтр по статусу: active|paused|completed|archived'),
            new OA\Parameter(name: 'search', in: 'query', required: false, schema: new OA\Schema(type: 'string', maxLength: 255), description: 'Поиск по названию или коду'),
        ],
        responses: [
            new OA\Response(response: 200, description: 'Страница списка проектов', content: new OA\JsonContent(ref: '#/components/schemas/PaginatedResponse')),
            new OA\Response(response: 422, description: 'Ошибка валидации', content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
            new OA\Response(response: 401, description: 'Требуется аутентификация', content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
            new OA\Response(response: 403, description: 'Доступ запрещён', content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
        ],
    )]
    public function index(ServerRequestInterface $request): ResponseInterface
    {
        $query = $request->getQueryParams();

        $result = $this->validator->validate($query, [
            ...PaginationParams::rules(),
            'status' => [new In(ProjectStatus::values(), skipOnEmpty: true)],
            'search' => [new StringValue(skipOnEmpty: true), new Length(max: 255, skipOnEmpty: true)],
        ]);

        if (!$result->isValid()) {
            return $this->responseFactory->failValidation($result);
        }

        $allowedIds = $request->getAttribute('allowedProjectIds');

        $page = $this->projectService->findPage(
            PaginationParams::fromQuery($query),
            isset($query['status']) && $query['status'] !== '' ? (string) $query['status'] : null,
            is_array($allowedIds) ? array_values(array_map(intval(...), $allowedIds)) : null,
            isset($query['search']) && $query['search'] !== '' ? trim((string) $query['search']) : null,
        );

        return $this->responseFactory->paginated($page, $this->presenter());
    }

    #[OA\Get(
        path: '/projects/names',
        summary: 'Названия проектов по списку id',
        description: 'Служебный batch-эндпоинт для подстановки названий в таблицы и селекторы. '
            . 'Мягко удалённые проекты не возвращаются; для ролей с ограничением по членству '
            . 'выдаются только доступные проекты. Максимум 200 id за запрос.',
        tags: ['Project'],
        parameters: [
            new OA\Parameter(
                name: 'ids',
                in: 'query',
                required: false,
                schema: new OA\Schema(type: 'string', example: '1,2,3'),
                description: 'Через запятую, только положительные целые (не более 200)',
            ),
        ],
        responses: [
            new OA\Response(response: 200, description: 'Список {id, name, code}', content: new OA\JsonContent(ref: '#/components/schemas/SuccessResponse')),
            new OA\Response(response: 422, description: 'Ошибка валидации', content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
            new OA\Response(response: 401, description: 'Требуется аутентификация', content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
            new OA\Response(response: 403, description: 'Доступ запрещён', content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
        ],
    )]
    public function names(ServerRequestInterface $request): ResponseInterface
    {
        $query = $request->getQueryParams();

        $result = $this->validator->validate($query, [
            'ids' => [
                new StringValue(skipOnEmpty: true),
                new Length(max: 4000, skipOnEmpty: true),
                new Regex(pattern: '/^\d+(,\d+)*$/', skipOnEmpty: true),
            ],
        ]);

        if (!$result->isValid()) {
            return $this->responseFactory->failValidation($result);
        }

        $rawIds = $query['ids'] ?? '';
        $ids = $this->parseIds(is_string($rawIds) ? $rawIds : '');
        $allowedIds = $request->getAttribute('allowedProjectIds');

        $projects = $this->projectService->findByIds(
            $ids,
            is_array($allowedIds) ? array_values(array_map(intval(...), $allowedIds)) : null,
        );

        return $this->responseFactory->success(
            $projects,
            new CollectionPresenter(new ProjectNamePresenter()),
        );
    }

    #[OA\Post(
        path: '/projects',
        summary: 'Создать проект',
        description: 'Автор автоматически становится участником проекта (роль manager).',
        tags: ['Project'],
        requestBody: new OA\RequestBody(
            required: true,
            content: new OA\JsonContent(
                required: ['name'],
                properties: [
                    new OA\Property(property: 'name', type: 'string', description: 'Название проекта'),
                    new OA\Property(property: 'code', type: 'string', nullable: true, description: 'Код/краткое обозначение (уникален)'),
                    new OA\Property(property: 'status', type: 'string', enum: ProjectStatus::class, default: 'active', description: 'Статус проекта'),
                    new OA\Property(property: 'startsAt', type: 'string', format: 'date', nullable: true, example: '2026-01-01'),
                    new OA\Property(property: 'endsAt', type: 'string', format: 'date', nullable: true, example: '2026-12-31'),
                    new OA\Property(property: 'budgetAmount', allOf: [new OA\Schema(ref: '#/components/schemas/MoneyMinor')], minimum: 1, nullable: true, description: 'Бюджет проекта в копейках'),
                    new OA\Property(property: 'currency', type: 'string', default: 'RUB', example: 'RUB'),
                    new OA\Property(property: 'customerId', type: 'integer', nullable: true, description: 'ID контрагента-заказчика'),
                    new OA\Property(property: 'responsibleUserId', type: 'integer', nullable: true, description: 'ID ответственного пользователя'),
                    new OA\Property(property: 'description', type: 'string', nullable: true),
                ],
                type: 'object',
            ),
        ),
        responses: [
            new OA\Response(response: 201, description: 'Проект создан'),
            new OA\Response(response: 404, description: 'Контрагент или пользователь не найдены', content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
            new OA\Response(response: 409, description: 'Проект с таким именем/кодом уже существует', content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
            new OA\Response(response: 422, description: 'Ошибка валидации', content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
            new OA\Response(response: 401, description: 'Требуется аутентификация', content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
            new OA\Response(response: 403, description: 'Доступ запрещён', content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
        ],
    )]
    public function create(ServerRequestInterface $request): ResponseInterface
    {
        $data = $this->parsedBody($request);

        $result = $this->validator->validate($data, $this->createRules());

        if (!$result->isValid()) {
            return $this->responseFactory->failValidation($result);
        }

        try {
            $project = $this->projectService->create(
                (string) $data['name'],
                $this->nullableString($data['code'] ?? null, 64),
                (string) ($data['status'] ?? ProjectStatus::ACTIVE->value),
                $this->nullableDate($data['startsAt'] ?? null),
                $this->nullableDate($data['endsAt'] ?? null),
                $this->nullablePositiveInt($data['budgetAmount'] ?? null),
                (string) ($data['currency'] ?? 'RUB'),
                $this->nullablePositiveInt($data['customerId'] ?? null),
                $this->nullablePositiveInt($data['responsibleUserId'] ?? null),
                $this->nullableString($data['description'] ?? null, self::PROFILE_FIELDS_MAX),
                $this->currentUserId($request),
            );
        } catch (ProjectAlreadyExistsException $exception) {
            return $this->conflict($exception->getMessage());
        } catch (ProjectInvalidPeriodException $exception) {
            return $this->unprocessable($exception->getMessage());
        } catch (CounterpartyNotFoundException) {
            return $this->responseFactory->notFound('Counterparty not found.');
        } catch (UserNotFoundException) {
            return $this->responseFactory->notFound('User not found.');
        } catch (\InvalidArgumentException $exception) {
            return $this->unprocessable($exception->getMessage());
        }

        return $this->responseFactory
            ->success($project, $this->presenter())
            ->withStatus(Status::CREATED);
    }

    #[OA\Get(
        path: '/projects/{id}',
        summary: 'Получить проект по id',
        tags: ['Project'],
        parameters: [
            new OA\Parameter(name: 'id', in: 'path', required: true, schema: new OA\Schema(type: 'integer'), description: 'ID проекта'),
        ],
        responses: [
            new OA\Response(response: 200, description: 'Проект найден'),
            new OA\Response(response: 404, description: 'Проект не найден', content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
            new OA\Response(response: 401, description: 'Требуется аутентификация', content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
            new OA\Response(response: 403, description: 'Доступ запрещён', content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
        ],
    )]
    public function view(#[RouteArgument] int $id): ResponseInterface
    {
        $project = $this->projectService->findById($id);

        if ($project === null) {
            return $this->responseFactory->notFound('Project not found.');
        }

        return $this->responseFactory->success($project, $this->presenter());
    }

    #[OA\Patch(
        path: '/projects/{id}',
        summary: 'Обновить проект',
        description: 'Присутствующие в теле поля применяются; null очищает nullable-поле.',
        tags: ['Project'],
        parameters: [
            new OA\Parameter(name: 'id', in: 'path', required: true, schema: new OA\Schema(type: 'integer'), description: 'ID проекта'),
        ],
        requestBody: new OA\RequestBody(
            required: true,
            content: new OA\JsonContent(
                properties: [
                    new OA\Property(property: 'name', type: 'string'),
                    new OA\Property(property: 'code', type: 'string', nullable: true),
                    new OA\Property(property: 'status', type: 'string', enum: ProjectStatus::class),
                    new OA\Property(property: 'startsAt', type: 'string', format: 'date', nullable: true),
                    new OA\Property(property: 'endsAt', type: 'string', format: 'date', nullable: true),
                    new OA\Property(property: 'budgetAmount', allOf: [new OA\Schema(ref: '#/components/schemas/MoneyMinor')], minimum: 1, nullable: true),
                    new OA\Property(property: 'currency', type: 'string'),
                    new OA\Property(property: 'customerId', type: 'integer', nullable: true),
                    new OA\Property(property: 'responsibleUserId', type: 'integer', nullable: true),
                    new OA\Property(property: 'description', type: 'string', nullable: true),
                ],
                type: 'object',
            ),
        ),
        responses: [
            new OA\Response(response: 200, description: 'Проект обновлён'),
            new OA\Response(response: 404, description: 'Проект, контрагент или пользователь не найдены', content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
            new OA\Response(response: 409, description: 'Проект с таким именем/кодом уже существует', content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
            new OA\Response(response: 422, description: 'Ошибка валидации', content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
            new OA\Response(response: 401, description: 'Требуется аутентификация', content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
            new OA\Response(response: 403, description: 'Доступ запрещён', content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
        ],
    )]
    public function update(#[RouteArgument] int $id, ServerRequestInterface $request): ResponseInterface
    {
        $data = $this->parsedBody($request);

        $rules = $this->updateRules($data);

        if ($rules === []) {
            return $this->unprocessable('Nothing to update: no fields provided.');
        }

        $result = $this->validator->validate($data, $rules);

        if (!$result->isValid()) {
            return $this->responseFactory->failValidation($result);
        }

        $changes = [];
        foreach ($rules as $key => $_) {
            $changes[$key] = $data[$key];
        }

        try {
            $this->projectService->update($id, $changes);
        } catch (ProjectNotFoundException) {
            return $this->responseFactory->notFound('Project not found.');
        } catch (ProjectAlreadyExistsException $exception) {
            return $this->conflict($exception->getMessage());
        } catch (ProjectInvalidPeriodException $exception) {
            return $this->unprocessable($exception->getMessage());
        } catch (CounterpartyNotFoundException) {
            return $this->responseFactory->notFound('Counterparty not found.');
        } catch (UserNotFoundException) {
            return $this->responseFactory->notFound('User not found.');
        } catch (\InvalidArgumentException $exception) {
            return $this->unprocessable($exception->getMessage());
        }

        return $this->view($id);
    }

    #[OA\Delete(
        path: '/projects/{id}',
        summary: 'Удалить проект',
        description: 'Мягкое удаление (восстановление — POST /projects/{id}/restore).',
        tags: ['Project'],
        parameters: [
            new OA\Parameter(name: 'id', in: 'path', required: true, schema: new OA\Schema(type: 'integer'), description: 'ID проекта'),
        ],
        responses: [
            new OA\Response(response: 200, description: 'Проект удалён'),
            new OA\Response(response: 404, description: 'Проект не найден', content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
            new OA\Response(response: 401, description: 'Требуется аутентификация', content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
            new OA\Response(response: 403, description: 'Доступ запрещён', content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
        ],
    )]
    public function delete(#[RouteArgument] int $id): ResponseInterface
    {
        try {
            $this->projectService->delete($id);
        } catch (ProjectNotFoundException) {
            return $this->responseFactory->notFound('Project not found.');
        }

        return $this->responseFactory->success();
    }

    #[OA\Post(
        path: '/projects/{id}/restore',
        summary: 'Восстановить проект',
        tags: ['Project'],
        parameters: [
            new OA\Parameter(name: 'id', in: 'path', required: true, schema: new OA\Schema(type: 'integer'), description: 'ID проекта'),
        ],
        responses: [
            new OA\Response(response: 200, description: 'Проект восстановлен'),
            new OA\Response(response: 404, description: 'Проект не найден', content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
            new OA\Response(response: 401, description: 'Требуется аутентификация', content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
            new OA\Response(response: 403, description: 'Доступ запрещён', content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
        ],
    )]
    public function restore(#[RouteArgument] int $id): ResponseInterface
    {
        try {
            $this->projectService->restore($id);
        } catch (ProjectNotFoundException) {
            return $this->responseFactory->notFound('Project not found.');
        }

        return $this->responseFactory->success();
    }

    #[OA\Get(
        path: '/projects/{id}/plan-vs-fact',
        summary: 'План-факт проекта за период',
        tags: ['Project'],
        parameters: [
            new OA\Parameter(name: 'id', in: 'path', required: true, schema: new OA\Schema(type: 'integer'), description: 'ID проекта'),
            new OA\Parameter(name: 'from', in: 'query', required: true, schema: new OA\Schema(type: 'string', format: 'date', example: '2026-01-01'), description: 'Начало периода (Y-m-d)'),
            new OA\Parameter(name: 'to', in: 'query', required: true, schema: new OA\Schema(type: 'string', format: 'date', example: '2026-03-31'), description: 'Конец периода (Y-m-d)'),
        ],
        responses: [
            new OA\Response(response: 200, description: 'План-факт: plan, income, expense, margin, variance, byCategory, outOfPlan'),
            new OA\Response(response: 404, description: 'Проект не найден', content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
            new OA\Response(response: 422, description: 'Ошибка валидации или from > to', content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
            new OA\Response(response: 401, description: 'Требуется аутентификация', content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
            new OA\Response(response: 403, description: 'Доступ запрещён', content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
        ],
    )]
    public function planVsFact(#[RouteArgument] int $id, ServerRequestInterface $request): ResponseInterface
    {
        $data = $request->getQueryParams();

        $result = $this->validator->validate($data, [
            'from' => [new Required(), new Date(format: 'php:Y-m-d')],
            'to' => [new Required(), new Date(format: 'php:Y-m-d')],
        ]);

        if (!$result->isValid()) {
            return $this->responseFactory->failValidation($result);
        }

        try {
            $plan = $this->projectService->planVsFact(
                $id,
                $this->parseDate((string) $data['from']),
                $this->parseDate((string) $data['to']),
            );
        } catch (ProjectNotFoundException) {
            return $this->responseFactory->notFound('Project not found.');
        } catch (\InvalidArgumentException) {
            return $this->unprocessable('From must be less than or equal to to.');
        }

        return $this->responseFactory->success($plan->toArray());
    }

    #[OA\Get(
        path: '/projects/{id}/members',
        summary: 'Участники проекта',
        tags: ['Project'],
        parameters: [
            new OA\Parameter(name: 'id', in: 'path', required: true, schema: new OA\Schema(type: 'integer'), description: 'ID проекта'),
        ],
        responses: [
            new OA\Response(response: 200, description: 'Список участников'),
            new OA\Response(response: 404, description: 'Проект не найден', content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
            new OA\Response(response: 401, description: 'Требуется аутентификация', content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
            new OA\Response(response: 403, description: 'Доступ запрещён', content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
        ],
    )]
    public function members(#[RouteArgument] int $id): ResponseInterface
    {
        try {
            $members = $this->projectService->members($id);
        } catch (ProjectNotFoundException) {
            return $this->responseFactory->notFound('Project not found.');
        }

        return $this->responseFactory->success(
            $members,
            new CollectionPresenter(new ProjectMemberPresenter($this->userRepository)),
        );
    }

    #[OA\Post(
        path: '/projects/{id}/members',
        summary: 'Добавить участника проекта',
        tags: ['Project'],
        parameters: [
            new OA\Parameter(name: 'id', in: 'path', required: true, schema: new OA\Schema(type: 'integer'), description: 'ID проекта'),
        ],
        requestBody: new OA\RequestBody(
            required: true,
            content: new OA\JsonContent(
                required: ['userId'],
                properties: [
                    new OA\Property(property: 'userId', type: 'string', description: 'ID пользователя (число строкой или числом)'),
                    new OA\Property(property: 'role', type: 'string', enum: ProjectMemberRole::class, default: 'member', description: 'Роль участника: manager|member|viewer'),
                ],
                type: 'object',
            ),
        ),
        responses: [
            new OA\Response(response: 201, description: 'Участник добавлен'),
            new OA\Response(response: 404, description: 'Проект или пользователь не найдены', content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
            new OA\Response(response: 409, description: 'Пользователь уже участник', content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
            new OA\Response(response: 422, description: 'Ошибка валидации', content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
            new OA\Response(response: 401, description: 'Требуется аутентификация', content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
            new OA\Response(response: 403, description: 'Доступ запрещён', content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
        ],
    )]
    public function addMember(#[RouteArgument] int $id, ServerRequestInterface $request): ResponseInterface
    {
        $data = $this->parsedBody($request);

        $result = $this->validator->validate($data, [
            'userId' => [new Required(), new Integer(min: 1)],
            'role' => [new In(ProjectMemberRole::values(), skipOnEmpty: true)],
        ]);

        if (!$result->isValid()) {
            return $this->responseFactory->failValidation($result);
        }

        try {
            $member = $this->projectService->addMember(
                $id,
                (int) $data['userId'],
                (string) ($data['role'] ?? ProjectMemberRole::MEMBER->value),
            );
        } catch (ProjectNotFoundException) {
            return $this->responseFactory->notFound('Project not found.');
        } catch (UserNotFoundException) {
            return $this->responseFactory->notFound('User not found.');
        } catch (ProjectMemberAlreadyExistsException $exception) {
            return $this->conflict($exception->getMessage());
        } catch (\InvalidArgumentException $exception) {
            return $this->unprocessable($exception->getMessage());
        }

        return $this->responseFactory
            ->success($member, new ProjectMemberPresenter($this->userRepository))
            ->withStatus(Status::CREATED);
    }

    #[OA\Delete(
        path: '/projects/{id}/members/{userId}',
        summary: 'Удалить участника проекта',
        tags: ['Project'],
        parameters: [
            new OA\Parameter(name: 'id', in: 'path', required: true, schema: new OA\Schema(type: 'integer'), description: 'ID проекта'),
            new OA\Parameter(name: 'userId', in: 'path', required: true, schema: new OA\Schema(type: 'string'), description: 'ID пользователя'),
        ],
        responses: [
            new OA\Response(response: 200, description: 'Участник удалён'),
            new OA\Response(response: 404, description: 'Проект или участник не найдены', content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
            new OA\Response(response: 401, description: 'Требуется аутентификация', content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
            new OA\Response(response: 403, description: 'Доступ запрещён', content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
        ],
    )]
    public function removeMember(
        #[RouteArgument] int $id,
        #[RouteArgument] string $userId,
    ): ResponseInterface {
        if (!ctype_digit($userId)) {
            return $this->responseFactory->notFound('Project member not found.');
        }

        try {
            $this->projectService->removeMember($id, (int) $userId);
        } catch (ProjectNotFoundException) {
            return $this->responseFactory->notFound('Project not found.');
        } catch (ProjectMemberNotFoundException) {
            return $this->responseFactory->notFound('Project member not found.');
        }

        return $this->responseFactory->success();
    }

    /**
     * Правила create (name обязателен).
     *
     * @return array<string, list<RuleInterface>>
     */
    private function createRules(): array
    {
        return [
            'name' => [new Required(), new StringValue(), new Length(max: 255)],
            'code' => [new StringValue(skipOnEmpty: true), new Length(max: 64, skipOnEmpty: true)],
            'status' => [new In(ProjectStatus::values(), skipOnEmpty: true)],
            'startsAt' => [new Date(format: 'php:Y-m-d', skipOnEmpty: true)],
            'endsAt' => [new Date(format: 'php:Y-m-d', skipOnEmpty: true)],
            'budgetAmount' => [new Integer(min: 1, skipOnEmpty: true)],
            'currency' => [new In(['RUB', 'USD', 'EUR'], skipOnEmpty: true)],
            'customerId' => [new Integer(min: 1, skipOnEmpty: true)],
            'responsibleUserId' => [new Integer(min: 1, skipOnEmpty: true)],
            'description' => [new StringValue(skipOnEmpty: true), new Length(max: self::PROFILE_FIELDS_MAX, skipOnEmpty: true)],
        ];
    }

    /**
     * Правила update — только для реально переданных ключей.
     *
     * @param array<string, mixed> $data
     * @return array<string, list<RuleInterface>>
     */
    private function updateRules(array $data): array
    {
        $all = $this->createRules();
        $rules = [];

        foreach ($all as $key => $_) {
            if (array_key_exists($key, $data)) {
                $rules[$key] = $all[$key];
            }
        }

        return $rules;
    }

    /**
     * @return array<string, mixed>
     */
    private function parsedBody(ServerRequestInterface $request): array
    {
        $body = $request->getParsedBody();

        if (!is_array($body)) {
            return [];
        }

        /** @var array<string, mixed> $body */
        return $body;
    }

    private function nullableDate(mixed $value): ?DateTimeImmutable
    {
        if ($value === null || $value === '') {
            return null;
        }

        return $this->parseDate((string) $value);
    }

    private function nullablePositiveInt(mixed $value): ?int
    {
        if ($value === null || $value === '') {
            return null;
        }

        return (int) $value;
    }

    private function nullableString(mixed $value, int $maxLength): ?string
    {
        if ($value === null || trim((string) $value) === '') {
            return null;
        }

        $result = trim((string) $value);

        if (mb_strlen($result) > $maxLength) {
            throw new \InvalidArgumentException("Value is too long (max {$maxLength} symbols).");
        }

        return $result;
    }

    private function currentUserId(ServerRequestInterface $request): int
    {
        $userId = $request->getAttribute('userId');

        return is_scalar($userId) && ctype_digit((string) $userId) ? (int) $userId : 0;
    }

    private function presenter(): ProjectPresenter
    {
        return new ProjectPresenter($this->counterpartyRepository, $this->userRepository);
    }

    private function parseDate(string $value): DateTimeImmutable
    {
        return new DateTimeImmutable($value, new DateTimeZone('UTC'));
    }

    /**
     * @return list<int>
     */
    private function parseIds(string $raw): array
    {
        $parts = array_filter(
            array_map(static fn (string $part): string => trim($part), explode(',', $raw)),
            static fn (string $part): bool => $part !== '',
        );

        /** @var list<int> $ids */
        $ids = array_values(array_unique(array_map(intval(...), $parts)));

        return array_slice($ids, 0, self::NAMES_MAX);
    }

    private function conflict(string $message): ResponseInterface
    {
        return $this->responseFactory->fail($message, httpCode: Status::CONFLICT);
    }

    private function unprocessable(string $message): ResponseInterface
    {
        return $this->responseFactory->fail($message, httpCode: Status::UNPROCESSABLE_ENTITY);
    }
}
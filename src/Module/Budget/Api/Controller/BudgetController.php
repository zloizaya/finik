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

namespace App\Module\Budget\Api\Controller;

use App\Api\Shared\Presenter\CollectionPresenter;
use App\Api\Shared\ResponseFactory;
use App\Module\Department\Domain\Exception\DepartmentValidationException;
use App\Module\Budget\Api\Presenter\BudgetPlanPresenter;
use App\Module\Budget\Api\Presenter\BudgetPresenter;
use App\Module\Budget\Domain\Exception\BudgetInvalidLimitException;
use App\Module\Budget\Domain\Exception\BudgetNotFoundException;
use App\Module\Budget\Domain\Service\BudgetServiceInterface;
use App\Module\Category\Domain\Exception\CategoryNotFoundException;
use App\Module\Category\Domain\Repository\CategoryRepositoryInterface;
use App\Module\Project\Domain\Exception\ProjectNotFoundException;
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
use Yiisoft\Validator\Rule\Required;
use Yiisoft\Validator\ValidatorInterface;

use function array_key_exists;
use function array_map;
use function array_values;
use function intval;
use function is_array;

use OpenApi\Attributes as OA;

final readonly class BudgetController
{
    public function __construct(
        private BudgetServiceInterface $budgetService,
        private ResponseFactory $responseFactory,
        private ValidatorInterface $validator,
        private CategoryRepositoryInterface $categoryRepository,
    ) {
    }

    #[OA\Get(
        path: '/budgets',
        summary: 'Список бюджетов',
        description: 'Постраничный ответ: data = {items, total, page, perPage, pages}.',
        tags: ['Budget'],
        parameters: [
            new OA\Parameter(name: 'page', in: 'query', required: false, schema: new OA\Schema(type: 'integer', minimum: 1, default: 1), description: 'Номер страницы (с 1)'),
            new OA\Parameter(name: 'perPage', in: 'query', required: false, schema: new OA\Schema(type: 'integer', minimum: 1, maximum: 200, default: 50), description: 'Размер страницы (1..200)'),
            new OA\Parameter(name: 'projectId', in: 'query', required: false, schema: new OA\Schema(type: 'integer'), description: 'Фильтр по проекту'),
        ],
        responses: [
            new OA\Response(response: 200, description: 'Страница списка бюджетов', content: new OA\JsonContent(ref: '#/components/schemas/PaginatedResponse')),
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
            'includeDeleted' => [new In(['true', 'false'], skipOnEmpty: true)],
            'projectId' => [new Integer(min: 1, skipOnEmpty: true)],
            'departmentId' => [new Integer(min: 1, skipOnEmpty: true)],
        ]);

        if (!$result->isValid()) {
            return $this->responseFactory->failValidation($result);
        }

        $allowedIds = $request->getAttribute('allowedBudgetIds');

        $page = $this->budgetService->findPage(
            PaginationParams::fromQuery($query),
            ($query['includeDeleted'] ?? '') === 'true',
            is_array($allowedIds) ? array_values(array_map(intval(...), $allowedIds)) : null,
            isset($query['projectId']) ? (int) $query['projectId'] : null,
            isset($query['departmentId']) ? (int) $query['departmentId'] : null,
        );

        return $this->responseFactory->paginated($page, new BudgetPresenter(categoryRepository: $this->categoryRepository));
    }

    #[OA\Get(
        path: '/budgets/{id}',
        summary: 'Получить бюджет по id',
        tags: ['Budget'],
        parameters: [
            new OA\Parameter(name: 'id', in: 'path', required: true, schema: new OA\Schema(type: 'integer'), description: 'ID бюджета'),
        ],
        responses: [
            new OA\Response(response: 200, description: 'Бюджет найден'),
            new OA\Response(response: 404, description: 'Бюджет не найден', content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
            new OA\Response(response: 401, description: 'Требуется аутентификация', content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
            new OA\Response(response: 403, description: 'Доступ запрещён', content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
        ],
    )]
    public function view(#[RouteArgument] int $id): ResponseInterface
    {
        $budget = $this->budgetService->findById($id);

        if ($budget === null) {
            return $this->responseFactory->notFound('Budget not found.');
        }

        return $this->responseFactory->success($budget, new BudgetPresenter(categoryRepository: $this->categoryRepository));
    }

    #[OA\Post(
        path: '/budgets',
        summary: 'Создать бюджет',
        tags: ['Budget'],
        requestBody: new OA\RequestBody(
            required: true,
            content: new OA\JsonContent(
                required: ['limit', 'periodStart', 'periodEnd'],
                properties: [
                    new OA\Property(property: 'limit', allOf: [new OA\Schema(ref: '#/components/schemas/MoneyMinor')], minimum: 1, description: 'Лимит в копейках'),
                    new OA\Property(property: 'periodStart', type: 'string', format: 'date', example: '2026-09-01', description: 'Начало периода (Y-m-d)'),
                    new OA\Property(property: 'periodEnd', type: 'string', format: 'date', example: '2026-09-30', description: 'Конец периода (Y-m-d)'),
                    new OA\Property(property: 'thresholdPercent', type: 'integer', minimum: 0, maximum: 100, default: 80, description: 'Порог оповещения (%)'),
                    new OA\Property(property: 'categoryId', type: 'integer', nullable: true, description: 'ID категории (null — все расходы)'),
                    new OA\Property(property: 'projectId', type: 'integer', nullable: true, description: 'ID проекта'),
                ],
                type: 'object',
            ),
        ),
        responses: [
            new OA\Response(response: 201, description: 'Бюджет создан'),
            new OA\Response(response: 404, description: 'Категория не найдена', content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
            new OA\Response(response: 422, description: 'Ошибка валидации или некорректный период/лимит', content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
            new OA\Response(response: 401, description: 'Требуется аутентификация', content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
            new OA\Response(response: 403, description: 'Доступ запрещён', content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
        ],
    )]
    public function create(ServerRequestInterface $request): ResponseInterface
    {
        $body = $request->getParsedBody();
        $data = is_array($body) ? $body : [];

        $result = $this->validator->validate($data, [
            'limit' => [new Required(), new Integer(min: 1)],
            'periodStart' => [new Required(), new Date(format: 'php:Y-m-d')],
            'periodEnd' => [new Required(), new Date(format: 'php:Y-m-d')],
            'thresholdPercent' => [new Integer(min: 0, max: 100, skipOnEmpty: true)],
            'categoryId' => [new Integer(min: 1, skipOnEmpty: true)],
            'projectId' => [new Integer(min: 1, skipOnEmpty: true)],
        ]);

        if (!$result->isValid()) {
            return $this->responseFactory->failValidation($result);
        }

        try {
            $budget = $this->budgetService->create(
                (int) $data['limit'],
                $this->parseDate((string) $data['periodStart']),
                $this->parseDate((string) $data['periodEnd']),
                isset($data['thresholdPercent']) ? (int) $data['thresholdPercent'] : 80,
                isset($data['categoryId']) ? (int) $data['categoryId'] : null,
                isset($data['projectId']) ? (int) $data['projectId'] : null,
                isset($data['departmentId']) ? (int) $data['departmentId'] : null,
            );
        } catch (BudgetInvalidLimitException) {
            return $this->responseFactory->fail(
                'Budget limit must be positive.',
                httpCode: Status::UNPROCESSABLE_ENTITY,
            );
        } catch (CategoryNotFoundException) {
            return $this->responseFactory->notFound('Category not found.');
        } catch (ProjectNotFoundException) {
            return $this->responseFactory->notFound('Project not found.');
        } catch (DepartmentValidationException $e) {
            return $this->responseFactory->fail($e->getMessage(), httpCode: Status::UNPROCESSABLE_ENTITY);
        } catch (\InvalidArgumentException) {
            return $this->responseFactory->fail(
                'Period start must be less than period end.',
                httpCode: Status::UNPROCESSABLE_ENTITY,
            );
        }

        return $this->responseFactory
            ->success($budget, new BudgetPresenter(categoryRepository: $this->categoryRepository))
            ->withStatus(Status::CREATED);
    }

    #[OA\Patch(
        path: '/budgets/{id}',
        summary: 'Обновить бюджет',
        description: 'periodStart и periodEnd передаются только вместе.',
        tags: ['Budget'],
        parameters: [
            new OA\Parameter(name: 'id', in: 'path', required: true, schema: new OA\Schema(type: 'integer'), description: 'ID бюджета'),
        ],
        requestBody: new OA\RequestBody(
            required: true,
            content: new OA\JsonContent(
                properties: [
                    new OA\Property(property: 'limit', allOf: [new OA\Schema(ref: '#/components/schemas/MoneyMinor')], minimum: 1, description: 'Лимит в копейках'),
                    new OA\Property(property: 'periodStart', type: 'string', format: 'date', example: '2026-09-01'),
                    new OA\Property(property: 'periodEnd', type: 'string', format: 'date', example: '2026-09-30'),
                    new OA\Property(property: 'thresholdPercent', type: 'integer', minimum: 0, maximum: 100),
                    new OA\Property(property: 'categoryId', type: 'integer', nullable: true),
                    new OA\Property(property: 'projectId', type: 'integer', nullable: true),
                ],
                type: 'object',
            ),
        ),
        responses: [
            new OA\Response(response: 200, description: 'Бюджет обновлён'),
            new OA\Response(response: 404, description: 'Бюджет или категория не найдены', content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
            new OA\Response(response: 422, description: 'Ошибка валидации или некорректный период/лимит', content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
            new OA\Response(response: 401, description: 'Требуется аутентификация', content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
            new OA\Response(response: 403, description: 'Доступ запрещён', content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
        ],
    )]
    public function update(#[RouteArgument] int $id, ServerRequestInterface $request): ResponseInterface
    {
        $body = $request->getParsedBody();
        $data = is_array($body) ? $body : [];

        $result = $this->validator->validate($data, [
            'limit' => [new Integer(min: 1, skipOnEmpty: true)],
            'periodStart' => [new Date(format: 'php:Y-m-d', skipOnEmpty: true)],
            'periodEnd' => [new Date(format: 'php:Y-m-d', skipOnEmpty: true)],
            'thresholdPercent' => [new Integer(min: 0, max: 100, skipOnEmpty: true)],
            'categoryId' => [new Integer(min: 1, skipOnEmpty: true)],
            'projectId' => [new Integer(min: 1, skipOnEmpty: true)],
        ]);

        if (!$result->isValid()) {
            return $this->responseFactory->failValidation($result);
        }

        if ((isset($data['periodStart']) xor isset($data['periodEnd']))) {
            return $this->responseFactory->fail(
                'Both periodStart and periodEnd must be provided together.',
                httpCode: Status::UNPROCESSABLE_ENTITY,
            );
        }

        try {
            $this->budgetService->update(
                $id,
                isset($data['limit']) ? (int) $data['limit'] : null,
                isset($data['periodStart'])
                    ? $this->parseDate((string) $data['periodStart'])
                    : null,
                isset($data['periodEnd'])
                    ? $this->parseDate((string) $data['periodEnd'])
                    : null,
                isset($data['thresholdPercent']) ? (int) $data['thresholdPercent'] : null,
                isset($data['categoryId']) ? (int) $data['categoryId'] : null,
                array_key_exists('categoryId', $data),
                isset($data['projectId']) ? (int) $data['projectId'] : null,
                array_key_exists('projectId', $data),
                isset($data['departmentId']) ? (int) $data['departmentId'] : null,
            );
        } catch (BudgetNotFoundException) {
            return $this->responseFactory->notFound('Budget not found.');
        } catch (BudgetInvalidLimitException) {
            return $this->responseFactory->fail(
                'Budget limit must be positive.',
                httpCode: Status::UNPROCESSABLE_ENTITY,
            );
        } catch (CategoryNotFoundException) {
            return $this->responseFactory->notFound('Category not found.');
        } catch (ProjectNotFoundException) {
            return $this->responseFactory->notFound('Project not found.');
        } catch (DepartmentValidationException $e) {
            return $this->responseFactory->fail($e->getMessage(), httpCode: Status::UNPROCESSABLE_ENTITY);
        } catch (\InvalidArgumentException) {
            return $this->responseFactory->fail(
                'Period start must be less than period end.',
                httpCode: Status::UNPROCESSABLE_ENTITY,
            );
        }

        return $this->view($id);
    }

    #[OA\Get(
        path: '/budgets/{id}/usage',
        summary: 'Использование бюджета',
        tags: ['Budget'],
        parameters: [
            new OA\Parameter(name: 'id', in: 'path', required: true, schema: new OA\Schema(type: 'integer'), description: 'ID бюджета'),
        ],
        responses: [
            new OA\Response(response: 200, description: 'Использование бюджета (spent, limit, percent, thresholdPercent, thresholdExceeded)'),
            new OA\Response(response: 404, description: 'Бюджет не найден', content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
            new OA\Response(response: 401, description: 'Требуется аутентификация', content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
            new OA\Response(response: 403, description: 'Доступ запрещён', content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
        ],
    )]
    public function usage(#[RouteArgument] int $id): ResponseInterface
    {
        try {
            $usage = $this->budgetService->usage($id);
        } catch (BudgetNotFoundException) {
            return $this->responseFactory->notFound('Budget not found.');
        }

        return $this->responseFactory->success([
            'spent' => $usage->getSpent(),
            'limit' => $usage->getLimit(),
            'percent' => $usage->percent,
            'thresholdPercent' => $usage->getThresholdPercent(),
            'thresholdExceeded' => $usage->isThresholdExceeded(),
        ]);
    }

    #[OA\Delete(
        path: '/budgets/{id}',
        summary: 'Удалить бюджет',
        tags: ['Budget'],
        parameters: [
            new OA\Parameter(name: 'id', in: 'path', required: true, schema: new OA\Schema(type: 'integer'), description: 'ID бюджета'),
        ],
        responses: [
            new OA\Response(response: 200, description: 'Бюджет удалён'),
            new OA\Response(response: 404, description: 'Бюджет не найден', content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
            new OA\Response(response: 401, description: 'Требуется аутентификация', content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
            new OA\Response(response: 403, description: 'Доступ запрещён', content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
        ],
    )]
    public function delete(#[RouteArgument] int $id): ResponseInterface
    {
        try {
            $this->budgetService->delete($id);
        } catch (BudgetNotFoundException) {
            return $this->responseFactory->notFound('Budget not found.');
        }

        return $this->responseFactory->success();
    }

    #[OA\Post(
        path: '/budgets/{id}/restore',
        summary: 'Восстановить бюджет (soft delete)',
        tags: ['Budget'],
        parameters: [
            new OA\Parameter(name: 'id', in: 'path', required: true, schema: new OA\Schema(type: 'integer'), description: 'ID бюджета'),
        ],
        responses: [
            new OA\Response(response: 200, description: 'Бюджет восстановлен'),
            new OA\Response(response: 404, description: 'Бюджет не найден', content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
            new OA\Response(response: 401, description: 'Требуется аутентификация', content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
            new OA\Response(response: 403, description: 'Доступ запрещён', content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
        ],
    )]
    public function restore(#[RouteArgument] int $id): ResponseInterface
    {
        try {
            $this->budgetService->restore($id);
        } catch (BudgetNotFoundException) {
            return $this->responseFactory->notFound('Budget not found.');
        }

        return $this->view($id);
    }

    #[OA\Get(
        path: '/budgets/{id}/plan',
        summary: 'План бюджета: дефолтный месячный план и периодические планы',
        tags: ['Budget'],
        parameters: [
            new OA\Parameter(name: 'id', in: 'path', required: true, schema: new OA\Schema(type: 'integer'), description: 'ID бюджета'),
        ],
        responses: [
            new OA\Response(response: 200, description: 'План бюджета: {planAmount, plans}'),
            new OA\Response(response: 404, description: 'Бюджет не найден', content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
            new OA\Response(response: 401, description: 'Требуется аутентификация', content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
            new OA\Response(response: 403, description: 'Доступ запрещён', content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
        ],
    )]
    public function plan(#[RouteArgument] int $id): ResponseInterface
    {
        $plan = $this->budgetService->getPlan($id);

        return $this->responseFactory->success([
            'planAmount' => $plan['planAmount'],
            'plans' => (new CollectionPresenter(new BudgetPlanPresenter()))->present($plan['plans']),
        ]);
    }

    #[OA\Post(
        path: '/budgets/{id}/plan',
        summary: 'Задать дефолтный месячный план бюджета (или очистить)',
        tags: ['Budget'],
        parameters: [
            new OA\Parameter(name: 'id', in: 'path', required: true, schema: new OA\Schema(type: 'integer'), description: 'ID бюджета'),
        ],
        requestBody: new OA\RequestBody(
            required: true,
            content: new OA\JsonContent(
                required: ['planAmount'],
                properties: [
                    new OA\Property(property: 'planAmount', allOf: [new OA\Schema(ref: '#/components/schemas/MoneyMinor')], minimum: 1, nullable: true, description: 'Месячный план в копейках; null — очистить'),
                ],
                type: 'object',
            ),
        ),
        responses: [
            new OA\Response(response: 200, description: 'План обновлён'),
            new OA\Response(response: 404, description: 'Бюджет не найден', content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
            new OA\Response(response: 422, description: 'Ошибка валидации или неположительный план', content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
            new OA\Response(response: 401, description: 'Требуется аутентификация', content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
            new OA\Response(response: 403, description: 'Доступ запрещён', content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
        ],
    )]
    public function updatePlan(#[RouteArgument] int $id, ServerRequestInterface $request): ResponseInterface
    {
        $body = $request->getParsedBody();
        $data = is_array($body) ? $body : [];

        $result = $this->validator->validate($data, [
            'planAmount' => [new Integer(min: 1, skipOnEmpty: true)],
        ]);

        if (!$result->isValid()) {
            return $this->responseFactory->failValidation($result);
        }

        $hasPlanAmount = array_key_exists('planAmount', $data);

        if (!$hasPlanAmount) {
            return $this->responseFactory->fail(
                'planAmount is required (null to clear).',
                httpCode: Status::UNPROCESSABLE_ENTITY,
            );
        }

        try {
            $this->budgetService->setPlanAmount(
                $id,
                $data['planAmount'] === null ? null : (int) $data['planAmount'],
            );
        } catch (BudgetNotFoundException) {
            return $this->responseFactory->notFound('Budget not found.');
        } catch (BudgetInvalidLimitException) {
            return $this->responseFactory->fail(
                'Plan amount must be positive.',
                httpCode: Status::UNPROCESSABLE_ENTITY,
            );
        }

        return $this->responseFactory->success();
    }

    #[OA\Get(
        path: '/budgets/{id}/plan-vs-fact',
        summary: 'План-факт по месяцам',
        tags: ['Budget'],
        parameters: [
            new OA\Parameter(name: 'id', in: 'path', required: true, schema: new OA\Schema(type: 'integer'), description: 'ID бюджета'),
            new OA\Parameter(name: 'from', in: 'query', required: true, schema: new OA\Schema(type: 'string', format: 'date', example: '2026-09-01'), description: 'Начало периода (Y-m-d)'),
            new OA\Parameter(name: 'to', in: 'query', required: true, schema: new OA\Schema(type: 'string', format: 'date', example: '2026-12-31'), description: 'Конец периода (Y-m-d)'),
            new OA\Parameter(name: 'projectId', in: 'query', required: false, schema: new OA\Schema(type: 'integer'), description: 'Фильтр фактических расходов по проекту'),
        ],
        responses: [
            new OA\Response(response: 200, description: 'План-факт: rows по месяцам + totals'),
            new OA\Response(response: 404, description: 'Бюджет не найден', content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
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
            'projectId' => [new Integer(min: 1, skipOnEmpty: true)],
        ]);

        if (!$result->isValid()) {
            return $this->responseFactory->failValidation($result);
        }

        try {
            $plan = $this->budgetService->planVsFact(
                $id,
                $this->parseDate((string) $data['from']),
                $this->parseDate((string) $data['to']),
                isset($data['projectId']) ? (int) $data['projectId'] : null,
            );
        } catch (BudgetNotFoundException) {
            return $this->responseFactory->notFound('Budget not found.');
        } catch (DepartmentValidationException $e) {
            return $this->responseFactory->fail($e->getMessage(), httpCode: Status::UNPROCESSABLE_ENTITY);
        } catch (\InvalidArgumentException) {
            return $this->responseFactory->fail(
                'From must be less than or equal to to.',
                httpCode: Status::UNPROCESSABLE_ENTITY,
            );
        }

        return $this->responseFactory->success([
            'planned' => $plan['totals']['planned'],
            'actual' => $plan['totals']['actual'],
            'variance' => $plan['totals']['variance'],
            'variancePercent' => $plan['totals']['variancePercent'],
            'byPeriod' => $plan['rows'],
        ]);
    }

    private function parseDate(string $value): DateTimeImmutable
    {
        return new DateTimeImmutable($value, new DateTimeZone('UTC'));
    }
}
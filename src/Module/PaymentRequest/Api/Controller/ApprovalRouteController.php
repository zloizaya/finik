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

namespace App\Module\PaymentRequest\Api\Controller;

use App\Api\Shared\ResponseFactory;
use App\Module\PaymentRequest\Api\Presenter\ApprovalRoutePresenter;
use App\Module\PaymentRequest\Domain\Exception\ApprovalRouteNotFoundException;
use App\Module\PaymentRequest\Domain\Enum\StepMode;
use App\Module\PaymentRequest\Domain\Service\ApprovalRouteServiceInterface;
use App\Shared\Api\Pagination\PaginationParams;
use OpenApi\Attributes as OA;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Yiisoft\Http\Status;
use Yiisoft\Router\HydratorAttribute\RouteArgument;
use Yiisoft\Validator\Rule\BooleanValue;
use Yiisoft\Validator\Rule\In;
use Yiisoft\Validator\Rule\Length;
use Yiisoft\Validator\Rule\Required;
use Yiisoft\Validator\Rule\StringValue;
use Yiisoft\Validator\RuleInterface;
use Yiisoft\Validator\ValidatorInterface;

use function array_key_exists;
use function ctype_digit;
use function in_array;
use function is_array;
use function is_int;
use function is_string;
use function trim;

final readonly class ApprovalRouteController
{
    public function __construct(
        private ApprovalRouteServiceInterface $routes,
        private ResponseFactory $responseFactory,
        private ValidatorInterface $validator,
    ) {
    }

    #[OA\Get(
        path: '/approval-routes',
        summary: 'Список маршрутов согласования',
        tags: ['PaymentRequest'],
        parameters: [
            new OA\Parameter(name: 'page', in: 'query', required: false, schema: new OA\Schema(type: 'integer', minimum: 1, default: 1), description: 'Номер страницы (с 1)'),
            new OA\Parameter(name: 'perPage', in: 'query', required: false, schema: new OA\Schema(type: 'integer', minimum: 1, maximum: 200, default: 50), description: 'Размер страницы (1..200)'),
            new OA\Parameter(name: 'isActive', in: 'query', required: false, schema: new OA\Schema(type: 'string', enum: ['1', '0']), description: 'Фильтр по активности'),
        ],
        responses: [
            new OA\Response(response: 200, description: 'Страница списка маршрутов'),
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
            'isActive' => [new BooleanValue(skipOnEmpty: true)],
        ]);

        if (!$result->isValid()) {
            return $this->responseFactory->failValidation($result);
        }

        $isActive = null;
        if (isset($query['isActive']) && $query['isActive'] !== '') {
            $isActive = $query['isActive'] === '1' || $query['isActive'] === 'true' || $query['isActive'] === true;
        }

        $page = $this->routes->findPage(PaginationParams::fromQuery($query), $isActive);

        return $this->responseFactory->paginated($page, new ApprovalRoutePresenter());
    }

    #[OA\Post(
        path: '/approval-routes',
        summary: 'Создать маршрут согласования',
        description: 'condition — условия срабатывания (amount.from/to, projectId, categoryId); steps — шаги согласования (order, role или userId, mode all|any).',
        tags: ['PaymentRequest'],
        requestBody: new OA\RequestBody(
            required: true,
            content: new OA\JsonContent(
                required: ['name', 'steps'],
                properties: [
                    new OA\Property(property: 'name', type: 'string', description: 'Название маршрута'),
                    new OA\Property(property: 'condition', type: 'object', nullable: true),
                    new OA\Property(property: 'steps', type: 'array', items: new OA\Items(type: 'object'), description: 'Хотя бы один шаг'),
                ],
                type: 'object',
            ),
        ),
        responses: [
            new OA\Response(response: 201, description: 'Маршрут создан'),
            new OA\Response(response: 422, description: 'Ошибка валидации', content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
            new OA\Response(response: 401, description: 'Требуется аутентификация', content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
            new OA\Response(response: 403, description: 'Доступ запрещён', content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
        ],
    )]
    public function create(ServerRequestInterface $request): ResponseInterface
    {
        $data = $this->parsedBody($request);

        $result = $this->validator->validate($data, [
            'name' => [new Required(), new StringValue(), new Length(max: 128)],
            'steps' => [new Required()],
        ]);

        if (!$result->isValid()) {
            return $this->responseFactory->failValidation($result);
        }

        try {
            $route = $this->routes->create(
                trim((string) $data['name']),
                $this->normalizeCondition($data['condition'] ?? null),
                $this->normalizeSteps($data['steps']),
            );
        } catch (\InvalidArgumentException $exception) {
            return $this->unprocessable($exception->getMessage());
        }

        return $this->responseFactory
            ->success($route, new ApprovalRoutePresenter())
            ->withStatus(Status::CREATED);
    }

    #[OA\Get(
        path: '/approval-routes/{id}',
        summary: 'Получить маршрут согласования по id',
        tags: ['PaymentRequest'],
        parameters: [
            new OA\Parameter(name: 'id', in: 'path', required: true, schema: new OA\Schema(type: 'integer'), description: 'ID маршрута'),
        ],
        responses: [
            new OA\Response(response: 200, description: 'Маршрут найден'),
            new OA\Response(response: 404, description: 'Маршрут не найден', content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
            new OA\Response(response: 401, description: 'Требуется аутентификация', content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
            new OA\Response(response: 403, description: 'Доступ запрещён', content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
        ],
    )]
    public function view(#[RouteArgument] int $id): ResponseInterface
    {
        $route = $this->routes->findById($id);

        if ($route === null) {
            return $this->responseFactory->notFound('Approval route not found.');
        }

        return $this->responseFactory->success($route, new ApprovalRoutePresenter());
    }

    #[OA\Patch(
        path: '/approval-routes/{id}',
        summary: 'Обновить маршрут согласования',
        description: 'Присутствующие в теле поля применяются.',
        tags: ['PaymentRequest'],
        parameters: [
            new OA\Parameter(name: 'id', in: 'path', required: true, schema: new OA\Schema(type: 'integer'), description: 'ID маршрута'),
        ],
        requestBody: new OA\RequestBody(
            required: true,
            content: new OA\JsonContent(
                properties: [
                    new OA\Property(property: 'name', type: 'string'),
                    new OA\Property(property: 'condition', type: 'object', nullable: true),
                    new OA\Property(property: 'steps', type: 'array', items: new OA\Items(type: 'object')),
                    new OA\Property(property: 'isActive', type: 'boolean'),
                ],
                type: 'object',
            ),
        ),
        responses: [
            new OA\Response(response: 200, description: 'Маршрут обновлён'),
            new OA\Response(response: 404, description: 'Маршрут не найден', content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
            new OA\Response(response: 422, description: 'Ошибка валидации', content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
            new OA\Response(response: 401, description: 'Требуется аутентификация', content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
            new OA\Response(response: 403, description: 'Доступ запрещён', content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
        ],
    )]
    public function update(#[RouteArgument] int $id, ServerRequestInterface $request): ResponseInterface
    {
        $data = $this->parsedBody($request);

        $all = [
            'name' => [new StringValue(), new Length(max: 128)],
            'condition' => [],
            'steps' => [],
            'isActive' => [new BooleanValue(skipOnEmpty: true)],
        ];

        $rules = [];
        foreach ($all as $key => $_) {
            if (array_key_exists($key, $data)) {
                $rules[$key] = $all[$key];
            }
        }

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
            if (array_key_exists('condition', $changes)) {
                $changes['condition'] = $this->normalizeCondition($changes['condition']);
            }
            if (array_key_exists('steps', $changes)) {
                $changes['steps'] = $this->normalizeSteps($changes['steps']);
            }
            if (array_key_exists('isActive', $changes)) {
                $changes['isActive'] = (bool) $changes['isActive'];
            }

            $route = $this->routes->update($id, $changes);
        } catch (ApprovalRouteNotFoundException) {
            return $this->responseFactory->notFound('Approval route not found.');
        } catch (\InvalidArgumentException $exception) {
            return $this->unprocessable($exception->getMessage());
        }

        return $this->responseFactory->success($route, new ApprovalRoutePresenter());
    }

    #[OA\Delete(
        path: '/approval-routes/{id}',
        summary: 'Удалить маршрут согласования',
        tags: ['PaymentRequest'],
        parameters: [
            new OA\Parameter(name: 'id', in: 'path', required: true, schema: new OA\Schema(type: 'integer'), description: 'ID маршрута'),
        ],
        responses: [
            new OA\Response(response: 200, description: 'Маршрут удалён'),
            new OA\Response(response: 404, description: 'Маршрут не найден', content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
            new OA\Response(response: 401, description: 'Требуется аутентификация', content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
            new OA\Response(response: 403, description: 'Доступ запрещён', content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
        ],
    )]
    public function delete(#[RouteArgument] int $id): ResponseInterface
    {
        try {
            $this->routes->delete($id);
        } catch (ApprovalRouteNotFoundException) {
            return $this->responseFactory->notFound('Approval route not found.');
        }

        return $this->responseFactory->success();
    }

    /**
     * condition: ассоциативный массив {amount?, projectId?, categoryId?}; [] = пусто.
     *
     * @return array<string, mixed>
     */
    private function normalizeCondition(mixed $value): array
    {
        if ($value === null || $value === '') {
            return [];
        }

        if (!is_array($value)) {
            throw new \InvalidArgumentException('Condition must be an object.');
        }

        foreach ($value as $key => $_) {
            if (!is_string($key)) {
                throw new \InvalidArgumentException('Condition keys must be strings.');
            }
        }

        /** @var array<string, mixed> $value */
        return $value;
    }

    /**
     * steps: непустой список; каждый шаг — {order, mode, и одно из role|userId}.
     *
     * @return list<array{order: int, mode: string, role?: string, userId?: int}>
     */
    private function normalizeSteps(mixed $value): array
    {
        if (!is_array($value) || $value === []) {
            throw new \InvalidArgumentException('Steps must be a non-empty array.');
        }

        $steps = [];
        foreach ($value as $index => $step) {
            if (!is_array($step)) {
                throw new \InvalidArgumentException("Step {$index} must be an object.");
            }

            if (!isset($step['order']) || !is_int($step['order']) || $step['order'] < 1) {
                throw new \InvalidArgumentException("Step {$index}: order must be an integer >= 1.");
            }
            if (!isset($step['mode']) || !is_string($step['mode']) || !in_array($step['mode'], StepMode::values(), true)) {
                throw new \InvalidArgumentException("Step {$index}: mode must be one of " . implode('|', StepMode::values()) . '.');
            }
            if (!isset($step['role']) && !isset($step['userId'])) {
                throw new \InvalidArgumentException("Step {$index}: role or userId is required.");
            }

            $normalized = [
                'order' => $step['order'],
                'mode' => $step['mode'],
            ];
            if (isset($step['role'])) {
                if (!is_string($step['role'])) {
                    throw new \InvalidArgumentException("Step {$index}: role must be a string.");
                }
                $normalized['role'] = $step['role'];
            }
            if (isset($step['userId'])) {
                if (is_string($step['userId']) && ctype_digit($step['userId'])) {
                    $step['userId'] = (int) $step['userId'];
                }
                if (!is_int($step['userId']) || $step['userId'] < 1) {
                    throw new \InvalidArgumentException("Step {$index}: userId must be a positive integer.");
                }
                $normalized['userId'] = $step['userId'];
            }

            $steps[] = $normalized;
        }

        return $steps;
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

    private function unprocessable(string $message): ResponseInterface
    {
        return $this->responseFactory->fail($message, httpCode: Status::UNPROCESSABLE_ENTITY);
    }
}
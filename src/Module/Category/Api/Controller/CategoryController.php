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

namespace App\Module\Category\Api\Controller;

use App\Api\Shared\Presenter\CollectionPresenter;
use App\Api\Shared\ResponseFactory;
use App\Module\Category\Api\Presenter\CategoryPresenter;
use App\Module\Category\Domain\Exception\CategoryHasChildrenException;
use App\Module\Category\Domain\Exception\CategoryHasTransactionsException;
use App\Module\Category\Domain\Exception\CategoryInvalidMoveException;
use App\Module\Category\Domain\Exception\CategoryNotFoundException;
use App\Module\Category\Domain\Service\CategoryServiceInterface;
use App\Module\Transaction\Domain\Entity\Transaction;
use App\Shared\Api\Pagination\PaginationParams;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Yiisoft\Http\Status;
use Yiisoft\Router\HydratorAttribute\RouteArgument;
use Yiisoft\Validator\Rule\In;
use Yiisoft\Validator\Rule\Integer;
use Yiisoft\Validator\Rule\Length;
use Yiisoft\Validator\Rule\Required;
use Yiisoft\Validator\Rule\StringValue;
use Yiisoft\Validator\ValidatorInterface;

use function is_array;

use OpenApi\Attributes as OA;

final readonly class CategoryController
{
    private const VALID_TYPES = [Transaction::TYPE_INCOME, Transaction::TYPE_EXPENSE];

    public function __construct(
        private CategoryServiceInterface $categoryService,
        private ResponseFactory $responseFactory,
        private ValidatorInterface $validator,
    ) {
    }

    #[OA\Get(
        path: '/categories',
        summary: 'Список категорий',
        description: 'Постраничный ответ: data = {items, total, page, perPage, pages}. Фильтрация по типу через query-параметр type=income|expense.',
        tags: ['Category'],
        parameters: [
            new OA\Parameter(name: 'type', in: 'query', required: false, schema: new OA\Schema(type: 'string', enum: ['income', 'expense']), description: 'Тип категории'),
            new OA\Parameter(name: 'page', in: 'query', required: false, schema: new OA\Schema(type: 'integer', minimum: 1, default: 1), description: 'Номер страницы (с 1)'),
            new OA\Parameter(name: 'perPage', in: 'query', required: false, schema: new OA\Schema(type: 'integer', minimum: 1, maximum: 200, default: 50), description: 'Размер страницы (1..200)'),
        ],
        responses: [
            new OA\Response(response: 200, description: 'Страница списка категорий', content: new OA\JsonContent(ref: '#/components/schemas/PaginatedResponse')),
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
            'type' => [new In(['income', 'expense'], skipOnEmpty: true)],
            'includeDeleted' => [new In(['true', 'false'], skipOnEmpty: true)],
        ]);

        if (!$result->isValid()) {
            return $this->responseFactory->failValidation($result);
        }

        $page = $this->categoryService->findPage(
            PaginationParams::fromQuery($query),
            isset($query['type']) ? (string) $query['type'] : null,
            ($query['includeDeleted'] ?? '') === 'true',
        );

        return $this->responseFactory->paginated(
            $page,
            new CategoryPresenter(withParent: true),
        );
    }

    #[OA\Get(
        path: '/categories/{id}',
        summary: 'Получить категорию по id',
        tags: ['Category'],
        parameters: [
            new OA\Parameter(name: 'id', in: 'path', required: true, schema: new OA\Schema(type: 'integer'), description: 'ID категории'),
        ],
        responses: [
            new OA\Response(response: 200, description: 'Категория найдена'),
            new OA\Response(response: 404, description: 'Категория не найдена', content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
            new OA\Response(response: 401, description: 'Требуется аутентификация', content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
            new OA\Response(response: 403, description: 'Доступ запрещён', content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
        ],
    )]
    public function view(#[RouteArgument] int $id): ResponseInterface
    {
        $category = $this->categoryService->findById($id);

        if ($category === null) {
            return $this->responseFactory->notFound('Category not found.');
        }

        return $this->responseFactory->success($category, new CategoryPresenter(withParent: true));
    }

    #[OA\Get(
        path: '/categories/{id}/children',
        summary: 'Дочерние категории',
        tags: ['Category'],
        parameters: [
            new OA\Parameter(name: 'id', in: 'path', required: true, schema: new OA\Schema(type: 'integer'), description: 'ID категории'),
        ],
        responses: [
            new OA\Response(response: 200, description: 'Список дочерних категорий'),
            new OA\Response(response: 404, description: 'Категория не найдена', content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
            new OA\Response(response: 401, description: 'Требуется аутентификация', content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
            new OA\Response(response: 403, description: 'Доступ запрещён', content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
        ],
    )]
    public function children(#[RouteArgument] int $id): ResponseInterface
    {
        $category = $this->categoryService->findById($id);

        if ($category === null) {
            return $this->responseFactory->notFound('Category not found.');
        }

        return $this->responseFactory->success(
            $this->categoryService->findChildren($id),
            new CollectionPresenter(new CategoryPresenter(withParent: true)),
        );
    }

    #[OA\Get(
        path: '/categories/root',
        summary: 'Корневые категории',
        tags: ['Category'],
        responses: [
            new OA\Response(response: 200, description: 'Список корневых категорий'),
            new OA\Response(response: 401, description: 'Требуется аутентификация', content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
            new OA\Response(response: 403, description: 'Доступ запрещён', content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
        ],
    )]
    public function root(): ResponseInterface
    {
        return $this->responseFactory->success(
            $this->categoryService->findRoot(),
            new CollectionPresenter(new CategoryPresenter(withParent: true)),
        );
    }

    #[OA\Post(
        path: '/categories',
        summary: 'Создать категорию',
        tags: ['Category'],
        requestBody: new OA\RequestBody(
            required: true,
            content: new OA\JsonContent(
                required: ['name', 'type'],
                properties: [
                    new OA\Property(property: 'name', type: 'string', maxLength: 255, description: 'Название'),
                    new OA\Property(property: 'type', type: 'string', enum: ['income', 'expense'], description: 'Тип'),
                    new OA\Property(property: 'parentId', type: 'integer', nullable: true, description: 'ID родительской категории'),
                ],
                type: 'object',
            ),
        ),
        responses: [
            new OA\Response(response: 201, description: 'Категория создана'),
            new OA\Response(response: 404, description: 'Родительская категория не найдена', content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
            new OA\Response(response: 422, description: 'Ошибка валидации', content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
            new OA\Response(response: 401, description: 'Требуется аутентификация', content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
            new OA\Response(response: 403, description: 'Доступ запрещён', content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
        ],
    )]
    public function create(ServerRequestInterface $request): ResponseInterface
    {
        $body = $request->getParsedBody();
        $data = is_array($body) ? $body : [];

        $result = $this->validator->validate($data, [
            'name' => [new Required(), new StringValue(), new Length(min: 1, max: 255)],
            'type' => [new Required(), new In(self::VALID_TYPES)],
            'parentId' => [new Integer(min: 1, skipOnEmpty: true)],
        ]);

        if (!$result->isValid()) {
            return $this->responseFactory->failValidation($result);
        }

        try {
            $category = $this->categoryService->create(
                (string) $data['name'],
                (string) $data['type'],
                isset($data['parentId']) ? (int) $data['parentId'] : null,
            );
        } catch (CategoryNotFoundException) {
            return $this->responseFactory->notFound('Parent category not found.');
        }

        return $this->responseFactory
            ->success($category, new CategoryPresenter(withParent: true))
            ->withStatus(Status::CREATED);
    }

    #[OA\Patch(
        path: '/categories/{id}',
        summary: 'Переименовать категорию',
        tags: ['Category'],
        parameters: [
            new OA\Parameter(name: 'id', in: 'path', required: true, schema: new OA\Schema(type: 'integer'), description: 'ID категории'),
        ],
        requestBody: new OA\RequestBody(
            required: true,
            content: new OA\JsonContent(
                required: ['name'],
                properties: [
                    new OA\Property(property: 'name', type: 'string', maxLength: 255, description: 'Новое название'),
                ],
                type: 'object',
            ),
        ),
        responses: [
            new OA\Response(response: 200, description: 'Категория переименована'),
            new OA\Response(response: 404, description: 'Категория не найдена', content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
            new OA\Response(response: 422, description: 'Ошибка валидации', content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
            new OA\Response(response: 401, description: 'Требуется аутентификация', content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
            new OA\Response(response: 403, description: 'Доступ запрещён', content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
        ],
    )]
    public function rename(#[RouteArgument] int $id, ServerRequestInterface $request): ResponseInterface
    {
        $body = $request->getParsedBody();
        $data = is_array($body) ? $body : [];

        $result = $this->validator->validate($data, [
            'name' => [new Required(), new StringValue(), new Length(min: 1, max: 255)],
        ]);

        if (!$result->isValid()) {
            return $this->responseFactory->failValidation($result);
        }

        try {
            $this->categoryService->rename($id, (string) $data['name']);
        } catch (CategoryNotFoundException) {
            return $this->responseFactory->notFound('Category not found.');
        }

        return $this->view($id);
    }

    #[OA\Post(
        path: '/categories/{id}/move',
        summary: 'Переместить категорию',
        description: 'parentId=null — переместить в корень.',
        tags: ['Category'],
        parameters: [
            new OA\Parameter(name: 'id', in: 'path', required: true, schema: new OA\Schema(type: 'integer'), description: 'ID категории'),
        ],
        requestBody: new OA\RequestBody(
            required: true,
            content: new OA\JsonContent(
                properties: [
                    new OA\Property(property: 'parentId', type: 'integer', nullable: true, description: 'ID нового родителя'),
                ],
                type: 'object',
            ),
        ),
        responses: [
            new OA\Response(response: 200, description: 'Категория перемещена'),
            new OA\Response(response: 404, description: 'Категория не найдена', content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
            new OA\Response(response: 422, description: 'Ошибка валидации или некорректное перемещение', content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
            new OA\Response(response: 401, description: 'Требуется аутентификация', content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
            new OA\Response(response: 403, description: 'Доступ запрещён', content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
        ],
    )]
    public function move(#[RouteArgument] int $id, ServerRequestInterface $request): ResponseInterface
    {
        $body = $request->getParsedBody();
        $data = is_array($body) ? $body : [];

        $result = $this->validator->validate($data, [
            'parentId' => [new Integer(min: 1, skipOnEmpty: true)],
        ]);

        if (!$result->isValid()) {
            return $this->responseFactory->failValidation($result);
        }

        try {
            $this->categoryService->move(
                $id,
                isset($data['parentId']) ? (int) $data['parentId'] : null,
            );
        } catch (CategoryNotFoundException) {
            return $this->responseFactory->notFound('Category not found.');
        } catch (CategoryInvalidMoveException) {
            return $this->responseFactory->fail(
                'Invalid move: category cannot be moved into itself or its descendant.',
            );
        }

        return $this->view($id);
    }

    #[OA\Delete(
        path: '/categories/{id}',
        summary: 'Удалить категорию',
        tags: ['Category'],
        parameters: [
            new OA\Parameter(name: 'id', in: 'path', required: true, schema: new OA\Schema(type: 'integer'), description: 'ID категории'),
        ],
        responses: [
            new OA\Response(response: 200, description: 'Категория удалена'),
            new OA\Response(response: 404, description: 'Категория не найдена', content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
            new OA\Response(response: 422, description: 'Есть дети или транзакции', content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
            new OA\Response(response: 401, description: 'Требуется аутентификация', content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
            new OA\Response(response: 403, description: 'Доступ запрещён', content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
        ],
    )]
    public function delete(#[RouteArgument] int $id): ResponseInterface
    {
        try {
            $this->categoryService->delete($id);
        } catch (CategoryNotFoundException) {
            return $this->responseFactory->notFound('Category not found.');
        } catch (CategoryHasChildrenException) {
            return $this->responseFactory->fail(
                'Category has children and cannot be deleted.',
                httpCode: Status::CONFLICT,
            );
        } catch (CategoryHasTransactionsException) {
            return $this->responseFactory->fail(
                'Category has transactions and cannot be deleted.',
                httpCode: Status::CONFLICT,
            );
        }

        return $this->responseFactory->success();
    }

    #[OA\Post(
        path: '/categories/{id}/restore',
        summary: 'Восстановить категорию (soft delete)',
        tags: ['Category'],
        parameters: [
            new OA\Parameter(name: 'id', in: 'path', required: true, schema: new OA\Schema(type: 'integer'), description: 'ID категории'),
        ],
        responses: [
            new OA\Response(response: 200, description: 'Категория восстановлена'),
            new OA\Response(response: 404, description: 'Категория не найдена', content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
            new OA\Response(response: 401, description: 'Требуется аутентификация', content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
            new OA\Response(response: 403, description: 'Доступ запрещён', content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
        ],
    )]
    public function restore(#[RouteArgument] int $id): ResponseInterface
    {
        try {
            $this->categoryService->restore($id);
        } catch (CategoryNotFoundException) {
            return $this->responseFactory->notFound('Category not found.');
        }

        return $this->view($id);
    }
}
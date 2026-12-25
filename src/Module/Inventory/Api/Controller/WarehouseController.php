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

namespace App\Module\Inventory\Api\Controller;

use App\Api\Shared\ResponseFactory;
use App\Module\Inventory\Api\Presenter\WarehousePresenter;
use App\Module\Inventory\Domain\Exception\WarehouseNameAlreadyExistsException;
use App\Module\Inventory\Domain\Exception\WarehouseNotEmptyException;
use App\Module\Inventory\Domain\Exception\WarehouseNotFoundException;
use App\Module\Inventory\Domain\Service\WarehouseServiceInterface;
use App\Shared\Api\Pagination\PaginationParams;
use InvalidArgumentException;
use OpenApi\Attributes as OA;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Yiisoft\Http\Status;
use Yiisoft\Router\HydratorAttribute\RouteArgument;
use Yiisoft\Validator\Rule\BooleanValue;
use Yiisoft\Validator\Rule\Integer;
use Yiisoft\Validator\Rule\Length;
use Yiisoft\Validator\Rule\Required;
use Yiisoft\Validator\Rule\StringValue;
use Yiisoft\Validator\ValidatorInterface;

use function array_key_exists;

final readonly class WarehouseController
{
    public function __construct(
        private WarehouseServiceInterface $service,
        private ValidatorInterface $validator,
        private ResponseFactory $responseFactory,
    ) {
    }

    #[OA\Get(
        path: '/warehouses',
        summary: 'Список складов',
        description: 'Постраничный ответ: data = {items, total, page, perPage, pages}.',
        tags: ['Inventory'],
        parameters: [
            new OA\Parameter(name: 'search', in: 'query', required: false, schema: new OA\Schema(type: 'string'), description: 'Поиск по названию и адресу (без учёта регистра)'),
            new OA\Parameter(name: 'page', in: 'query', required: false, schema: new OA\Schema(type: 'integer', minimum: 1, default: 1)),
            new OA\Parameter(name: 'perPage', in: 'query', required: false, schema: new OA\Schema(type: 'integer', minimum: 1, maximum: 200, default: 50)),
        ],
        responses: [
            new OA\Response(response: 200, description: 'Страница списка складов'),
            new OA\Response(response: 422, description: 'Ошибки валидации', content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
        ],
    )]
    public function index(ServerRequestInterface $request): ResponseInterface
    {
        $params = PaginationParams::fromQuery($request->getQueryParams());
        $query = $request->getQueryParams();

        $result = $this->validator->validate($query, [
            'search' => [new StringValue(skipOnEmpty: true), new Length(max: 255, skipOnEmpty: true)],
        ]);

        if (!$result->isValid()) {
            return $this->responseFactory->failValidation($result);
        }

        $page = $this->service->findPage(
            $params,
            isset($query['search']) && $query['search'] !== '' ? (string) $query['search'] : null,
        );

        return $this->responseFactory->paginated($page, new WarehousePresenter());
    }

    #[OA\Post(
        path: '/warehouses',
        summary: 'Добавить склад',
        tags: ['Inventory'],
        requestBody: new OA\RequestBody(
            required: true,
            content: new OA\JsonContent(properties: [
                new OA\Property(property: 'name', type: 'string', example: 'Основной склад'),
                new OA\Property(property: 'address', type: 'string', example: 'Москва, ул. Складская, 1'),
                new OA\Property(property: 'code', type: 'string'),
                new OA\Property(property: 'isActive', type: 'boolean'),
                new OA\Property(property: 'legalEntityId', type: 'integer'),
            ]),
        ),
        responses: [
            new OA\Response(response: 201, description: 'Склад создан'),
            new OA\Response(response: 409, description: 'Название уже занято', content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
            new OA\Response(response: 422, description: 'Ошибки валидации', content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
        ],
    )]
    public function create(ServerRequestInterface $request): ResponseInterface
    {
        $data = $this->body($request);

        $result = $this->validator->validate($data, [
            'name' => [new Required(), new StringValue(), new Length(min: 1, max: 255)],
            'address' => [new StringValue(skipOnEmpty: true), new Length(max: 500, skipOnEmpty: true)],
            'code' => [new StringValue(skipOnEmpty: true), new Length(max: 64, skipOnEmpty: true)],
            'isActive' => [new BooleanValue(skipOnEmpty: true)],
            'legalEntityId' => [new Integer(min: 1, skipOnEmpty: true)],
        ]);

        if (!$result->isValid()) {
            return $this->responseFactory->failValidation($result);
        }

        try {
            $isActive = $data['isActive'] ?? true;
            $isActive = is_bool($isActive) ? $isActive : filter_var($isActive, FILTER_VALIDATE_BOOL, FILTER_NULL_ON_FAILURE) ?? true;

            $warehouse = $this->service->create(
                (string) $data['name'],
                isset($data['address']) && $data['address'] !== '' ? (string) $data['address'] : null,
                isset($data['code']) && $data['code'] !== '' ? (string) $data['code'] : null,
                $isActive,
                isset($data['legalEntityId']) && $data['legalEntityId'] !== '' ? (int) $data['legalEntityId'] : null,
            );
        } catch (WarehouseNameAlreadyExistsException $e) {
            return $this->responseFactory->fail($e->getMessage(), httpCode: Status::CONFLICT);
        } catch (InvalidArgumentException $e) {
            return $this->responseFactory->fail($e->getMessage(), httpCode: Status::UNPROCESSABLE_ENTITY);
        }

        return $this->responseFactory
            ->success($warehouse, new WarehousePresenter())
            ->withStatus(Status::CREATED);
    }

    #[OA\Get(
        path: '/warehouses/{id}',
        summary: 'Карточка склада',
        tags: ['Inventory'],
        parameters: [new OA\Parameter(name: 'id', in: 'path', required: true, schema: new OA\Schema(type: 'integer'))],
        responses: [
            new OA\Response(response: 200, description: 'Данные склада'),
            new OA\Response(response: 404, description: 'Склад не найден', content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
        ],
    )]
    public function view(#[RouteArgument] int $id): ResponseInterface
    {
        $warehouse = $this->service->findById($id);

        if ($warehouse === null) {
            return $this->responseFactory->notFound(WarehouseNotFoundException::forId($id)->getMessage());
        }

        return $this->responseFactory->success($warehouse, new WarehousePresenter());
    }

    #[OA\Patch(
        path: '/warehouses/{id}',
        summary: 'Изменить склад',
        description: 'Хотя бы одно поле. Пустая строка в address очищает адрес.',
        tags: ['Inventory'],
        parameters: [new OA\Parameter(name: 'id', in: 'path', required: true, schema: new OA\Schema(type: 'integer'))],
        requestBody: new OA\RequestBody(
            required: true,
            content: new OA\JsonContent(properties: [
                new OA\Property(property: 'name', type: 'string'),
                new OA\Property(property: 'address', type: 'string'),
                new OA\Property(property: 'code', type: 'string'),
                new OA\Property(property: 'isActive', type: 'boolean'),
                new OA\Property(property: 'legalEntityId', type: 'integer'),
            ]),
        ),
        responses: [
            new OA\Response(response: 200, description: 'Склад обновлён'),
            new OA\Response(response: 404, description: 'Склад не найден', content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
            new OA\Response(response: 409, description: 'Название уже занято', content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
            new OA\Response(response: 422, description: 'Ошибки валидации', content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
        ],
    )]
    public function update(ServerRequestInterface $request, #[RouteArgument] int $id): ResponseInterface
    {
        $data = $this->body($request);

        $rules = [];
        if (array_key_exists('name', $data)) {
            $rules['name'] = [new StringValue(), new Length(min: 1, max: 255)];
        }

        if (array_key_exists('address', $data)) {
            $rules['address'] = [new StringValue(skipOnEmpty: true), new Length(max: 500, skipOnEmpty: true)];
        }

        if (array_key_exists('code', $data)) {
            $rules['code'] = [new StringValue(skipOnEmpty: true), new Length(max: 64, skipOnEmpty: true)];
        }

        if (array_key_exists('isActive', $data)) {
            $rules['isActive'] = [new BooleanValue()];
        }

        if (array_key_exists('legalEntityId', $data)) {
            $rules['legalEntityId'] = [new Integer(min: 1, skipOnEmpty: true)];
        }

        if ($rules === []) {
            return $this->responseFactory->fail('No fields to update.', httpCode: Status::UNPROCESSABLE_ENTITY);
        }

        $result = $this->validator->validate($data, $rules);

        if (!$result->isValid()) {
            return $this->responseFactory->failValidation($result);
        }

        /** @var array<string, mixed> $fields */
        $fields = $data;

        try {
            $warehouse = $this->service->update($id, $fields);
        } catch (WarehouseNotFoundException $e) {
            return $this->responseFactory->notFound($e->getMessage());
        } catch (WarehouseNameAlreadyExistsException $e) {
            return $this->responseFactory->fail($e->getMessage(), httpCode: Status::CONFLICT);
        } catch (InvalidArgumentException $e) {
            return $this->responseFactory->fail($e->getMessage(), httpCode: Status::UNPROCESSABLE_ENTITY);
        }

        return $this->responseFactory->success($warehouse, new WarehousePresenter());
    }

    #[OA\Delete(
        path: '/warehouses/{id}',
        summary: 'Удалить склад',
        description: 'Невозможно, если по складу есть движения (409).',
        tags: ['Inventory'],
        parameters: [new OA\Parameter(name: 'id', in: 'path', required: true, schema: new OA\Schema(type: 'integer'))],
        responses: [
            new OA\Response(response: 200, description: 'Склад удалён'),
            new OA\Response(response: 404, description: 'Склад не найден', content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
            new OA\Response(response: 409, description: 'По складу есть движения', content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
        ],
    )]
    public function delete(#[RouteArgument] int $id): ResponseInterface
    {
        try {
            $this->service->delete($id);
        } catch (WarehouseNotFoundException $e) {
            return $this->responseFactory->notFound($e->getMessage());
        } catch (WarehouseNotEmptyException $e) {
            return $this->responseFactory->fail($e->getMessage(), httpCode: Status::CONFLICT);
        }

        return $this->responseFactory->success();
    }

    /**
     * @return array<array-key, mixed>
     */
    private function body(ServerRequestInterface $request): array
    {
        /** @var array<array-key, mixed> $data */
        $data = $request->getParsedBody();

        return $data;
    }
}

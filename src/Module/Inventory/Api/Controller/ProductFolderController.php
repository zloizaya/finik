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

use App\Api\Shared\Presenter\CollectionPresenter;
use App\Api\Shared\ResponseFactory;
use App\Module\Inventory\Api\Presenter\ProductFolderPresenter;
use App\Module\Inventory\Application\Service\ProductFolderService;
use InvalidArgumentException;
use OpenApi\Attributes as OA;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Yiisoft\Http\Status;
use Yiisoft\Router\HydratorAttribute\RouteArgument;
use Yiisoft\Validator\Rule\Integer;
use Yiisoft\Validator\Rule\Length;
use Yiisoft\Validator\Rule\Required;
use Yiisoft\Validator\Rule\StringValue;
use Yiisoft\Validator\ValidatorInterface;

use function array_key_exists;
use function is_array;

final readonly class ProductFolderController
{
    public function __construct(
        private ProductFolderService $service,
        private ValidatorInterface $validator,
        private ResponseFactory $responseFactory,
    ) {
    }

    #[OA\Get(path: '/product-folders', summary: 'Список папок товаров', tags: ['Inventory'])]
    public function index(ServerRequestInterface $request): ResponseInterface
    {
        $query = $request->getQueryParams();
        $result = $this->validator->validate($query, [
            'parentId' => [new Integer(min: 1, skipOnEmpty: true)],
        ]);
        if (!$result->isValid()) {
            return $this->responseFactory->failValidation($result);
        }

        $folders = $this->service->findAll(
            isset($query['parentId']) && $query['parentId'] !== '' ? (int) $query['parentId'] : null,
        );

        return $this->responseFactory->success(
            $folders,
            new CollectionPresenter(new ProductFolderPresenter()),
        );
    }

    #[OA\Get(path: '/product-folders/{id}', summary: 'Карточка папки товаров', tags: ['Inventory'])]
    public function view(#[RouteArgument] int $id): ResponseInterface
    {
        $folder = $this->service->findById($id);
        if ($folder === null) {
            return $this->responseFactory->notFound('Folder not found.');
        }

        return $this->responseFactory->success($folder, new ProductFolderPresenter());
    }

    #[OA\Post(path: '/product-folders', summary: 'Создать папку товаров', tags: ['Inventory'])]
    public function create(ServerRequestInterface $request): ResponseInterface
    {
        $data = $this->body($request);
        $result = $this->validator->validate($data, [
            'name' => [new Required(), new StringValue(), new Length(min: 1, max: 255)],
            'parentId' => [new Integer(min: 1, skipOnEmpty: true)],
            'externalId' => [new StringValue(skipOnEmpty: true), new Length(max: 64, skipOnEmpty: true)],
        ]);
        if (!$result->isValid()) {
            return $this->responseFactory->failValidation($result);
        }

        try {
            $folder = $this->service->create(
                (string) $data['name'],
                isset($data['parentId']) && $data['parentId'] !== '' ? (int) $data['parentId'] : null,
                isset($data['externalId']) && $data['externalId'] !== '' ? (string) $data['externalId'] : null,
            );
        } catch (InvalidArgumentException $e) {
            return $this->responseFactory->fail($e->getMessage(), httpCode: Status::UNPROCESSABLE_ENTITY);
        }

        return $this->responseFactory
            ->success($folder, new ProductFolderPresenter())
            ->withStatus(Status::CREATED);
    }

    #[OA\Patch(path: '/product-folders/{id}', summary: 'Изменить папку товаров', tags: ['Inventory'])]
    public function update(ServerRequestInterface $request, #[RouteArgument] int $id): ResponseInterface
    {
        $data = $this->body($request);
        $rules = [];
        if (array_key_exists('name', $data)) {
            $rules['name'] = [new StringValue(), new Length(min: 1, max: 255)];
        }
        if (array_key_exists('parentId', $data)) {
            $rules['parentId'] = [new Integer(min: 1, skipOnEmpty: true)];
        }
        if (array_key_exists('externalId', $data)) {
            $rules['externalId'] = [new StringValue(skipOnEmpty: true), new Length(max: 64, skipOnEmpty: true)];
        }
        if ($rules === []) {
            return $this->responseFactory->fail('No fields to update.', httpCode: Status::UNPROCESSABLE_ENTITY);
        }

        $result = $this->validator->validate($data, $rules);
        if (!$result->isValid()) {
            return $this->responseFactory->failValidation($result);
        }

        try {
            $folder = $this->service->update($id, $data);
        } catch (InvalidArgumentException $e) {
            return $this->responseFactory->fail($e->getMessage(), httpCode: Status::UNPROCESSABLE_ENTITY);
        }

        return $this->responseFactory->success($folder, new ProductFolderPresenter());
    }

    #[OA\Delete(path: '/product-folders/{id}', summary: 'Удалить папку товаров', tags: ['Inventory'])]
    public function delete(#[RouteArgument] int $id): ResponseInterface
    {
        try {
            $this->service->delete($id);
        } catch (InvalidArgumentException $e) {
            return $this->responseFactory->fail($e->getMessage(), httpCode: Status::UNPROCESSABLE_ENTITY);
        }

        return $this->responseFactory->success();
    }

    /** @return array<array-key, mixed> */
    private function body(ServerRequestInterface $request): array
    {
        $body = $request->getParsedBody();

        return is_array($body) ? $body : [];
    }
}

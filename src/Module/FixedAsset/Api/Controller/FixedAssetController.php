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

namespace App\Module\FixedAsset\Api\Controller;

use App\Api\Shared\LegalEntityScope;
use App\Api\Shared\Presenter\CollectionPresenter;
use App\Api\Shared\Presenter\PresenterInterface;
use App\Api\Shared\ResponseFactory;
use App\Module\Category\Domain\Repository\CategoryRepositoryInterface;
use App\Module\Department\Domain\Exception\DepartmentValidationException;
use App\Module\FixedAsset\Api\Presenter\DepreciationEntryPresenter;
use App\Module\FixedAsset\Api\Presenter\FixedAssetPresenter;
use App\Module\FixedAsset\Domain\Exception\FixedAssetDisposedException;
use App\Module\FixedAsset\Domain\Exception\FixedAssetHasDepreciationException;
use App\Module\FixedAsset\Domain\Exception\FixedAssetInventoryNumberExistsException;
use App\Module\FixedAsset\Domain\Exception\FixedAssetNotFoundException;
use App\Module\LegalEntity\Domain\Exception\LegalEntityNotFoundException;
use App\Module\FixedAsset\Domain\Repository\DepreciationEntryRepositoryInterface;
use App\Module\FixedAsset\Domain\Service\DepreciationCalculator;
use App\Module\FixedAsset\Domain\Service\FixedAssetServiceInterface;
use App\Module\Wallet\Domain\Repository\WalletRepositoryInterface;
use App\Shared\Api\Pagination\PaginationParams;
use DateTimeImmutable;
use InvalidArgumentException;
use OpenApi\Attributes as OA;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Yiisoft\Http\Status;
use Yiisoft\Router\HydratorAttribute\RouteArgument;
use Yiisoft\Validator\Rule\Date\Date;
use Yiisoft\Validator\Rule\In;
use Yiisoft\Validator\Rule\Integer;
use Yiisoft\Validator\Rule\Length;
use Yiisoft\Validator\Rule\Required;
use Yiisoft\Validator\Rule\StringValue;
use Yiisoft\Validator\ValidatorInterface;

use function array_key_exists;
use function is_array;
use function is_string;

final readonly class FixedAssetController
{
    private const STATUS_LIST = ['active', 'disposed'];
    private const METHOD_LIST = ['linear', 'reducing_balance'];

    public function __construct(
        private FixedAssetServiceInterface $service,
        private DepreciationEntryRepositoryInterface $entryRepository,
        private ValidatorInterface $validator,
        private ResponseFactory $responseFactory,
        private WalletRepositoryInterface $walletRepository,
        private CategoryRepositoryInterface $categoryRepository,
    ) {
    }

    #[OA\Get(
        path: '/fixed-assets',
        summary: 'Список основных средств',
        description: 'Постраничный ответ: data = {items, total, page, perPage, pages}.',
        tags: ['FixedAsset'],
        parameters: [
            new OA\Parameter(name: 'status', in: 'query', required: false, schema: new OA\Schema(type: 'string', enum: ['active', 'disposed'])),
            new OA\Parameter(name: 'method', in: 'query', required: false, schema: new OA\Schema(type: 'string', enum: ['linear', 'reducing_balance'])),
            new OA\Parameter(name: 'walletId', in: 'query', required: false, schema: new OA\Schema(type: 'integer')),
            new OA\Parameter(name: 'page', in: 'query', required: false, schema: new OA\Schema(type: 'integer', minimum: 1, default: 1), description: 'Номер страницы (с 1)'),
            new OA\Parameter(name: 'perPage', in: 'query', required: false, schema: new OA\Schema(type: 'integer', minimum: 1, maximum: 200, default: 50), description: 'Размер страницы (1..200)'),
        ],
        responses: [
            new OA\Response(response: 200, description: 'Страница списка ОС', content: new OA\JsonContent(ref: '#/components/schemas/PaginatedResponse')),
            new OA\Response(response: 422, description: 'Ошибка валидации', content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
        ],
    )]
    public function index(ServerRequestInterface $request): ResponseInterface
    {
        $query = $request->getQueryParams();

        $result = $this->validator->validate($query, [
            ...PaginationParams::rules(),
            'status' => [new In(self::STATUS_LIST, skipOnEmpty: true)],
            'method' => [new In(self::METHOD_LIST, skipOnEmpty: true)],
            'walletId' => [new Integer(min: 1, skipOnEmpty: true)],
            'departmentId' => [new Integer(min: 1, skipOnEmpty: true)],
        ]);

        if (!$result->isValid()) {
            return $this->responseFactory->failValidation($result);
        }

        $page = $this->service->findPage(
            PaginationParams::fromQuery($query),
            isset($query['status']) ? (string) $query['status'] : null,
            isset($query['method']) ? (string) $query['method'] : null,
            isset($query['walletId']) ? (int) $query['walletId'] : null,
            LegalEntityScope::effectiveList($request),
            isset($query['departmentId']) ? (int) $query['departmentId'] : null,
        );

        return $this->responseFactory->paginated($page, new FixedAssetPresenter(walletRepository: $this->walletRepository, categoryRepository: $this->categoryRepository));
    }

    #[OA\Post(
        path: '/fixed-assets',
        summary: 'Поставить основное средство на учёт',
        tags: ['FixedAsset'],
        requestBody: new OA\RequestBody(
            required: true,
            content: new OA\JsonContent(
                required: ['name', 'inventoryNumber', 'acquiredAt', 'initialCost', 'residualValue', 'usefulLifeMonths'],
                properties: [
                    new OA\Property(property: 'name', type: 'string', maxLength: 255),
                    new OA\Property(property: 'inventoryNumber', type: 'string', maxLength: 64),
                    new OA\Property(property: 'acquiredAt', type: 'string', format: 'date'),
                    new OA\Property(property: 'initialCost', allOf: [new OA\Schema(ref: '#/components/schemas/MoneyMinor')], minimum: 1, description: 'Копейки'),
                    new OA\Property(property: 'residualValue', allOf: [new OA\Schema(ref: '#/components/schemas/MoneyMinor')], minimum: 0, description: 'Копейки'),
                    new OA\Property(property: 'usefulLifeMonths', type: 'integer', minimum: 1),
                    new OA\Property(property: 'depreciationMethod', type: 'string', enum: ['linear', 'reducing_balance'], default: 'linear'),
                    new OA\Property(property: 'walletId', type: 'integer', nullable: true),
                    new OA\Property(property: 'categoryId', type: 'integer', nullable: true),
                    new OA\Property(property: 'legalEntityId', type: 'integer', nullable: true, description: 'ID юрлица (по умолчанию — юрлицо кошелька)'),
                    new OA\Property(property: 'departmentId', type: 'integer', nullable: true),
                    new OA\Property(property: 'model', type: 'string', maxLength: 255, nullable: true),
                    new OA\Property(property: 'serialNumber', type: 'string', maxLength: 255, nullable: true),
                    new OA\Property(property: 'color', type: 'string', maxLength: 64, nullable: true),
                    new OA\Property(property: 'assignedEmployeeId', type: 'integer', nullable: true),
                ],
                type: 'object',
            ),
        ),
        responses: [
            new OA\Response(response: 201, description: 'ОС создано'),
            new OA\Response(response: 409, description: 'Инвентарный номер уже используется', content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
            new OA\Response(response: 422, description: 'Ошибка валидации', content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
        ],
    )]
    public function create(ServerRequestInterface $request): ResponseInterface
    {
        /** @var array<string, mixed> $data */
        $data = is_array($request->getParsedBody()) ? $request->getParsedBody() : [];

        $check = $this->validator->validate($data, [
            'name' => [new Required(), new StringValue(), new Length(max: 255)],
            'inventoryNumber' => [new Required(), new StringValue(), new Length(max: 64)],
            'acquiredAt' => [new Required(), new Date(format: 'php:Y-m-d')],
            'initialCost' => [new Required(), new Integer(min: 1)],
            'residualValue' => [new Integer(min: 0, skipOnEmpty: true)],
            'usefulLifeMonths' => [new Required(), new Integer(min: 1, max: 1200)],
            'depreciationMethod' => [new In(self::METHOD_LIST, skipOnEmpty: true)],
            'walletId' => [new Integer(min: 1, skipOnEmpty: true)],
            'categoryId' => [new Integer(min: 1, skipOnEmpty: true)],
            'legalEntityId' => [new Integer(min: 1, skipOnEmpty: true)],
            'departmentId' => [new Integer(min: 1, skipOnEmpty: true)],
            'model' => [new StringValue(skipOnEmpty: true), new Length(max: 255, skipOnEmpty: true)],
            'serialNumber' => [new StringValue(skipOnEmpty: true), new Length(max: 255, skipOnEmpty: true)],
            'color' => [new StringValue(skipOnEmpty: true), new Length(max: 64, skipOnEmpty: true)],
            'assignedEmployeeId' => [new Integer(min: 1, skipOnEmpty: true)],
        ]);

        if (!$check->isValid()) {
            return $this->responseFactory->failValidation($check);
        }

        try {
            $asset = $this->service->create(
                (string) $data['name'],
                (string) $data['inventoryNumber'],
                new DateTimeImmutable((string) $data['acquiredAt']),
                (int) $data['initialCost'],
                isset($data['residualValue']) && $data['residualValue'] !== '' ? (int) $data['residualValue'] : 0,
                (int) $data['usefulLifeMonths'],
                isset($data['depreciationMethod']) ? (string) $data['depreciationMethod'] : DepreciationCalculator::DEFAULT_METHOD,
                isset($data['walletId']) && $data['walletId'] !== '' ? (int) $data['walletId'] : null,
                isset($data['categoryId']) && $data['categoryId'] !== '' ? (int) $data['categoryId'] : null,
                isset($data['legalEntityId']) && $data['legalEntityId'] !== '' ? (int) $data['legalEntityId'] : null,
                isset($data['departmentId']) && $data['departmentId'] !== '' ? (int) $data['departmentId'] : null,
                isset($data['model']) && $data['model'] !== '' ? (string) $data['model'] : null,
                isset($data['serialNumber']) && $data['serialNumber'] !== '' ? (string) $data['serialNumber'] : null,
                isset($data['color']) && $data['color'] !== '' ? (string) $data['color'] : null,
                isset($data['assignedEmployeeId']) && $data['assignedEmployeeId'] !== '' ? (int) $data['assignedEmployeeId'] : null,
            );
        } catch (FixedAssetInventoryNumberExistsException $e) {
            return $this->responseFactory->fail($e->getMessage(), httpCode: Status::CONFLICT);
        } catch (LegalEntityNotFoundException $e) {
            return $this->responseFactory->notFound($e->getMessage());
        } catch (DepartmentValidationException $e) {
            return $this->responseFactory->fail($e->getMessage(), httpCode: Status::UNPROCESSABLE_ENTITY);
        } catch (InvalidArgumentException $e) {
            return $this->responseFactory->fail($e->getMessage(), httpCode: Status::UNPROCESSABLE_ENTITY);
        }

        return $this->responseFactory
            ->success($asset, new FixedAssetPresenter(walletRepository: $this->walletRepository, categoryRepository: $this->categoryRepository))
            ->withStatus(Status::CREATED);
    }

    #[OA\Get(
        path: '/fixed-assets/{id}',
        summary: 'Детали основного средства',
        tags: ['FixedAsset'],
        parameters: [
            new OA\Parameter(name: 'id', in: 'path', required: true, schema: new OA\Schema(type: 'integer')),
        ],
        responses: [
            new OA\Response(response: 200, description: 'ОС найдено'),
            new OA\Response(response: 404, description: 'ОС не найдено', content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
        ],
    )]
    public function view(#[RouteArgument] int $id): ResponseInterface
    {
        $asset = $this->service->findById($id);

        if ($asset === null) {
            return $this->responseFactory->notFound('Fixed asset not found.');
        }

        return $this->responseFactory->success($asset, new FixedAssetPresenter(walletRepository: $this->walletRepository, categoryRepository: $this->categoryRepository));
    }

    #[OA\Patch(
        path: '/fixed-assets/{id}',
        summary: 'Изменить основное средство',
        tags: ['FixedAsset'],
        parameters: [
            new OA\Parameter(name: 'id', in: 'path', required: true, schema: new OA\Schema(type: 'integer')),
        ],
        requestBody: new OA\RequestBody(
            required: true,
            content: new OA\JsonContent(
                properties: [
                    new OA\Property(property: 'name', type: 'string', maxLength: 255),
                    new OA\Property(property: 'inventoryNumber', type: 'string', maxLength: 64),
                    new OA\Property(property: 'acquiredAt', type: 'string', format: 'date'),
                    new OA\Property(property: 'initialCost', allOf: [new OA\Schema(ref: '#/components/schemas/MoneyMinor')], minimum: 1),
                    new OA\Property(property: 'residualValue', allOf: [new OA\Schema(ref: '#/components/schemas/MoneyMinor')], minimum: 0),
                    new OA\Property(property: 'usefulLifeMonths', type: 'integer', minimum: 1),
                    new OA\Property(property: 'depreciationMethod', type: 'string', enum: ['linear', 'reducing_balance']),
                    new OA\Property(property: 'walletId', type: 'integer', nullable: true),
                    new OA\Property(property: 'categoryId', type: 'integer', nullable: true),
                    new OA\Property(property: 'legalEntityId', type: 'integer', nullable: true, description: 'ID юрлица (null — снять привязку)'),
                    new OA\Property(property: 'departmentId', type: 'integer', nullable: true, description: 'ID подразделения (null — снять привязку)'),
                    new OA\Property(property: 'model', type: 'string', maxLength: 255, nullable: true),
                    new OA\Property(property: 'serialNumber', type: 'string', maxLength: 255, nullable: true),
                    new OA\Property(property: 'color', type: 'string', maxLength: 64, nullable: true),
                    new OA\Property(property: 'assignedEmployeeId', type: 'integer', nullable: true, description: 'ID сотрудника (null — снять привязку)'),
                ],
                type: 'object',
            ),
        ),
        responses: [
            new OA\Response(response: 200, description: 'ОС обновлено'),
            new OA\Response(response: 404, description: 'ОС не найдено', content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
            new OA\Response(response: 409, description: 'ОС списано или номер занят', content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
            new OA\Response(response: 422, description: 'Ошибка валидации', content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
        ],
    )]
    public function update(ServerRequestInterface $request, #[RouteArgument] int $id): ResponseInterface
    {
        if ($this->service->findById($id) === null) {
            return $this->responseFactory->notFound('Fixed asset not found.');
        }

        /** @var array<string, mixed> $data */
        $data = is_array($request->getParsedBody()) ? $request->getParsedBody() : [];

        if ($data === []) {
            return $this->responseFactory->fail(
                'Request body must contain at least one field.',
                httpCode: Status::UNPROCESSABLE_ENTITY,
            );
        }

        $rules = [];
        foreach (['name', 'inventoryNumber'] as $field) {
            if (array_key_exists($field, $data)) {
                $rules[$field] = [new Required(), new StringValue(), new Length(max: $field === 'name' ? 255 : 64)];
            }
        }
        if (array_key_exists('acquiredAt', $data)) {
            $rules['acquiredAt'] = [new Date(format: 'php:Y-m-d')];
        }
        if (array_key_exists('initialCost', $data)) {
            $rules['initialCost'] = [new Required(), new Integer(min: 1)];
        }
        if (array_key_exists('residualValue', $data)) {
            $rules['residualValue'] = [new Required(), new Integer(min: 0)];
        }
        if (array_key_exists('usefulLifeMonths', $data)) {
            $rules['usefulLifeMonths'] = [new Required(), new Integer(min: 1, max: 1200)];
        }
        if (array_key_exists('depreciationMethod', $data)) {
            $rules['depreciationMethod'] = [new In(self::METHOD_LIST)];
        }
        foreach (['walletId', 'categoryId', 'legalEntityId', 'departmentId', 'assignedEmployeeId'] as $field) {
            if (array_key_exists($field, $data)) {
                $rules[$field] = [new Integer(min: 1, skipOnEmpty: true)];
            }
        }
        foreach (['model' => 255, 'serialNumber' => 255, 'color' => 64] as $field => $maxLength) {
            if (array_key_exists($field, $data)) {
                $rules[$field] = [
                    new StringValue(skipOnEmpty: true),
                    new Length(max: $maxLength, skipOnEmpty: true),
                ];
            }
        }

        $result = $this->validator->validate($data, $rules);

        if (!$result->isValid()) {
            return $this->responseFactory->failValidation($result);
        }

        try {
            $updated = $this->service->update($id, $data);
        } catch (FixedAssetDisposedException | FixedAssetInventoryNumberExistsException $e) {
            return $this->responseFactory->fail($e->getMessage(), httpCode: Status::CONFLICT);
        } catch (LegalEntityNotFoundException $e) {
            return $this->responseFactory->notFound($e->getMessage());
        } catch (DepartmentValidationException $e) {
            return $this->responseFactory->fail($e->getMessage(), httpCode: Status::UNPROCESSABLE_ENTITY);
        } catch (InvalidArgumentException $e) {
            return $this->responseFactory->fail($e->getMessage(), httpCode: Status::UNPROCESSABLE_ENTITY);
        }

        return $this->responseFactory->success($updated, new FixedAssetPresenter(walletRepository: $this->walletRepository, categoryRepository: $this->categoryRepository));
    }

    #[OA\Post(
        path: '/fixed-assets/{id}/dispose',
        summary: 'Списать основное средство',
        description: 'После списания остаточная стоимость в балансе обнуляется, актив исключается из начисления амортизации.',
        tags: ['FixedAsset'],
        parameters: [
            new OA\Parameter(name: 'id', in: 'path', required: true, schema: new OA\Schema(type: 'integer')),
        ],
        requestBody: new OA\RequestBody(
            required: false,
            content: new OA\JsonContent(
                properties: [
                    new OA\Property(property: 'date', type: 'string', format: 'date'),
                ],
                type: 'object',
            ),
        ),
        responses: [
            new OA\Response(response: 200, description: 'ОС списано'),
            new OA\Response(response: 404, description: 'ОС не найдено', content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
            new OA\Response(response: 409, description: 'ОС уже списано', content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
            new OA\Response(response: 422, description: 'Ошибка валидации', content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
        ],
    )]
    public function dispose(ServerRequestInterface $request, #[RouteArgument] int $id): ResponseInterface
    {
        /** @var array<string, mixed> $data */
        $data = is_array($request->getParsedBody()) ? $request->getParsedBody() : [];

        $check = $this->validator->validate($data, [
            'date' => [new Date(format: 'php:Y-m-d', skipOnEmpty: true)],
        ]);

        if (!$check->isValid()) {
            return $this->responseFactory->failValidation($check);
        }

        $date = isset($data['date']) && is_string($data['date']) && $data['date'] !== ''
            ? new DateTimeImmutable($data['date'])
            : new DateTimeImmutable('today');

        try {
            $asset = $this->service->dispose($id, $date);
        } catch (FixedAssetNotFoundException) {
            return $this->responseFactory->notFound('Fixed asset not found.');
        } catch (FixedAssetDisposedException $e) {
            return $this->responseFactory->fail($e->getMessage(), httpCode: Status::CONFLICT);
        }

        return $this->responseFactory->success($asset, new FixedAssetPresenter(walletRepository: $this->walletRepository, categoryRepository: $this->categoryRepository));
    }

    #[OA\Get(
        path: '/fixed-assets/{id}/depreciation',
        summary: 'Амортизация основного средства',
        description: 'Проводки начисленной амортизации и план начислений до asOf.',
        tags: ['FixedAsset'],
        parameters: [
            new OA\Parameter(name: 'id', in: 'path', required: true, schema: new OA\Schema(type: 'integer')),
            new OA\Parameter(name: 'asOf', in: 'query', required: false, schema: new OA\Schema(type: 'string', format: 'date'), description: 'Горизонт плана начислений (по умолчанию сегодня)'),
        ],
        responses: [
            new OA\Response(response: 200, description: 'Амортизация актива'),
            new OA\Response(response: 404, description: 'ОС не найдено', content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
            new OA\Response(response: 422, description: 'Ошибка валидации', content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
        ],
    )]
    public function depreciation(ServerRequestInterface $request, #[RouteArgument] int $id): ResponseInterface
    {
        $query = $request->getQueryParams();

        $check = $this->validator->validate($query, [
            'asOf' => [new Date(format: 'php:Y-m-d', skipOnEmpty: true)],
        ]);

        if (!$check->isValid()) {
            return $this->responseFactory->failValidation($check);
        }

        $asset = $this->service->findById($id);

        if ($asset === null) {
            return $this->responseFactory->notFound('Fixed asset not found.');
        }

        $asOf = isset($query['asOf']) ? new DateTimeImmutable((string) $query['asOf']) : new DateTimeImmutable('today');
        $entries = $this->entryRepository->findByAsset($id);
        $total = 0;
        foreach ($entries as $entry) {
            $total += $entry->getAmount();
        }

        $schedule = $this->service->schedule($id, $asOf);

        $entryPresenter = new CollectionPresenter(new DepreciationEntryPresenter());

        return $this->responseFactory->success([
            'asset' => (new FixedAssetPresenter(walletRepository: $this->walletRepository, categoryRepository: $this->categoryRepository))->present($asset),
            'entries' => $entryPresenter->present($entries),
            'totalAccrued' => $total,
            'schedule' => $schedule,
        ]);
    }

    #[OA\Post(
        path: '/fixed-assets/{id}/depreciate',
        summary: 'Начислить амортизацию основного средства',
        description: 'Идемпотентно: месяцы, по которым уже есть проводки, повторно не начисляются.',
        tags: ['FixedAsset'],
        parameters: [
            new OA\Parameter(name: 'id', in: 'path', required: true, schema: new OA\Schema(type: 'integer')),
        ],
        requestBody: new OA\RequestBody(
            required: false,
            content: new OA\JsonContent(
                properties: [
                    new OA\Property(property: 'asOf', type: 'string', format: 'date'),
                ],
                type: 'object',
            ),
        ),
        responses: [
            new OA\Response(response: 200, description: 'Результат начисления'),
            new OA\Response(response: 404, description: 'ОС не найдено', content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
            new OA\Response(response: 422, description: 'Ошибка валидации', content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
        ],
    )]
    public function depreciate(ServerRequestInterface $request, #[RouteArgument] int $id): ResponseInterface
    {
        /** @var array<string, mixed> $data */
        $data = is_array($request->getParsedBody()) ? $request->getParsedBody() : [];

        $check = $this->validator->validate($data, [
            'asOf' => [new Date(format: 'php:Y-m-d', skipOnEmpty: true)],
        ]);

        if (!$check->isValid()) {
            return $this->responseFactory->failValidation($check);
        }

        $asOf = isset($data['asOf']) && is_string($data['asOf']) && $data['asOf'] !== ''
            ? new DateTimeImmutable($data['asOf'])
            : new DateTimeImmutable('today');

        try {
            $result = $this->service->depreciate($id, $asOf);
        } catch (FixedAssetNotFoundException) {
            return $this->responseFactory->notFound('Fixed asset not found.');
        }

        return $this->responseFactory->success($result->toArray());
    }

    #[OA\Post(
        path: '/fixed-assets/depreciate',
        summary: 'Начислить амортизацию по всем активным ОС',
        tags: ['FixedAsset'],
        requestBody: new OA\RequestBody(
            required: false,
            content: new OA\JsonContent(
                properties: [
                    new OA\Property(property: 'asOf', type: 'string', format: 'date'),
                ],
                type: 'object',
            ),
        ),
        responses: [
            new OA\Response(response: 200, description: 'Результат начисления'),
            new OA\Response(response: 422, description: 'Ошибка валидации', content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
        ],
    )]
    public function depreciateAll(ServerRequestInterface $request): ResponseInterface
    {
        /** @var array<string, mixed> $data */
        $data = is_array($request->getParsedBody()) ? $request->getParsedBody() : [];

        $check = $this->validator->validate($data, [
            'asOf' => [new Date(format: 'php:Y-m-d', skipOnEmpty: true)],
        ]);

        if (!$check->isValid()) {
            return $this->responseFactory->failValidation($check);
        }

        $asOf = isset($data['asOf']) && is_string($data['asOf']) && $data['asOf'] !== ''
            ? new DateTimeImmutable($data['asOf'])
            : new DateTimeImmutable('today');

        return $this->responseFactory->success($this->service->depreciateAll($asOf)->toArray());
    }

    #[OA\Delete(
        path: '/fixed-assets/{id}',
        summary: 'Удалить основное средство (soft delete)',
        tags: ['FixedAsset'],
        parameters: [
            new OA\Parameter(name: 'id', in: 'path', required: true, schema: new OA\Schema(type: 'integer')),
        ],
        responses: [
            new OA\Response(response: 200, description: 'ОС удалено'),
            new OA\Response(response: 404, description: 'ОС не найдено', content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
            new OA\Response(response: 409, description: 'По ОС есть начисления амортизации', content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
        ],
    )]
    public function delete(#[RouteArgument] int $id): ResponseInterface
    {
        try {
            $this->service->delete($id);
        } catch (FixedAssetNotFoundException) {
            return $this->responseFactory->notFound('Fixed asset not found.');
        } catch (FixedAssetHasDepreciationException $e) {
            return $this->responseFactory->fail($e->getMessage(), httpCode: Status::CONFLICT);
        }

        return $this->responseFactory->success(['deleted' => true]);
    }

    #[OA\Post(
        path: '/fixed-assets/{id}/restore',
        summary: 'Восстановить основное средство',
        tags: ['FixedAsset'],
        parameters: [
            new OA\Parameter(name: 'id', in: 'path', required: true, schema: new OA\Schema(type: 'integer')),
        ],
        responses: [
            new OA\Response(response: 200, description: 'ОС восстановлено'),
            new OA\Response(response: 404, description: 'ОС не найдено', content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
        ],
    )]
    public function restore(#[RouteArgument] int $id): ResponseInterface
    {
        try {
            $this->service->restore($id);
        } catch (FixedAssetNotFoundException) {
            return $this->responseFactory->notFound('Fixed asset not found.');
        }

        return $this->responseFactory->success(['restored' => true]);
    }
}

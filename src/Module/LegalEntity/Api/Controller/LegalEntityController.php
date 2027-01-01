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

namespace App\Module\LegalEntity\Api\Controller;

use App\Api\Shared\Presenter\CollectionPresenter;
use App\Api\Shared\ResponseFactory;
use App\Module\Auth\Domain\Exception\UserNotFoundException;
use App\Module\Auth\Domain\Repository\UserRepositoryInterface;
use App\Module\LegalEntity\Api\Presenter\LegalEntityAccessPresenter;
use App\Module\LegalEntity\Api\Presenter\LegalEntityNamePresenter;
use App\Module\LegalEntity\Api\Presenter\LegalEntityPresenter;
use App\Module\LegalEntity\Domain\Exception\LegalEntityAccessAlreadyExistsException;
use App\Module\LegalEntity\Domain\Exception\LegalEntityAccessNotFoundException;
use App\Module\LegalEntity\Domain\Exception\LegalEntityAlreadyExistsException;
use App\Module\LegalEntity\Domain\Exception\LegalEntityNotFoundException;
use App\Module\LegalEntity\Domain\Service\LegalEntityAccessServiceInterface;
use App\Module\LegalEntity\Domain\Service\LegalEntityServiceInterface;
use App\Shared\Domain\Tax\TaxRegime;
use App\Shared\Api\Pagination\PaginationParams;
use DateTimeImmutable;
use DateTimeZone;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Yiisoft\Http\Status;
use Yiisoft\Router\HydratorAttribute\RouteArgument;
use Yiisoft\Validator\Rule\BooleanValue;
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
use function in_array;
use function intval;
use function is_array;
use function is_string;
use function trim;
use function strtoupper;

use OpenApi\Attributes as OA;

final readonly class LegalEntityController
{
    private const NAME_MAX = 255;

    private const NAMES_MAX = 200;

    private const INN_MAX = 12;

    private const KPP_MAX = 9;

    private const OGRN_MAX = 15;

    private const REGION_MAX = 20;

    private const BANK_ACCOUNT_MAX = 34;

    private const BANK_BIK_MAX = 9;

    private const BANK_NAME_MAX = 255;

    private const BANK_CORRESPONDENT_ACCOUNT_MAX = 34;

    private const DIRECTOR_FIELD_MAX = 255;

    private const IMAGE_DATA_URI_MAX = 2_000_000;

    public function __construct(
        private LegalEntityServiceInterface $legalEntityService,
        private LegalEntityAccessServiceInterface $accessService,
        private UserRepositoryInterface $userRepository,
        private ResponseFactory $responseFactory,
        private ValidatorInterface $validator,
    ) {
    }

    #[OA\Get(
        path: '/legal-entities',
        summary: 'Список юридических лиц',
        description: 'Постраничный ответ: data = {items, total, page, perPage, pages}.',
        tags: ['LegalEntity'],
        parameters: [
            new OA\Parameter(name: 'page', in: 'query', required: false, schema: new OA\Schema(type: 'integer', minimum: 1, default: 1), description: 'Номер страницы (с 1)'),
            new OA\Parameter(name: 'perPage', in: 'query', required: false, schema: new OA\Schema(type: 'integer', minimum: 1, maximum: 200, default: 50), description: 'Размер страницы (1..200)'),
            new OA\Parameter(name: 'status', in: 'query', required: false, schema: new OA\Schema(type: 'string', enum: ['active', 'inactive']), description: 'Фильтр по активности'),
            new OA\Parameter(name: 'search', in: 'query', required: false, schema: new OA\Schema(type: 'string', maxLength: 255), description: 'Поиск по названию или ИНН'),
        ],
        responses: [
            new OA\Response(response: 200, description: 'Страница списка юрлиц', content: new OA\JsonContent(ref: '#/components/schemas/PaginatedResponse')),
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
            'status' => [new In(['active', 'inactive'], skipOnEmpty: true)],
            'search' => [new StringValue(skipOnEmpty: true), new Length(max: 255, skipOnEmpty: true)],
        ]);

        if (!$result->isValid()) {
            return $this->responseFactory->failValidation($result);
        }

        $allowedIds = $request->getAttribute('allowedLegalEntityIds');

        $page = $this->legalEntityService->findPage(
            PaginationParams::fromQuery($query),
            isset($query['status']) && $query['status'] !== '' ? (string) $query['status'] : null,
            is_array($allowedIds) ? array_values(array_map(intval(...), $allowedIds)) : null,
            isset($query['search']) && $query['search'] !== '' ? trim((string) $query['search']) : null,
        );

        return $this->responseFactory->paginated($page, new LegalEntityPresenter());
    }

    #[OA\Get(
        path: '/legal-entities/names',
        summary: 'Названия юрлиц по списку id',
        description: 'Служебный batch-эндпоинт для подстановки названий в таблицы и селекторы. '
            . 'Для ролей с ограничением по доступу выдаются только разрешённые юрлица. '
            . 'Максимум 200 id за запрос.',
        tags: ['LegalEntity'],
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
            new OA\Response(response: 200, description: 'Список {id, name}', content: new OA\JsonContent(ref: '#/components/schemas/SuccessResponse')),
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
                new Regex('/^\d+(,\d+)*$/', skipOnEmpty: true),
            ],
        ]);

        if (!$result->isValid()) {
            return $this->responseFactory->failValidation($result);
        }

        $rawIds = $query['ids'] ?? '';
        $ids = $this->parseIds(is_string($rawIds) ? $rawIds : '');
        $allowedIds = $request->getAttribute('allowedLegalEntityIds');

        $legalEntities = $this->legalEntityService->findByIds(
            $ids,
            is_array($allowedIds) ? array_values(array_map(intval(...), $allowedIds)) : null,
        );

        return $this->responseFactory->success(
            $legalEntities,
            new CollectionPresenter(new LegalEntityNamePresenter()),
        );
    }

    #[OA\Post(
        path: '/legal-entities',
        summary: 'Создать юридическое лицо',
        tags: ['LegalEntity'],
        requestBody: new OA\RequestBody(
            required: true,
            content: new OA\JsonContent(
                required: ['name'],
                properties: [
                    new OA\Property(property: 'name', type: 'string', description: 'Наименование (уникально)'),
                    new OA\Property(property: 'inn', type: 'string', nullable: true, maxLength: 12, description: 'ИНН (уникален, 10 или 12 цифр)'),
                    new OA\Property(property: 'kpp', type: 'string', nullable: true, maxLength: 9),
                    new OA\Property(property: 'ogrn', type: 'string', nullable: true, maxLength: 15),
                    new OA\Property(property: 'taxRegime', type: 'string', enum: TaxRegime::class, default: 'usn_income'),
                    new OA\Property(property: 'taxRate', type: 'integer', minimum: 0, maximum: 100, nullable: true),
                    new OA\Property(property: 'region', type: 'string', nullable: true, maxLength: 20),
                    new OA\Property(property: 'currency', type: 'string', default: 'RUB', example: 'RUB'),
                    new OA\Property(property: 'isActive', type: 'boolean', default: true),
                    new OA\Property(property: 'logo', type: 'string', nullable: true, maxLength: self::IMAGE_DATA_URI_MAX, description: 'Логотип в виде data:image/...;base64'),
                    new OA\Property(property: 'signature', type: 'string', nullable: true, maxLength: self::IMAGE_DATA_URI_MAX, description: 'Подпись в виде data:image/...;base64'),
                    new OA\Property(property: 'stamp', type: 'string', nullable: true, maxLength: self::IMAGE_DATA_URI_MAX, description: 'Печать в виде data:image/...;base64'),
                ],
                type: 'object',
            ),
        ),
        responses: [
            new OA\Response(response: 201, description: 'Юрлицо создано'),
            new OA\Response(response: 409, description: 'Юрлицо с таким ИНН/названием уже существует', content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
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
            $legalEntity = $this->legalEntityService->create($data);
        } catch (LegalEntityAlreadyExistsException $exception) {
            return $this->conflict($exception->getMessage());
        } catch (\InvalidArgumentException $exception) {
            return $this->unprocessable($exception->getMessage());
        }

        return $this->responseFactory
            ->success($legalEntity, new LegalEntityPresenter())
            ->withStatus(Status::CREATED);
    }

    #[OA\Get(
        path: '/legal-entities/consolidated-report',
        summary: 'Консолидированный отчёт по юридическим лицам',
        description: 'P&L, cash flow и баланс по каждому юрлицу (с учётом доступа пользователя), группировка по режимам налогообложения и итоги.',
        tags: ['LegalEntity'],
        parameters: [
            new OA\Parameter(name: 'from', in: 'query', required: true, schema: new OA\Schema(type: 'string', format: 'date', example: '2026-01-01'), description: 'Начало периода (Y-m-d)'),
            new OA\Parameter(name: 'to', in: 'query', required: true, schema: new OA\Schema(type: 'string', format: 'date', example: '2026-03-31'), description: 'Конец периода (Y-m-d)'),
            new OA\Parameter(name: 'legalEntityId', in: 'query', required: false, schema: new OA\Schema(type: 'integer'), description: 'Одно юрлицо (вне доступа → 403)'),
            new OA\Parameter(name: 'baseCurrency', in: 'query', required: false, schema: new OA\Schema(type: 'string', example: 'RUB'), description: 'Базовая валюта пересчёта (по умолчанию currency.default)'),
        ],
        responses: [
            new OA\Response(response: 200, description: 'Отчёт: rows[], byRegime[], totals, warnings[]'),
            new OA\Response(response: 422, description: 'Ошибка валидации или from > to', content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
            new OA\Response(response: 404, description: 'Юрлицо не найдено', content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
            new OA\Response(response: 401, description: 'Требуется аутентификация', content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
            new OA\Response(response: 403, description: 'Доступ запрещён', content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
        ],
    )]
    public function consolidated(ServerRequestInterface $request): ResponseInterface
    {
        $data = $request->getQueryParams();

        $validated = $this->validatePeriod($data, withEntity: true);

        if ($validated !== null) {
            return $validated;
        }

        $allowedIds = $request->getAttribute('allowedLegalEntityIds');
        $filter = null;
        if (isset($data['legalEntityId']) && $data['legalEntityId'] !== '') {
            $explicit = (int) $data['legalEntityId'];
            if (is_array($allowedIds) && !in_array($explicit, array_map(intval(...), $allowedIds), true)) {
                return $this->responseFactory->fail('Forbidden.', httpCode: Status::FORBIDDEN);
            }
            $filter = $explicit;
        } elseif (is_array($allowedIds)) {
            $filter = array_values(array_map(intval(...), $allowedIds));
        }

        try {
            $report = $this->legalEntityService->consolidatedReport(
                $this->parseDate((string) $data['from']),
                $this->parseDate((string) $data['to']),
                $filter,
                $this->baseCurrency($data),
            );
        } catch (LegalEntityNotFoundException) {
            return $this->responseFactory->notFound('Legal entity not found.');
        }

        return $this->responseFactory->success($report);
    }

    #[OA\Get(
        path: '/legal-entities/{id}',
        summary: 'Получить юрлицо по id',
        tags: ['LegalEntity'],
        parameters: [
            new OA\Parameter(name: 'id', in: 'path', required: true, schema: new OA\Schema(type: 'integer'), description: 'ID юрлица'),
        ],
        responses: [
            new OA\Response(response: 200, description: 'Юрлицо найдено'),
            new OA\Response(response: 404, description: 'Юрлицо не найдено', content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
            new OA\Response(response: 401, description: 'Требуется аутентификация', content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
            new OA\Response(response: 403, description: 'Доступ запрещён', content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
        ],
    )]
    public function view(#[RouteArgument] int $id): ResponseInterface
    {
        $legalEntity = $this->legalEntityService->findById($id);

        if ($legalEntity === null) {
            return $this->responseFactory->notFound('Legal entity not found.');
        }

        return $this->responseFactory->success($legalEntity, new LegalEntityPresenter());
    }

    #[OA\Patch(
        path: '/legal-entities/{id}',
        summary: 'Обновить юрлицо',
        description: 'Присутствующие в теле поля применяются; null очищает nullable-поле.',
        tags: ['LegalEntity'],
        parameters: [
            new OA\Parameter(name: 'id', in: 'path', required: true, schema: new OA\Schema(type: 'integer'), description: 'ID юрлица'),
        ],
        requestBody: new OA\RequestBody(
            required: true,
            content: new OA\JsonContent(
                properties: [
                    new OA\Property(property: 'name', type: 'string'),
                    new OA\Property(property: 'inn', type: 'string', nullable: true, maxLength: 12),
                    new OA\Property(property: 'kpp', type: 'string', nullable: true, maxLength: 9),
                    new OA\Property(property: 'ogrn', type: 'string', nullable: true, maxLength: 15),
                    new OA\Property(property: 'taxRegime', type: 'string', enum: TaxRegime::class),
                    new OA\Property(property: 'taxRate', type: 'integer', minimum: 0, maximum: 100, nullable: true),
                    new OA\Property(property: 'region', type: 'string', nullable: true, maxLength: 20),
                    new OA\Property(property: 'currency', type: 'string'),
                    new OA\Property(property: 'isActive', type: 'boolean'),
                    new OA\Property(property: 'logo', type: 'string', nullable: true, maxLength: self::IMAGE_DATA_URI_MAX),
                    new OA\Property(property: 'signature', type: 'string', nullable: true, maxLength: self::IMAGE_DATA_URI_MAX),
                    new OA\Property(property: 'stamp', type: 'string', nullable: true, maxLength: self::IMAGE_DATA_URI_MAX),
                ],
                type: 'object',
            ),
        ),
        responses: [
            new OA\Response(response: 200, description: 'Юрлицо обновлено'),
            new OA\Response(response: 404, description: 'Юрлицо не найдено', content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
            new OA\Response(response: 409, description: 'Юрлицо с таким ИНН/названием уже существует', content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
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
            $this->legalEntityService->update($id, $changes);
        } catch (LegalEntityNotFoundException) {
            return $this->responseFactory->notFound('Legal entity not found.');
        } catch (LegalEntityAlreadyExistsException $exception) {
            return $this->conflict($exception->getMessage());
        } catch (\InvalidArgumentException $exception) {
            return $this->unprocessable($exception->getMessage());
        }

        return $this->view($id);
    }

    #[OA\Delete(
        path: '/legal-entities/{id}',
        summary: 'Удалить юрлицо',
        description: 'Жёсткое удаление. Связанные объекты не удаляются: кошельки, контрагенты, договора и т.п. переходят в «без юрлица» (SET NULL).',
        tags: ['LegalEntity'],
        parameters: [
            new OA\Parameter(name: 'id', in: 'path', required: true, schema: new OA\Schema(type: 'integer'), description: 'ID юрлица'),
        ],
        responses: [
            new OA\Response(response: 200, description: 'Юрлицо удалено'),
            new OA\Response(response: 404, description: 'Юрлицо не найдено', content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
            new OA\Response(response: 401, description: 'Требуется аутентификация', content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
            new OA\Response(response: 403, description: 'Доступ запрещён', content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
        ],
    )]
    public function delete(#[RouteArgument] int $id): ResponseInterface
    {
        try {
            $this->legalEntityService->delete($id);
        } catch (LegalEntityNotFoundException) {
            return $this->responseFactory->notFound('Legal entity not found.');
        }

        return $this->responseFactory->success();
    }

    #[OA\Get(
        path: '/legal-entities/{id}/consolidated-report',
        summary: 'Консолидированный отчёт по одному юрлицу',
        tags: ['LegalEntity'],
        parameters: [
            new OA\Parameter(name: 'id', in: 'path', required: true, schema: new OA\Schema(type: 'integer'), description: 'ID юрлица'),
            new OA\Parameter(name: 'from', in: 'query', required: true, schema: new OA\Schema(type: 'string', format: 'date', example: '2026-01-01')),
            new OA\Parameter(name: 'to', in: 'query', required: true, schema: new OA\Schema(type: 'string', format: 'date', example: '2026-03-31')),
            new OA\Parameter(name: 'baseCurrency', in: 'query', required: false, schema: new OA\Schema(type: 'string', example: 'RUB')),
        ],
        responses: [
            new OA\Response(response: 200, description: 'Отчёт: rows[], byRegime[], totals, warnings[]'),
            new OA\Response(response: 404, description: 'Юрлицо не найдено', content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
            new OA\Response(response: 422, description: 'Ошибка валидации или from > to', content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
            new OA\Response(response: 401, description: 'Требуется аутентификация', content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
            new OA\Response(response: 403, description: 'Доступ запрещён', content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
        ],
    )]
    public function consolidatedReport(#[RouteArgument] int $id, ServerRequestInterface $request): ResponseInterface
    {
        $data = $request->getQueryParams();

        $validated = $this->validatePeriod($data, withEntity: false);

        if ($validated !== null) {
            return $validated;
        }

        try {
            $report = $this->legalEntityService->consolidatedReport(
                $this->parseDate((string) $data['from']),
                $this->parseDate((string) $data['to']),
                $id,
                $this->baseCurrency($data),
            );
        } catch (LegalEntityNotFoundException) {
            return $this->responseFactory->notFound('Legal entity not found.');
        }

        return $this->responseFactory->success($report);
    }

    #[OA\Get(
        path: '/legal-entities/{id}/access',
        summary: 'Пользователи с доступом к юрлицу',
        tags: ['LegalEntity'],
        parameters: [
            new OA\Parameter(name: 'id', in: 'path', required: true, schema: new OA\Schema(type: 'integer'), description: 'ID юрлица'),
        ],
        responses: [
            new OA\Response(response: 200, description: 'Список пользователей с доступом'),
            new OA\Response(response: 404, description: 'Юрлицо не найдено', content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
            new OA\Response(response: 401, description: 'Требуется аутентификация', content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
            new OA\Response(response: 403, description: 'Доступ запрещён', content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
        ],
    )]
    public function accessList(#[RouteArgument] int $id): ResponseInterface
    {
        try {
            $access = $this->accessService->listAccess($id);
        } catch (LegalEntityNotFoundException) {
            return $this->responseFactory->notFound('Legal entity not found.');
        }

        return $this->responseFactory->success(
            $access,
            new CollectionPresenter(new LegalEntityAccessPresenter($this->userRepository)),
        );
    }

    #[OA\Post(
        path: '/legal-entities/{id}/access',
        summary: 'Выдать пользователю доступ к юрлицу',
        tags: ['LegalEntity'],
        parameters: [
            new OA\Parameter(name: 'id', in: 'path', required: true, schema: new OA\Schema(type: 'integer'), description: 'ID юрлица'),
        ],
        requestBody: new OA\RequestBody(
            required: true,
            content: new OA\JsonContent(
                required: ['userId'],
                properties: [
                    new OA\Property(property: 'userId', type: 'integer', minimum: 1, description: 'ID пользователя'),
                ],
                type: 'object',
            ),
        ),
        responses: [
            new OA\Response(response: 201, description: 'Доступ выдан'),
            new OA\Response(response: 404, description: 'Юрлицо или пользователь не найдены', content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
            new OA\Response(response: 409, description: 'Доступ уже выдан', content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
            new OA\Response(response: 422, description: 'Ошибка валидации', content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
            new OA\Response(response: 401, description: 'Требуется аутентификация', content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
            new OA\Response(response: 403, description: 'Доступ запрещён', content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
        ],
    )]
    public function accessCreate(#[RouteArgument] int $id, ServerRequestInterface $request): ResponseInterface
    {
        $data = $this->parsedBody($request);

        $result = $this->validator->validate($data, [
            'userId' => [new Required(), new Integer(min: 1)],
        ]);

        if (!$result->isValid()) {
            return $this->responseFactory->failValidation($result);
        }

        try {
            $access = $this->accessService->grant($id, (int) $data['userId']);
        } catch (LegalEntityNotFoundException) {
            return $this->responseFactory->notFound('Legal entity not found.');
        } catch (UserNotFoundException) {
            return $this->responseFactory->notFound('User not found.');
        } catch (LegalEntityAccessAlreadyExistsException $exception) {
            return $this->conflict($exception->getMessage());
        }

        return $this->responseFactory
            ->success($access, new LegalEntityAccessPresenter($this->userRepository))
            ->withStatus(Status::CREATED);
    }

    #[OA\Delete(
        path: '/legal-entities/{id}/access/{userId}',
        summary: 'Отозвать доступ пользователя к юрлицу',
        tags: ['LegalEntity'],
        parameters: [
            new OA\Parameter(name: 'id', in: 'path', required: true, schema: new OA\Schema(type: 'integer'), description: 'ID юрлица'),
            new OA\Parameter(name: 'userId', in: 'path', required: true, schema: new OA\Schema(type: 'string'), description: 'ID пользователя'),
        ],
        responses: [
            new OA\Response(response: 200, description: 'Доступ отозван'),
            new OA\Response(response: 404, description: 'Юрлицо или строка доступа не найдены', content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
            new OA\Response(response: 401, description: 'Требуется аутентификация', content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
            new OA\Response(response: 403, description: 'Доступ запрещён', content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
        ],
    )]
    public function accessDelete(
        #[RouteArgument] int $id,
        #[RouteArgument] string $userId,
    ): ResponseInterface {
        if (!ctype_digit($userId)) {
            return $this->responseFactory->notFound('Legal entity access not found.');
        }

        try {
            $this->accessService->revoke($id, (int) $userId);
        } catch (LegalEntityNotFoundException) {
            return $this->responseFactory->notFound('Legal entity not found.');
        } catch (LegalEntityAccessNotFoundException) {
            return $this->responseFactory->notFound('Legal entity access not found.');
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
            'name' => [new Required(), new StringValue(), new Length(max: self::NAME_MAX)],
            'inn' => [new StringValue(skipOnEmpty: true), new Length(max: self::INN_MAX, skipOnEmpty: true)],
            'kpp' => [new StringValue(skipOnEmpty: true), new Length(max: self::KPP_MAX, skipOnEmpty: true)],
            'ogrn' => [new StringValue(skipOnEmpty: true), new Length(max: self::OGRN_MAX, skipOnEmpty: true)],
            'taxRegime' => [new In(TaxRegime::values(), skipOnEmpty: true)],
            'taxRate' => [new Integer(min: 0, max: 100, skipOnEmpty: true)],
            'region' => [new StringValue(skipOnEmpty: true), new Length(max: self::REGION_MAX, skipOnEmpty: true)],
            'currency' => [new In(['RUB', 'USD', 'EUR'], skipOnEmpty: true)],
            'isActive' => [new BooleanValue(skipOnEmpty: true)],
            'bankAccount' => [new StringValue(skipOnEmpty: true), new Length(max: self::BANK_ACCOUNT_MAX, skipOnEmpty: true)],
            'bankBik' => [new StringValue(skipOnEmpty: true), new Length(max: self::BANK_BIK_MAX, skipOnEmpty: true)],
            'bankName' => [new StringValue(skipOnEmpty: true), new Length(max: self::BANK_NAME_MAX, skipOnEmpty: true)],
            'bankCorrespondentAccount' => [new StringValue(skipOnEmpty: true), new Length(max: self::BANK_CORRESPONDENT_ACCOUNT_MAX, skipOnEmpty: true)],
            'directorName' => [new StringValue(skipOnEmpty: true), new Length(max: self::DIRECTOR_FIELD_MAX, skipOnEmpty: true)],
            'directorStatus' => [new StringValue(skipOnEmpty: true), new Length(max: self::DIRECTOR_FIELD_MAX, skipOnEmpty: true)],
            'directorBasis' => [new StringValue(skipOnEmpty: true), new Length(max: self::DIRECTOR_FIELD_MAX, skipOnEmpty: true)],
            'logo' => [new StringValue(skipOnEmpty: true), new Length(max: self::IMAGE_DATA_URI_MAX, skipOnEmpty: true), new Regex('/^data:image\/(?:png|jpe?g|gif|webp|bmp);base64,[A-Za-z0-9+\/=\s]+$/i', skipOnEmpty: true)],
            'signature' => [new StringValue(skipOnEmpty: true), new Length(max: self::IMAGE_DATA_URI_MAX, skipOnEmpty: true), new Regex('/^data:image\/(?:png|jpe?g|gif|webp|bmp);base64,[A-Za-z0-9+\/=\s]+$/i', skipOnEmpty: true)],
            'stamp' => [new StringValue(skipOnEmpty: true), new Length(max: self::IMAGE_DATA_URI_MAX, skipOnEmpty: true), new Regex('/^data:image\/(?:png|jpe?g|gif|webp|bmp);base64,[A-Za-z0-9+\/=\s]+$/i', skipOnEmpty: true)],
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
     * @param array<array-key, mixed> $data
     */
    private function validatePeriod(array $data, bool $withEntity): ?ResponseInterface
    {
        $rules = [
            'from' => [new Required(), new Date(format: 'php:Y-m-d')],
            'to' => [new Required(), new Date(format: 'php:Y-m-d')],
            'baseCurrency' => [new Regex('/^[A-Za-z]{3}$/', skipOnEmpty: true)],
        ];
        if ($withEntity) {
            $rules['legalEntityId'] = [new Integer(min: 1, skipOnEmpty: true)];
        }

        $result = $this->validator->validate($data, $rules);

        if (!$result->isValid()) {
            return $this->responseFactory->failValidation($result);
        }

        if ($this->parseDate((string) $data['from']) > $this->parseDate((string) $data['to'])) {
            return $this->responseFactory->fail(
                'From date must not be later than To date.',
                httpCode: Status::UNPROCESSABLE_ENTITY,
            );
        }

        return null;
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

    /**
     * @param array<array-key, mixed> $data
     */
    private function baseCurrency(array $data): ?string
    {
        return isset($data['baseCurrency']) && $data['baseCurrency'] !== ''
            ? strtoupper((string) $data['baseCurrency'])
            : null;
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

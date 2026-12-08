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

namespace App\Module\Payroll\Api\Controller;

use App\Api\Shared\LegalEntityScope;
use App\Api\Shared\ResponseFactory;
use App\Module\Auth\Domain\Exception\UserNotFoundException;
use App\Module\Auth\Domain\Repository\UserRepositoryInterface;
use App\Module\Department\Domain\Exception\DepartmentValidationException;
use App\Module\Payroll\Api\Presenter\EmployeePresenter;
use App\Module\Payroll\Domain\Exception\EmployeeHasPaymentsException;
use App\Module\Payroll\Domain\Exception\EmployeeNotFoundException;
use App\Module\Payroll\Domain\Exception\EmployeeTerminatedException;
use App\Module\Payroll\Domain\Exception\EmployeeUserAlreadyMappedException;
use App\Module\Payroll\Domain\Service\EmployeeServiceInterface;
use App\Module\LegalEntity\Domain\Exception\LegalEntityNotFoundException;
use App\Shared\Api\Pagination\PaginationParams;
use InvalidArgumentException;
use DateTimeImmutable;
use DateTimeZone;
use OpenApi\Attributes as OA;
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
use Yiisoft\Validator\Result;
use Yiisoft\Validator\ValidatorInterface;

use function array_key_exists;
use function is_int;

final readonly class EmployeeController
{
    private const STATUS_LIST = ['active', 'on_leave', 'terminated'];
    private const SORT_LIST = ['fullName', 'hireDate', 'salary', 'paymentDay', 'status', 'createdAt'];
    private const ORDER_LIST = ['asc', 'desc'];

    public function __construct(
        private EmployeeServiceInterface $service,
        private ValidatorInterface $validator,
        private ResponseFactory $responseFactory,
        private UserRepositoryInterface $userRepository,
    ) {
    }

    #[OA\Get(
        path: '/employees',
        summary: 'Список сотрудников',
        description: 'Постраничный ответ: data = {items, total, page, perPage, pages}.',
        tags: ['Payroll'],
        parameters: [
            new OA\Parameter(name: 'status', in: 'query', required: false, schema: new OA\Schema(type: 'string', enum: ['active', 'on_leave', 'terminated'])),
            new OA\Parameter(name: 'search', in: 'query', required: false, schema: new OA\Schema(type: 'string'), description: 'Поиск по ФИО и должности (без учёта регистра)'),
            new OA\Parameter(name: 'sort', in: 'query', required: false, schema: new OA\Schema(type: 'string', enum: ['fullName', 'hireDate', 'salary', 'paymentDay', 'status', 'createdAt'])),
            new OA\Parameter(name: 'order', in: 'query', required: false, schema: new OA\Schema(type: 'string', enum: ['asc', 'desc'], default: 'asc')),
            new OA\Parameter(name: 'page', in: 'query', required: false, schema: new OA\Schema(type: 'integer', minimum: 1, default: 1)),
            new OA\Parameter(name: 'perPage', in: 'query', required: false, schema: new OA\Schema(type: 'integer', minimum: 1, maximum: 200, default: 50)),
        ],
        responses: [
            new OA\Response(response: 200, description: 'Страница списка сотрудников'),
            new OA\Response(response: 422, description: 'Ошибки валидации', content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
        ],
    )]
    public function index(ServerRequestInterface $request): ResponseInterface
    {
        $params = PaginationParams::fromQuery($request->getQueryParams());
        $query = $request->getQueryParams();

        $result = $this->validator->validate($query, [
            'status' => [new In(self::STATUS_LIST, skipOnEmpty: true)],
            'search' => [new StringValue(skipOnEmpty: true), new Length(max: 255, skipOnEmpty: true)],
            'departmentId' => [new Integer(min: 1, skipOnEmpty: true)],
            'sort' => [new In(self::SORT_LIST, skipOnEmpty: true)],
            'order' => [new In(self::ORDER_LIST, skipOnEmpty: true)],
        ]);

        if (!$result->isValid()) {
            return $this->responseFactory->failValidation($result);
        }

        $page = $this->service->findPage(
            $params,
            self::stringOrNull($query, 'status'),
            self::stringOrNull($query, 'search'),
            LegalEntityScope::effectiveList($request),
            isset($query['departmentId']) ? (int) $query['departmentId'] : null,
            self::stringOrNull($query, 'sort'),
            self::stringOrNull($query, 'order') ?? 'asc',
        );

        return $this->responseFactory->paginated(
            $page,
            new EmployeePresenter(userRepository: $this->userRepository),
        );
    }

    #[OA\Post(
        path: '/employees',
        summary: 'Добавить сотрудника',
        tags: ['Payroll'],
        requestBody: new OA\RequestBody(
            required: true,
            content: new OA\JsonContent(properties: [
                new OA\Property(property: 'fullName', type: 'string', example: 'Иванов Иван Иванович'),
                new OA\Property(property: 'position', type: 'string', example: 'Менеджер по продажам'),
                new OA\Property(property: 'hireDate', type: 'string', format: 'date', example: '2025-01-15'),
                new OA\Property(property: 'salary', allOf: [new OA\Schema(ref: '#/components/schemas/MoneyMinor')], description: 'Оклад в копейках в месяц', example: 8000000),
                new OA\Property(property: 'currency', type: 'string', example: 'RUB'),
                new OA\Property(property: 'paymentDay', type: 'integer', example: 10),
                new OA\Property(property: 'legalEntityId', type: 'integer', nullable: true, description: 'ID юрлица'),
            ]),
        ),
        responses: [
            new OA\Response(response: 201, description: 'Сотрудник создан'),
            new OA\Response(response: 422, description: 'Ошибки валидации', content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
        ],
    )]
    public function create(ServerRequestInterface $request): ResponseInterface
    {
        $data = $this->body($request);

        $result = $this->validator->validate($data, [
            'fullName' => [new Required(), new StringValue(), new Length(min: 1, max: 255)],
            'position' => [new Required(), new StringValue(), new Length(min: 1, max: 255)],
            'hireDate' => [new Required(), new Date(format: 'php:Y-m-d')],
            'salary' => [new Required(), new Integer(min: 1)],
            'currency' => [new Regex('/^[A-Za-z]{3}$/', skipOnEmpty: true)],
            'paymentDay' => [new Integer(min: 1, max: 31, skipOnEmpty: true)],
            'legalEntityId' => [new Integer(min: 1, skipOnEmpty: true)],
            'departmentId' => [new Integer(min: 1, skipOnEmpty: true)],
        ]);

        if (!$result->isValid()) {
            return $this->responseFactory->failValidation($result);
        }

        try {
            $employee = $this->service->create(
                (string) $data['fullName'],
                (string) $data['position'],
                new DateTimeImmutable((string) $data['hireDate'], new DateTimeZone('UTC')),
                (int) $data['salary'],
                isset($data['currency']) ? (string) $data['currency'] : null,
                isset($data['paymentDay']) ? (int) $data['paymentDay'] : null,
                isset($data['legalEntityId']) && $data['legalEntityId'] !== '' ? (int) $data['legalEntityId'] : null,
                isset($data['departmentId']) && $data['departmentId'] !== '' ? (int) $data['departmentId'] : null,
            );
        } catch (LegalEntityNotFoundException $e) {
            return $this->responseFactory->notFound($e->getMessage());
        } catch (DepartmentValidationException $e) {
            return $this->responseFactory->fail($e->getMessage(), httpCode: Status::UNPROCESSABLE_ENTITY);
        } catch (InvalidArgumentException $e) {
            return $this->responseFactory->fail($e->getMessage(), httpCode: Status::UNPROCESSABLE_ENTITY);
        }

        return $this->responseFactory
            ->success($employee, new EmployeePresenter(userRepository: $this->userRepository))
            ->withStatus(Status::CREATED);
    }

    #[OA\Get(
        path: '/employees/{id}',
        summary: 'Карточка сотрудника',
        tags: ['Payroll'],
        parameters: [new OA\Parameter(name: 'id', in: 'path', required: true, schema: new OA\Schema(type: 'integer'))],
        responses: [
            new OA\Response(response: 200, description: 'Данные сотрудника'),
            new OA\Response(response: 404, description: 'Сотрудник не найден', content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
        ],
    )]
    public function view(#[RouteArgument] int $id): ResponseInterface
    {
        $employee = $this->service->findById($id);

        if ($employee === null) {
            return $this->responseFactory->notFound(EmployeeNotFoundException::forId($id)->getMessage());
        }

        return $this->responseFactory->success($employee, new EmployeePresenter(userRepository: $this->userRepository));
    }

    #[OA\Patch(
        path: '/employees/{id}',
        summary: 'Изменить сотрудника',
        description: 'Хотя бы одно поле. Поле status принимает active|on_leave; увольнение — отдельный POST /employees/{id}/terminate.',
        tags: ['Payroll'],
        parameters: [new OA\Parameter(name: 'id', in: 'path', required: true, schema: new OA\Schema(type: 'integer'))],
        requestBody: new OA\RequestBody(
            required: true,
            content: new OA\JsonContent(properties: [
                new OA\Property(property: 'fullName', type: 'string'),
                new OA\Property(property: 'position', type: 'string'),
                new OA\Property(property: 'salary', allOf: [new OA\Schema(ref: '#/components/schemas/MoneyMinor')], description: 'Оклад в копейках'),
                new OA\Property(property: 'currency', type: 'string'),
                new OA\Property(property: 'paymentDay', type: 'integer'),
                new OA\Property(property: 'hireDate', type: 'string', format: 'date'),
                new OA\Property(property: 'status', type: 'string', enum: ['active', 'on_leave']),
                new OA\Property(property: 'legalEntityId', type: 'integer', nullable: true, description: 'ID юрлица (null — снять привязку)'),
            ]),
        ),
        responses: [
            new OA\Response(response: 200, description: 'Сотрудник обновлён'),
            new OA\Response(response: 404, description: 'Сотрудник не найден', content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
            new OA\Response(response: 422, description: 'Ошибки валидации', content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
        ],
    )]
    public function update(ServerRequestInterface $request, #[RouteArgument] int $id): ResponseInterface
    {
        $data = $this->body($request);

        $rules = [];
        foreach (['fullName' => 255, 'position' => 255] as $field => $max) {
            if (array_key_exists($field, $data)) {
                $rules[$field] = [new StringValue(), new Length(min: 1, max: $max)];
            }
        }

        if (array_key_exists('salary', $data)) {
            $rules['salary'] = [new Integer(min: 1)];
        }

        if (array_key_exists('currency', $data)) {
            $rules['currency'] = [new Regex('/^[A-Za-z]{3}$/')];
        }

        if (array_key_exists('paymentDay', $data)) {
            $rules['paymentDay'] = [new Integer(min: 1, max: 31)];
        }

        if (array_key_exists('hireDate', $data)) {
            $rules['hireDate'] = [new Date(format: 'php:Y-m-d')];
        }

        if (array_key_exists('status', $data)) {
            $rules['status'] = [new In(['active', 'on_leave'])];
        }

        if (array_key_exists('legalEntityId', $data)) {
            $rules['legalEntityId'] = [new Integer(min: 1, skipOnEmpty: true)];
        }

        if ($rules === []) {
            return $this->responseFactory->fail(
                'No fields to update.',
                httpCode: Status::UNPROCESSABLE_ENTITY,
            );
        }

        $result = $this->validator->validate($data, $rules);

        if (!$result->isValid()) {
            return $this->responseFactory->failValidation($result);
        }

        /** @var array<string, mixed> $fields */
        $fields = $data;

        try {
            $employee = $this->service->update($id, $fields);
        } catch (EmployeeNotFoundException $e) {
            return $this->responseFactory->notFound($e->getMessage());
        } catch (LegalEntityNotFoundException $e) {
            return $this->responseFactory->notFound($e->getMessage());
        } catch (DepartmentValidationException $e) {
            return $this->responseFactory->fail($e->getMessage(), httpCode: Status::UNPROCESSABLE_ENTITY);
        } catch (InvalidArgumentException $e) {
            return $this->responseFactory->fail($e->getMessage(), httpCode: Status::UNPROCESSABLE_ENTITY);
        }

        return $this->responseFactory->success($employee, new EmployeePresenter(userRepository: $this->userRepository));
    }

    #[OA\Put(
        path: '/employees/{id}/user',
        summary: 'Привязать системного пользователя',
        description: 'Admin-only. `userId = null` отвязывает пользователя; уволенному сотруднику назначить пользователя нельзя (409).',
        tags: ['Payroll'],
        parameters: [new OA\Parameter(name: 'id', in: 'path', required: true, schema: new OA\Schema(type: 'integer'))],
        requestBody: new OA\RequestBody(
            required: true,
            content: new OA\JsonContent(properties: [
                new OA\Property(property: 'userId', type: 'integer', nullable: true, description: 'ID пользователя или null, чтобы отвязать'),
            ]),
        ),
        responses: [
            new OA\Response(response: 200, description: 'Привязка обновлена'),
            new OA\Response(response: 404, description: 'Сотрудник или пользователь не найден', content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
            new OA\Response(response: 409, description: 'Сотрудник уволен или пользователь уже привязан к другому сотруднику', content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
            new OA\Response(response: 422, description: 'Некорректное тело запроса', content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
        ],
    )]
    public function updateUser(ServerRequestInterface $request, #[RouteArgument] int $id): ResponseInterface
    {
        $data = $this->body($request);

        if (!array_key_exists('userId', $data)) {
            return $this->invalidUserId();
        }

        $rawUserId = $data['userId'];
        $userId = null;

        if ($rawUserId !== null) {
            if (!is_int($rawUserId) || $rawUserId < 1) {
                return $this->invalidUserId();
            }

            $userId = $rawUserId;
        }

        try {
            $employee = $this->service->assignUser($id, $userId);
        } catch (EmployeeNotFoundException|UserNotFoundException $e) {
            return $this->responseFactory->notFound($e->getMessage());
        } catch (EmployeeTerminatedException|EmployeeUserAlreadyMappedException $e) {
            return $this->responseFactory->fail(
                $e->getMessage(),
                $e->toErrorData(),
                httpCode: Status::CONFLICT,
            );
        }

        return $this->responseFactory->success(
            $employee,
            new EmployeePresenter(userRepository: $this->userRepository),
        );
    }

    #[OA\Post(
        path: '/employees/{id}/terminate',
        summary: 'Уволить сотрудника',
        tags: ['Payroll'],
        parameters: [new OA\Parameter(name: 'id', in: 'path', required: true, schema: new OA\Schema(type: 'integer'))],
        requestBody: new OA\RequestBody(
            required: false,
            content: new OA\JsonContent(properties: [
                new OA\Property(property: 'terminationDate', type: 'string', format: 'date', example: '2026-09-30', description: 'По умолчанию — сегодня'),
            ]),
        ),
        responses: [
            new OA\Response(response: 200, description: 'Сотрудник уволен (status = terminated)'),
            new OA\Response(response: 404, description: 'Сотрудник не найден', content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
            new OA\Response(response: 422, description: 'Дата раньше даты приёма', content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
        ],
    )]
    public function terminate(ServerRequestInterface $request, #[RouteArgument] int $id): ResponseInterface
    {
        $data = $this->body($request);

        $result = $this->validator->validate($data, [
            'terminationDate' => [new Date(format: 'php:Y-m-d', skipOnEmpty: true)],
        ]);

        if (!$result->isValid()) {
            return $this->responseFactory->failValidation($result);
        }

        $date = isset($data['terminationDate'])
            ? new DateTimeImmutable((string) $data['terminationDate'], new DateTimeZone('UTC'))
            : new DateTimeImmutable('today', new DateTimeZone('UTC'));

        try {
            $employee = $this->service->terminate($id, $date);
        } catch (EmployeeNotFoundException $e) {
            return $this->responseFactory->notFound($e->getMessage());
        } catch (DepartmentValidationException $e) {
            return $this->responseFactory->fail($e->getMessage(), httpCode: Status::UNPROCESSABLE_ENTITY);
        } catch (InvalidArgumentException $e) {
            return $this->responseFactory->fail($e->getMessage(), httpCode: Status::UNPROCESSABLE_ENTITY);
        }

        return $this->responseFactory->success($employee, new EmployeePresenter(userRepository: $this->userRepository));
    }

    #[OA\Delete(
        path: '/employees/{id}',
        summary: 'Удалить сотрудника',
        description: 'Невозможно, если по сотруднику есть начисления (409).',
        tags: ['Payroll'],
        parameters: [new OA\Parameter(name: 'id', in: 'path', required: true, schema: new OA\Schema(type: 'integer'))],
        responses: [
            new OA\Response(response: 200, description: 'Сотрудник удалён'),
            new OA\Response(response: 404, description: 'Сотрудник не найден', content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
            new OA\Response(response: 409, description: 'Есть начисления по ФОТ', content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
        ],
    )]
    public function delete(#[RouteArgument] int $id): ResponseInterface
    {
        try {
            $this->service->delete($id);
        } catch (EmployeeNotFoundException $e) {
            return $this->responseFactory->notFound($e->getMessage());
        } catch (EmployeeHasPaymentsException $e) {
            return $this->responseFactory->fail($e->getMessage(), httpCode: Status::CONFLICT);
        }

        return $this->responseFactory->success();
    }

    private function invalidUserId(): ResponseInterface
    {
        $result = new Result();
        $result->addError('User ID must be a positive integer or null.', valuePath: ['userId']);

        return $this->responseFactory->failValidation($result);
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

    /**
     * @param array<array-key, mixed> $data
     */
    private static function stringOrNull(array $data, string $key): ?string
    {
        return isset($data[$key]) && $data[$key] !== '' ? (string) $data[$key] : null;
    }
}

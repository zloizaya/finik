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

use App\Api\Shared\ResponseFactory;
use App\Module\Payroll\Api\Presenter\PayrollAdjustmentPresenter;
use App\Module\Payroll\Domain\Enum\PayrollAdjustmentKind;
use App\Module\Payroll\Domain\Exception\EmployeeNotFoundException;
use App\Module\Payroll\Domain\Exception\PayrollAdjustmentNotFoundException;
use App\Module\Payroll\Domain\Repository\EmployeeRepositoryInterface;
use App\Module\Payroll\Domain\Service\PayrollAdjustmentServiceInterface;
use App\Shared\Api\Pagination\PaginationParams;
use App\Shared\CurrentUser\CurrentUserIdHolder;
use DateTimeImmutable;
use DateTimeZone;
use InvalidArgumentException;
use OpenApi\Attributes as OA;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Yiisoft\Http\Status;
use Yiisoft\Router\HydratorAttribute\RouteArgument;
use Yiisoft\Validator\Rule\BooleanValue;
use Yiisoft\Validator\Rule\Date\Date;
use Yiisoft\Validator\Rule\In;
use Yiisoft\Validator\Rule\Integer;
use Yiisoft\Validator\Rule\Length;
use Yiisoft\Validator\Rule\Required;
use Yiisoft\Validator\Rule\StringValue;
use Yiisoft\Validator\ValidatorInterface;

use function array_key_exists;
use function is_array;
use function is_bool;

final readonly class PayrollAdjustmentController
{
    public function __construct(
        private PayrollAdjustmentServiceInterface $service,
        private EmployeeRepositoryInterface $employees,
        private CurrentUserIdHolder $currentUser,
        private ValidatorInterface $validator,
        private ResponseFactory $responseFactory,
    ) {
    }

    #[OA\Get(
        path: '/payroll/adjustments',
        summary: 'Список корректировок ФОТ',
        tags: ['Payroll'],
        parameters: [
            new OA\Parameter(name: 'employeeId', in: 'query', required: false, schema: new OA\Schema(type: 'integer')),
            new OA\Parameter(name: 'kind', in: 'query', required: false, schema: new OA\Schema(type: 'string', enum: ['bonus', 'deduction', 'other'])),
            new OA\Parameter(name: 'from', in: 'query', required: false, schema: new OA\Schema(type: 'string', format: 'date')),
            new OA\Parameter(name: 'to', in: 'query', required: false, schema: new OA\Schema(type: 'string', format: 'date')),
            new OA\Parameter(name: 'page', in: 'query', required: false, schema: new OA\Schema(type: 'integer', minimum: 1, default: 1)),
            new OA\Parameter(name: 'perPage', in: 'query', required: false, schema: new OA\Schema(type: 'integer', minimum: 1, maximum: 200, default: 50)),
        ],
        responses: [
            new OA\Response(response: 200, description: 'Страница корректировок'),
            new OA\Response(response: 401, description: 'Не авторизован', content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
            new OA\Response(response: 403, description: 'Доступ запрещён', content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
            new OA\Response(response: 422, description: 'Ошибка валидации', content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
        ],
    )]
    public function index(ServerRequestInterface $request): ResponseInterface
    {
        $query = $request->getQueryParams();
        $params = PaginationParams::fromQuery($query);
        $result = $this->validator->validate($query, [
            'employeeId' => [new Integer(min: 1, skipOnEmpty: true)],
            'kind' => [new In(PayrollAdjustmentKind::values(), skipOnEmpty: true)],
            'from' => [new Date(format: 'php:Y-m-d', skipOnEmpty: true)],
            'to' => [new Date(format: 'php:Y-m-d', skipOnEmpty: true)],
        ]);
        if (!$result->isValid()) {
            return $this->responseFactory->failValidation($result);
        }

        $page = $this->service->findPage(
            $params,
            isset($query['employeeId']) && $query['employeeId'] !== '' ? (int) $query['employeeId'] : null,
            isset($query['kind']) && $query['kind'] !== '' ? (string) $query['kind'] : null,
            isset($query['from']) && $query['from'] !== '' ? new DateTimeImmutable((string) $query['from'], new DateTimeZone('UTC')) : null,
            isset($query['to']) && $query['to'] !== '' ? new DateTimeImmutable((string) $query['to'], new DateTimeZone('UTC')) : null,
        );

        return $this->responseFactory->paginated($page, new PayrollAdjustmentPresenter($this->employees));
    }

    #[OA\Get(
        path: '/payroll/adjustments/{id}',
        summary: 'Корректировка ФОТ по id',
        tags: ['Payroll'],
        parameters: [new OA\Parameter(name: 'id', in: 'path', required: true, schema: new OA\Schema(type: 'integer'))],
        responses: [
            new OA\Response(response: 200, description: 'Корректировка'),
            new OA\Response(response: 401, description: 'Не авторизован', content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
            new OA\Response(response: 403, description: 'Доступ запрещён', content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
            new OA\Response(response: 404, description: 'Корректировка не найдена', content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
        ],
    )]
    public function view(#[RouteArgument] int $id): ResponseInterface
    {
        try {
            $adjustment = $this->service->findById($id);
        } catch (PayrollAdjustmentNotFoundException $e) {
            return $this->responseFactory->notFound($e->getMessage());
        }

        return $this->responseFactory->success($adjustment, new PayrollAdjustmentPresenter($this->employees));
    }

    #[OA\Post(
        path: '/payroll/adjustments',
        summary: 'Создать корректировку ФОТ',
        tags: ['Payroll'],
        requestBody: new OA\RequestBody(
            required: true,
            content: new OA\JsonContent(properties: [
                new OA\Property(property: 'employeeId', type: 'integer'),
                new OA\Property(property: 'period', type: 'string', format: 'date'),
                new OA\Property(property: 'kind', type: 'string', enum: ['bonus', 'deduction', 'other']),
                new OA\Property(property: 'amount', type: 'integer', minimum: 1, description: 'Сумма в копейках, положительная'),
                new OA\Property(property: 'taxable', type: 'boolean', default: true),
                new OA\Property(property: 'contributionBase', type: 'boolean', default: true),
                new OA\Property(property: 'comment', type: 'string', nullable: true),
            ]),
        ),
        responses: [
            new OA\Response(response: 201, description: 'Корректировка создана'),
            new OA\Response(response: 401, description: 'Не авторизован', content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
            new OA\Response(response: 403, description: 'Доступ запрещён', content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
            new OA\Response(response: 404, description: 'Сотрудник не найден', content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
            new OA\Response(response: 422, description: 'Ошибка валидации', content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
        ],
    )]
    public function create(ServerRequestInterface $request): ResponseInterface
    {
        $data = $this->body($request);
        $this->normalizeBooleans($data, ['taxable', 'contributionBase']);
        $result = $this->validator->validate($data, [
            'employeeId' => [new Required(), new Integer(min: 1)],
            'period' => [new Required(), new Date(format: 'php:Y-m-d')],
            'kind' => [new Required(), new In(PayrollAdjustmentKind::values())],
            'amount' => [new Required(), new Integer(min: 1)],
            'taxable' => [new BooleanValue(skipOnEmpty: true)],
            'contributionBase' => [new BooleanValue(skipOnEmpty: true)],
            'comment' => [new StringValue(skipOnEmpty: true), new Length(max: 2000, skipOnEmpty: true)],
        ]);
        if (!$result->isValid()) {
            return $this->responseFactory->failValidation($result);
        }
        $payload = $this->payload($data);
        $payload['employeeId'] = (int) $data['employeeId'];
        $payload['period'] = (string) $data['period'];
        $payload['kind'] = (string) $data['kind'];
        $payload['amount'] = (int) $data['amount'];

        try {
            $adjustment = $this->service->create($payload, $this->currentUser->get());
        } catch (EmployeeNotFoundException $e) {
            return $this->responseFactory->notFound($e->getMessage());
        } catch (InvalidArgumentException $e) {
            return $this->responseFactory->fail($e->getMessage(), httpCode: Status::UNPROCESSABLE_ENTITY);
        }

        return $this->responseFactory
            ->success($adjustment, new PayrollAdjustmentPresenter($this->employees))
            ->withStatus(Status::CREATED);
    }

    #[OA\Patch(
        path: '/payroll/adjustments/{id}',
        summary: 'Изменить корректировку ФОТ',
        tags: ['Payroll'],
        parameters: [new OA\Parameter(name: 'id', in: 'path', required: true, schema: new OA\Schema(type: 'integer'))],
        requestBody: new OA\RequestBody(
            required: true,
            content: new OA\JsonContent(properties: [
                new OA\Property(property: 'employeeId', type: 'integer'),
                new OA\Property(property: 'period', type: 'string', format: 'date'),
                new OA\Property(property: 'kind', type: 'string', enum: ['bonus', 'deduction', 'other']),
                new OA\Property(property: 'amount', type: 'integer', minimum: 1),
                new OA\Property(property: 'taxable', type: 'boolean'),
                new OA\Property(property: 'contributionBase', type: 'boolean'),
                new OA\Property(property: 'comment', type: 'string', nullable: true),
            ]),
        ),
        responses: [
            new OA\Response(response: 200, description: 'Корректировка изменена'),
            new OA\Response(response: 401, description: 'Не авторизован', content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
            new OA\Response(response: 403, description: 'Доступ запрещён', content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
            new OA\Response(response: 404, description: 'Корректировка или сотрудник не найдены', content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
            new OA\Response(response: 422, description: 'Ошибка валидации', content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
        ],
    )]
    public function update(ServerRequestInterface $request, #[RouteArgument] int $id): ResponseInterface
    {
        $data = $this->body($request);
        if ($data === []) {
            return $this->responseFactory->fail('Request body must contain at least one field.', httpCode: Status::UNPROCESSABLE_ENTITY);
        }
        $this->normalizeBooleans($data, ['taxable', 'contributionBase']);

        $rules = [];
        if (array_key_exists('employeeId', $data)) {
            $rules['employeeId'] = [new Integer(min: 1)];
        }
        if (array_key_exists('period', $data)) {
            $rules['period'] = [new Date(format: 'php:Y-m-d')];
        }
        if (array_key_exists('kind', $data)) {
            $rules['kind'] = [new In(PayrollAdjustmentKind::values())];
        }
        if (array_key_exists('amount', $data)) {
            $rules['amount'] = [new Integer(min: 1)];
        }
        if (array_key_exists('taxable', $data)) {
            $rules['taxable'] = [new BooleanValue()];
        }
        if (array_key_exists('contributionBase', $data)) {
            $rules['contributionBase'] = [new BooleanValue()];
        }
        if (array_key_exists('comment', $data)) {
            $rules['comment'] = [new StringValue(skipOnEmpty: true), new Length(max: 2000, skipOnEmpty: true)];
        }
        $result = $this->validator->validate($data, $rules);
        if (!$result->isValid()) {
            return $this->responseFactory->failValidation($result);
        }

        try {
            $adjustment = $this->service->update($id, $this->payload($data));
        } catch (PayrollAdjustmentNotFoundException | EmployeeNotFoundException $e) {
            return $this->responseFactory->notFound($e->getMessage());
        } catch (InvalidArgumentException $e) {
            return $this->responseFactory->fail($e->getMessage(), httpCode: Status::UNPROCESSABLE_ENTITY);
        }

        return $this->responseFactory->success($adjustment, new PayrollAdjustmentPresenter($this->employees));
    }

    #[OA\Delete(
        path: '/payroll/adjustments/{id}',
        summary: 'Удалить корректировку ФОТ',
        tags: ['Payroll'],
        parameters: [new OA\Parameter(name: 'id', in: 'path', required: true, schema: new OA\Schema(type: 'integer'))],
        responses: [
            new OA\Response(response: 200, description: 'Корректировка удалена'),
            new OA\Response(response: 401, description: 'Не авторизован', content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
            new OA\Response(response: 403, description: 'Доступ запрещён', content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
            new OA\Response(response: 404, description: 'Корректировка не найдена', content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
        ],
    )]
    public function delete(#[RouteArgument] int $id): ResponseInterface
    {
        try {
            $this->service->delete($id);
        } catch (PayrollAdjustmentNotFoundException $e) {
            return $this->responseFactory->notFound($e->getMessage());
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

    /**
     * @param array<array-key, mixed> $data
     * @param list<string> $fields
     */
    private function normalizeBooleans(array &$data, array $fields): void
    {
        foreach ($fields as $field) {
            if (array_key_exists($field, $data) && is_bool($data[$field])) {
                $data[$field] = $data[$field] ? '1' : '0';
            }
        }
    }

    /**
     * @param array<array-key, mixed> $data
     * @return array<string, mixed>
     */
    private function payload(array $data): array
    {
        $payload = [];
        if (array_key_exists('employeeId', $data)) {
            $payload['employeeId'] = (int) $data['employeeId'];
        }
        if (array_key_exists('period', $data)) {
            $payload['period'] = (string) $data['period'];
        }
        if (array_key_exists('kind', $data)) {
            $payload['kind'] = (string) $data['kind'];
        }
        if (array_key_exists('amount', $data)) {
            $payload['amount'] = (int) $data['amount'];
        }
        if (array_key_exists('taxable', $data)) {
            $payload['taxable'] = $data['taxable'] === true || $data['taxable'] === '1' || $data['taxable'] === 1;
        }
        if (array_key_exists('contributionBase', $data)) {
            $payload['contributionBase'] = $data['contributionBase'] === true || $data['contributionBase'] === '1' || $data['contributionBase'] === 1;
        }
        if (array_key_exists('comment', $data)) {
            $payload['comment'] = $data['comment'] === null || $data['comment'] === '' ? null : (string) $data['comment'];
        }

        return $payload;
    }
}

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
use App\Module\Payroll\Api\Presenter\PayrollPaymentPresenter;
use App\Module\Payroll\Domain\Exception\PayrollPaymentNotFoundException;
use App\Module\Payroll\Domain\Exception\PayrollPolicyMissingException;
use App\Module\Payroll\Domain\Exception\ProductionCalendarMissingException;
use App\Module\Payroll\Domain\Service\PayrollServiceInterface;
use App\Module\Payroll\Domain\ValueObject\PayrollRunResult;
use App\Module\Category\Domain\Exception\CategoryNotFoundException;
use App\Module\Payroll\Domain\Exception\EmployeeNotFoundException;
use App\Module\Payroll\Domain\Exception\PayrollCurrencyMismatchException;
use App\Module\Payroll\Domain\Exception\PayrollEmployeeNotWorkingException;
use App\Module\Payroll\Domain\Exception\PayrollInvalidPeriodException;
use App\Module\Payroll\Domain\Exception\PayrollPaymentAlreadyPaidException;
use App\Module\Payroll\Domain\Exception\PayrollPaymentCancelledException;
use App\Module\Payroll\Domain\Exception\PayrollPaymentExistsException;
use App\Module\Payroll\Domain\Exception\PayrollPaymentNotCancellableException;
use App\Shared\Api\Pagination\PaginationParams;
use App\Module\Wallet\Domain\Exception\WalletNotFoundException;
use App\Module\Wallet\Domain\Repository\WalletRepositoryInterface;
use InvalidArgumentException;
use DateTimeImmutable;
use DateTimeZone;
use OpenApi\Attributes as OA;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Yiisoft\Http\Status;
use Yiisoft\Router\HydratorAttribute\RouteArgument;
use Yiisoft\Validator\Rule\BooleanValue;
use Yiisoft\Validator\Rule\Date\Date;
use Yiisoft\Validator\Rule\In;
use Yiisoft\Validator\Rule\Integer;
use Yiisoft\Validator\Rule\Required;
use Yiisoft\Validator\ValidatorInterface;

use function array_key_exists;
use App\Module\Payroll\Domain\Repository\PayrollPayoutRepositoryInterface;
use App\Module\Payroll\Domain\Service\PayrollSalaryStaleDetectorInterface;

final readonly class PayrollController
{
    private const STATUS_LIST = ['calculated', 'paid', 'cancelled'];
    private const SORT_LIST = ['period', 'employee', 'gross', 'ndfl', 'contributions', 'net', 'status', 'createdAt'];
    private const ORDER_LIST = ['asc', 'desc'];

    public function __construct(
        private PayrollServiceInterface $service,
        private ValidatorInterface $validator,
        private ResponseFactory $responseFactory,
        private WalletRepositoryInterface $walletRepository,
        private PayrollPayoutRepositoryInterface $payoutRepository,
        private PayrollSalaryStaleDetectorInterface $salaryStaleDetector,
    ) {
    }

    private function presenter(): PayrollPaymentPresenter
    {
        return new PayrollPaymentPresenter($this->walletRepository, $this->payoutRepository, $this->salaryStaleDetector);
    }

    #[OA\Get(
        path: '/payroll',
        summary: 'Список начислений по ФОТ',
        description: 'Постраничный ответ: data = {items, total, page, perPage, pages}.',
        tags: ['Payroll'],
        parameters: [
            new OA\Parameter(name: 'employeeId', in: 'query', required: false, schema: new OA\Schema(type: 'integer')),
            new OA\Parameter(name: 'status', in: 'query', required: false, schema: new OA\Schema(type: 'string', enum: ['calculated', 'paid', 'cancelled'])),
            new OA\Parameter(name: 'from', in: 'query', required: false, schema: new OA\Schema(type: 'string', format: 'date', description: 'Период начисления пересекается с [from, to]')),
            new OA\Parameter(name: 'to', in: 'query', required: false, schema: new OA\Schema(type: 'string', format: 'date')),
            new OA\Parameter(name: 'sort', in: 'query', required: false, schema: new OA\Schema(type: 'string', enum: ['period', 'employee', 'gross', 'ndfl', 'contributions', 'net', 'status', 'createdAt'])),
            new OA\Parameter(name: 'order', in: 'query', required: false, schema: new OA\Schema(type: 'string', enum: ['asc', 'desc'], default: 'asc')),
            new OA\Parameter(name: 'page', in: 'query', required: false, schema: new OA\Schema(type: 'integer', minimum: 1, default: 1)),
            new OA\Parameter(name: 'perPage', in: 'query', required: false, schema: new OA\Schema(type: 'integer', minimum: 1, maximum: 200, default: 50)),
        ],
        responses: [
            new OA\Response(response: 200, description: 'Страница списка начислений'),
            new OA\Response(response: 401, description: 'Не авторизован', content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
            new OA\Response(response: 403, description: 'Доступ запрещён', content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
            new OA\Response(response: 422, description: 'Ошибки валидации', content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
        ],
    )]
    public function index(ServerRequestInterface $request): ResponseInterface
    {
        $query = $request->getQueryParams();
        $params = PaginationParams::fromQuery($query);

        $result = $this->validator->validate($query, [
            'employeeId' => [new Integer(min: 1, skipOnEmpty: true)],
            'status' => [new In(self::STATUS_LIST, skipOnEmpty: true)],
            'from' => [new Date(format: 'php:Y-m-d', skipOnEmpty: true)],
            'to' => [new Date(format: 'php:Y-m-d', skipOnEmpty: true)],
            'sort' => [new In(self::SORT_LIST, skipOnEmpty: true)],
            'order' => [new In(self::ORDER_LIST, skipOnEmpty: true)],
        ]);

        if (!$result->isValid()) {
            return $this->responseFactory->failValidation($result);
        }

        $page = $this->service->findPage(
            $params,
            isset($query['employeeId']) ? (int) $query['employeeId'] : null,
            self::stringOrNull($query, 'status'),
            self::dateOrNull($query, 'from'),
            self::dateOrNull($query, 'to'),
            self::stringOrNull($query, 'sort'),
            self::stringOrNull($query, 'order') ?? 'asc',
        );

        return $this->responseFactory->paginated($page, $this->presenter());
    }

    #[OA\Post(
        path: '/payroll',
        summary: 'Рассчитать начисление одному сотруднику',
        description: 'Период должен лежать внутри одного календарного месяца. Начисление за тот же период повторно не создаётся (409).',
        tags: ['Payroll'],
        requestBody: new OA\RequestBody(
            required: true,
            content: new OA\JsonContent(properties: [
                new OA\Property(property: 'employeeId', type: 'integer', example: 1),
                new OA\Property(property: 'periodStart', type: 'string', format: 'date', example: '2026-09-01'),
                new OA\Property(property: 'periodEnd', type: 'string', format: 'date', example: '2026-09-30'),
                new OA\Property(property: 'considerAbsences', type: 'boolean', description: 'Учитывать отсутствия и больничные при расчёте оклада (по умолчанию true)', example: true),
            ]),
        ),
        responses: [
            new OA\Response(response: 201, description: 'Начисление рассчитано'),
            new OA\Response(response: 401, description: 'Не авторизован', content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
            new OA\Response(response: 403, description: 'Доступ запрещён', content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
            new OA\Response(response: 404, description: 'Сотрудник не найден', content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
            new OA\Response(response: 409, description: 'Начисление за период уже существует', content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
            new OA\Response(response: 422, description: 'Ошибки валидации или сотрудник не работал в периоде', content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
        ],
    )]
    public function create(ServerRequestInterface $request): ResponseInterface
    {
        $data = $this->body($request);

        $rules = [
            'employeeId' => [new Required(), new Integer(min: 1)],
            'periodStart' => [new Required(), new Date(format: 'php:Y-m-d')],
            'periodEnd' => [new Required(), new Date(format: 'php:Y-m-d')],
        ];
        if (array_key_exists('considerAbsences', $data)) {
            $rules['considerAbsences'] = [new BooleanValue()];
        }
        $result = $this->validator->validate($data, $rules);

        if (!$result->isValid()) {
            return $this->responseFactory->failValidation($result);
        }

        try {
            $payment = $this->service->create(
                (int) $data['employeeId'],
                new DateTimeImmutable((string) $data['periodStart'], new DateTimeZone('UTC')),
                new DateTimeImmutable((string) $data['periodEnd'], new DateTimeZone('UTC')),
                (bool) ($data['considerAbsences'] ?? true),
            );
        } catch (PayrollPaymentExistsException $e) {
            return $this->responseFactory->fail($e->getMessage(), httpCode: Status::CONFLICT);
        } catch (EmployeeNotFoundException $e) {
            return $this->responseFactory->notFound($e->getMessage());
        } catch (PayrollPolicyMissingException | ProductionCalendarMissingException $e) {
            return $this->responseFactory->fail($e->getMessage(), $e->toErrorData(), httpCode: Status::UNPROCESSABLE_ENTITY);
        } catch (PayrollEmployeeNotWorkingException | PayrollInvalidPeriodException | InvalidArgumentException $e) {
            return $this->responseFactory->fail($e->getMessage(), httpCode: Status::UNPROCESSABLE_ENTITY);
        }

        return $this->responseFactory
            ->success($payment, $this->presenter())
            ->withStatus(Status::CREATED);
    }

    #[OA\Post(
        path: '/payroll/calculate',
        summary: 'Массовый расчёт начислений за период',
        description: 'Создаёт начисления всем сотрудникам, работавшим в периоде; у кого начисление уже есть — пропускает (idempotентно).',
        tags: ['Payroll'],
        requestBody: new OA\RequestBody(
            required: true,
            content: new OA\JsonContent(properties: [
                new OA\Property(property: 'periodStart', type: 'string', format: 'date', example: '2026-09-01'),
                new OA\Property(property: 'periodEnd', type: 'string', format: 'date', example: '2026-09-30'),
                new OA\Property(property: 'considerAbsences', type: 'boolean', description: 'Учитывать отсутствия и больничные при расчёте оклада (по умолчанию true)', example: true),
            ]),
        ),
        responses: [
            new OA\Response(response: 200, description: 'Итог расчёта: employeesProcessed, created, skipped, totalGross, totalNet, payments[], skippedReasons[]'),
            new OA\Response(response: 401, description: 'Не авторизован', content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
            new OA\Response(response: 403, description: 'Доступ запрещён', content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
            new OA\Response(response: 422, description: 'Ошибки валидации или период вне месяца', content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
        ],
    )]
    public function calculate(ServerRequestInterface $request): ResponseInterface
    {
        $data = $this->body($request);

        $rules = [
            'periodStart' => [new Required(), new Date(format: 'php:Y-m-d')],
            'periodEnd' => [new Required(), new Date(format: 'php:Y-m-d')],
        ];
        if (array_key_exists('considerAbsences', $data)) {
            $rules['considerAbsences'] = [new BooleanValue()];
        }
        $result = $this->validator->validate($data, $rules);

        if (!$result->isValid()) {
            return $this->responseFactory->failValidation($result);
        }

        try {
            $run = $this->service->calculatePeriod(
                new DateTimeImmutable((string) $data['periodStart'], new DateTimeZone('UTC')),
                new DateTimeImmutable((string) $data['periodEnd'], new DateTimeZone('UTC')),
                (bool) ($data['considerAbsences'] ?? true),
            );
        } catch (PayrollPolicyMissingException | ProductionCalendarMissingException $e) {
            return $this->responseFactory->fail($e->getMessage(), $e->toErrorData(), httpCode: Status::UNPROCESSABLE_ENTITY);
        } catch (PayrollEmployeeNotWorkingException | PayrollInvalidPeriodException | InvalidArgumentException $e) {
            return $this->responseFactory->fail($e->getMessage(), httpCode: Status::UNPROCESSABLE_ENTITY);
        }

        return $this->responseFactory->success($this->presentRun($run));
    }

    #[OA\Get(
        path: '/payroll/{id}',
        summary: 'Начисление по id',
        tags: ['Payroll'],
        parameters: [new OA\Parameter(name: 'id', in: 'path', required: true, schema: new OA\Schema(type: 'integer'))],
        responses: [
            new OA\Response(response: 200, description: 'Данные начисления'),
            new OA\Response(response: 401, description: 'Не авторизован', content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
            new OA\Response(response: 403, description: 'Доступ запрещён', content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
            new OA\Response(response: 404, description: 'Начисление не найдено', content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
        ],
    )]
    public function view(#[RouteArgument] int $id): ResponseInterface
    {
        $payment = $this->service->findById($id);

        if ($payment === null) {
            return $this->responseFactory->notFound(PayrollPaymentNotFoundException::forId($id)->getMessage());
        }

        return $this->responseFactory->success($payment, $this->presenter());
    }

    #[OA\Patch(
        path: '/payroll/{id}',
        summary: 'Изменить период начисления',
        description: 'Доступно только для невыплаченного начисления; суммы пересчитываются.',
        tags: ['Payroll'],
        parameters: [new OA\Parameter(name: 'id', in: 'path', required: true, schema: new OA\Schema(type: 'integer'))],
        requestBody: new OA\RequestBody(
            required: true,
            content: new OA\JsonContent(properties: [
                new OA\Property(property: 'periodStart', type: 'string', format: 'date'),
                new OA\Property(property: 'periodEnd', type: 'string', format: 'date'),
                new OA\Property(property: 'considerAbsences', type: 'boolean', description: 'Учитывать отсутствия и больничные при расчёте оклада'),
            ]),
        ),
        responses: [
            new OA\Response(response: 200, description: 'Начисление пересчитано'),
            new OA\Response(response: 401, description: 'Не авторизован', content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
            new OA\Response(response: 403, description: 'Доступ запрещён', content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
            new OA\Response(response: 404, description: 'Начисление не найдено', content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
            new OA\Response(response: 409, description: 'Начисление выплачено или аннулировано', content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
            new OA\Response(response: 422, description: 'Ошибки валидации или нет политики/календаря', content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
        ],
    )]
    public function update(ServerRequestInterface $request, #[RouteArgument] int $id): ResponseInterface
    {
        $data = $this->body($request);

        $rules = [];
        if (array_key_exists('periodStart', $data)) {
            $rules['periodStart'] = [new Date(format: 'php:Y-m-d')];
        }

        if (array_key_exists('periodEnd', $data)) {
            $rules['periodEnd'] = [new Date(format: 'php:Y-m-d')];
        }

        if (array_key_exists('considerAbsences', $data)) {
            $rules['considerAbsences'] = [new BooleanValue()];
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
            $payment = $this->service->update($id, $fields);
        } catch (PayrollPaymentNotFoundException $e) {
            return $this->responseFactory->notFound($e->getMessage());
        } catch (PayrollPaymentCancelledException $e) {
            return $this->responseFactory->fail($e->getMessage(), httpCode: Status::CONFLICT);
        } catch (PayrollPaymentAlreadyPaidException $e) {
            return $this->responseFactory->fail($e->getMessage(), httpCode: Status::CONFLICT);
        } catch (PayrollPaymentExistsException $e) {
            return $this->responseFactory->fail($e->getMessage(), httpCode: Status::CONFLICT);
        } catch (PayrollPolicyMissingException | ProductionCalendarMissingException $e) {
            return $this->responseFactory->fail($e->getMessage(), $e->toErrorData(), httpCode: Status::UNPROCESSABLE_ENTITY);
        } catch (PayrollEmployeeNotWorkingException | PayrollInvalidPeriodException | InvalidArgumentException $e) {
            return $this->responseFactory->fail($e->getMessage(), httpCode: Status::UNPROCESSABLE_ENTITY);
        }

        return $this->responseFactory->success($payment, $this->presenter());
    }

    #[OA\Post(
        path: '/payroll/{id}/recalculate',
        summary: 'Пересчитать начисление',
        description: 'Доступно только для calculated-начисления; пересчитывает по текущей политике и календарю, сохраняет снимок расчёта.',
        tags: ['Payroll'],
        parameters: [new OA\Parameter(name: 'id', in: 'path', required: true, schema: new OA\Schema(type: 'integer'))],
        requestBody: new OA\RequestBody(
            required: false,
            content: new OA\JsonContent(properties: [
                new OA\Property(property: 'considerAbsences', type: 'boolean', description: 'Учитывать отсутствия и больничные при расчёте оклада; если не передано — сохраняется прежний режим'),
            ]),
        ),
        responses: [
            new OA\Response(response: 200, description: 'Начисление пересчитано'),
            new OA\Response(response: 401, description: 'Не авторизован', content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
            new OA\Response(response: 403, description: 'Доступ запрещён', content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
            new OA\Response(response: 404, description: 'Начисление не найдено', content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
            new OA\Response(response: 409, description: 'Начисление выплачено или аннулировано', content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
            new OA\Response(response: 422, description: 'Нет политики/календаря или ошибка расчёта', content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
        ],
    )]
    public function recalculate(ServerRequestInterface $request, #[RouteArgument] int $id): ResponseInterface
    {
        $data = $this->body($request);
        $considerAbsences = null;
        if (array_key_exists('considerAbsences', $data)) {
            $result = $this->validator->validate($data, [
                'considerAbsences' => [new BooleanValue()],
            ]);
            if (!$result->isValid()) {
                return $this->responseFactory->failValidation($result);
            }
            $considerAbsences = (bool) $data['considerAbsences'];
        }

        try {
            $payment = $this->service->recalculate($id, $considerAbsences);
        } catch (PayrollPaymentNotFoundException $e) {
            return $this->responseFactory->notFound($e->getMessage());
        } catch (PayrollPaymentAlreadyPaidException | PayrollPaymentCancelledException $e) {
            return $this->responseFactory->fail($e->getMessage(), httpCode: Status::CONFLICT);
        } catch (PayrollPolicyMissingException | ProductionCalendarMissingException $e) {
            return $this->responseFactory->fail($e->getMessage(), $e->toErrorData(), httpCode: Status::UNPROCESSABLE_ENTITY);
        } catch (PayrollEmployeeNotWorkingException | PayrollInvalidPeriodException | InvalidArgumentException $e) {
            return $this->responseFactory->fail($e->getMessage(), httpCode: Status::UNPROCESSABLE_ENTITY);
        }

        return $this->responseFactory->success($payment, $this->presenter());
    }

    #[OA\Post(
        path: '/payroll/{id}/pay',
        summary: 'Выплатить начисление',
        description: 'Создаёт расходную операцию на netAmount и переводит начисление в статус paid.',
        tags: ['Payroll'],
        parameters: [new OA\Parameter(name: 'id', in: 'path', required: true, schema: new OA\Schema(type: 'integer'))],
        requestBody: new OA\RequestBody(
            required: true,
            content: new OA\JsonContent(properties: [
                new OA\Property(property: 'walletId', type: 'integer', description: 'Валюта кошелька должна совпадать с валютой начисления', example: 1),
                new OA\Property(property: 'date', type: 'string', format: 'date', description: 'Дата выплаты, по умолчанию сегодня'),
                new OA\Property(property: 'categoryId', type: 'integer', description: 'Категория расхода (необязательно)'),
            ]),
        ),
        responses: [
            new OA\Response(response: 200, description: 'Начисление выплачено, создана операция'),
            new OA\Response(response: 401, description: 'Не авторизован', content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
            new OA\Response(response: 403, description: 'Доступ запрещён', content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
            new OA\Response(response: 404, description: 'Начисление или кошелёк не найден', content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
            new OA\Response(response: 409, description: 'Начисление уже выплачено или аннулировано', content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
            new OA\Response(response: 422, description: 'Валюта кошелька не совпадает или ошибки валидации', content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
        ],
    )]
    public function pay(ServerRequestInterface $request, #[RouteArgument] int $id): ResponseInterface
    {
        $data = $this->body($request);

        $result = $this->validator->validate($data, [
            'walletId' => [new Required(), new Integer(min: 1)],
            'date' => [new Date(format: 'php:Y-m-d', skipOnEmpty: true)],
            'categoryId' => [new Integer(min: 1, skipOnEmpty: true)],
            'amount' => [new Integer(min: 1, skipOnEmpty: true)],
        ]);

        if (!$result->isValid()) {
            return $this->responseFactory->failValidation($result);
        }

        try {
            $payment = $this->service->pay(
                $id,
                (int) $data['walletId'],
                isset($data['date']) ? new DateTimeImmutable((string) $data['date'], new DateTimeZone('UTC')) : null,
                isset($data['categoryId']) ? (int) $data['categoryId'] : null,
                    isset($data['amount']) && $data['amount'] !== '' ? (int) $data['amount'] : null,
            );
        } catch (PayrollPaymentNotFoundException $e) {
            return $this->responseFactory->notFound($e->getMessage());
        } catch (PayrollPaymentAlreadyPaidException | PayrollPaymentCancelledException $e) {
            return $this->responseFactory->fail($e->getMessage(), httpCode: Status::CONFLICT);
        } catch (WalletNotFoundException | CategoryNotFoundException $e) {
            return $this->responseFactory->notFound($e->getMessage());
        } catch (PayrollCurrencyMismatchException | InvalidArgumentException $e) {
            return $this->responseFactory->fail($e->getMessage(), httpCode: Status::UNPROCESSABLE_ENTITY);
        }

        return $this->responseFactory->success($payment, $this->presenter());
    }

    #[OA\Post(
        path: '/payroll/{id}/cancel',
        summary: 'Аннулировать начисление',
        tags: ['Payroll'],
        parameters: [new OA\Parameter(name: 'id', in: 'path', required: true, schema: new OA\Schema(type: 'integer'))],
        responses: [
            new OA\Response(response: 200, description: 'Начисление аннулировано'),
            new OA\Response(response: 401, description: 'Не авторизован', content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
            new OA\Response(response: 403, description: 'Доступ запрещён', content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
            new OA\Response(response: 404, description: 'Начисление не найдено', content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
            new OA\Response(response: 409, description: 'Начисление уже выплачено', content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
        ],
    )]
    public function cancel(#[RouteArgument] int $id): ResponseInterface
    {
        try {
            $payment = $this->service->cancel($id);
        } catch (PayrollPaymentNotFoundException $e) {
            return $this->responseFactory->notFound($e->getMessage());
        } catch (PayrollPaymentNotCancellableException $e) {
            return $this->responseFactory->fail($e->getMessage(), httpCode: Status::CONFLICT);
        }

        return $this->responseFactory->success($payment, $this->presenter());
    }

    #[OA\Delete(
        path: '/payroll/{id}',
        summary: 'Удалить начисление',
        description: 'Невозможно для выплаченного начисления (409).',
        tags: ['Payroll'],
        parameters: [new OA\Parameter(name: 'id', in: 'path', required: true, schema: new OA\Schema(type: 'integer'))],
        responses: [
            new OA\Response(response: 200, description: 'Начисление удалено'),
            new OA\Response(response: 401, description: 'Не авторизован', content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
            new OA\Response(response: 403, description: 'Доступ запрещён', content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
            new OA\Response(response: 404, description: 'Начисление не найдено', content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
            new OA\Response(response: 409, description: 'Начисление выплачено', content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
        ],
    )]
    public function delete(#[RouteArgument] int $id): ResponseInterface
    {
        try {
            $this->service->delete($id);
        } catch (PayrollPaymentNotFoundException $e) {
            return $this->responseFactory->notFound($e->getMessage());
        } catch (PayrollPaymentAlreadyPaidException $e) {
            return $this->responseFactory->fail($e->getMessage(), httpCode: Status::CONFLICT);
        }

        return $this->responseFactory->success();
    }

    /**
     * @return array<string, mixed>
     */
    private function presentRun(PayrollRunResult $run): array
    {
        return [
            'employeesProcessed' => $run->employeesProcessed,
            'created' => count($run->payments),
            'skipped' => count($run->skipped),
            'periodStart' => $run->periodStart,
            'periodEnd' => $run->periodEnd,
            'totalGross' => $run->gross,
            'totalNet' => $run->net,
            'payments' => array_map(
                static fn (object $summary): array => $summary->toArray(),
                $run->payments,
            ),
            'skippedReasons' => $run->skipped,
        ];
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

    /**
     * @param array<array-key, mixed> $data
     */
    private static function dateOrNull(array $data, string $key): ?DateTimeImmutable
    {
        return isset($data[$key]) && $data[$key] !== ''
            ? new DateTimeImmutable((string) $data[$key], new DateTimeZone('UTC'))
            : null;
    }
}

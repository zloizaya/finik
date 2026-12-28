<?php

declare(strict_types=1);

namespace App\Module\Payroll\Api\Controller;

use App\Api\Shared\ResponseFactory;
use App\Module\Payroll\Domain\Exception\EmployeeNotFoundException;
use App\Module\Payroll\Domain\Service\PayrollDebtServiceInterface;
use App\Shared\Api\Pagination\PaginationParams;
use DateTimeImmutable;
use DateTimeZone;
use OpenApi\Attributes as OA;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Yiisoft\Router\HydratorAttribute\RouteArgument;
use Yiisoft\Validator\Rule\Date\Date;
use Yiisoft\Validator\Rule\In;
use Yiisoft\Validator\Rule\Integer;
use Yiisoft\Validator\Rule\StringValue;
use Yiisoft\Validator\ValidatorInterface;

use function array_merge;
use function is_string;

final readonly class PayrollDebtController
{
    public function __construct(
        private PayrollDebtServiceInterface $service,
        private ValidatorInterface $validator,
        private ResponseFactory $responseFactory,
    ) {}

    #[OA\Get(
        path: '/payroll/debts',
        summary: 'Отчёт по задолженностям перед сотрудниками',
        description: 'Задолженность по невыплаченным остаткам начислений ФОТ: оклад, отпускные, пособия и расчёт при увольнении.',
        tags: ['Payroll'],
        parameters: [
            new OA\Parameter(name: 'from', in: 'query', schema: new OA\Schema(type: 'string', format: 'date')),
            new OA\Parameter(name: 'to', in: 'query', schema: new OA\Schema(type: 'string', format: 'date')),
            new OA\Parameter(name: 'employeeId', in: 'query', schema: new OA\Schema(type: 'integer')),
            new OA\Parameter(name: 'departmentId', in: 'query', schema: new OA\Schema(type: 'integer')),
            new OA\Parameter(name: 'currency', in: 'query', schema: new OA\Schema(type: 'string')),
            new OA\Parameter(name: 'display', in: 'query', schema: new OA\Schema(type: 'string', enum: ['gross', 'net'])),
        ],
    )]
    #[OA\Response(response: 200, description: 'Отчёт по задолженностям')]
    public function index(ServerRequestInterface $request): ResponseInterface
    {
        $query = $request->getQueryParams();
        $data = [
            'from' => $query['from'] ?? null,
            'to' => $query['to'] ?? null,
            'employeeId' => $query['employeeId'] ?? null,
            'departmentId' => $query['departmentId'] ?? null,
            'currency' => isset($query['currency']) && $query['currency'] !== '' ? (string) $query['currency'] : null,
            'display' => isset($query['display']) && $query['display'] !== '' ? (string) $query['display'] : null,
        ];
        $result = $this->validator->validate($data, [
            'from' => [new Date(format: 'php:Y-m-d', skipOnEmpty: true)],
            'to' => [new Date(format: 'php:Y-m-d', skipOnEmpty: true)],
            'employeeId' => [new Integer(min: 1, skipOnEmpty: true)],
            'departmentId' => [new Integer(min: 1, skipOnEmpty: true)],
            'display' => [new In(['gross', 'net'], skipOnEmpty: true)],
        ]);
        if (!$result->isValid()) {
            return $this->responseFactory->failValidation($result);
        }

        $from = isset($data['from']) && $data['from'] !== ''
            ? new DateTimeImmutable((string) $data['from'], new DateTimeZone('UTC'))
            : null;
        $to = isset($data['to']) && $data['to'] !== ''
            ? new DateTimeImmutable((string) $data['to'], new DateTimeZone('UTC'))
            : null;

        return $this->responseFactory->success($this->service->report(
            $from,
            $to,
            isset($data['employeeId']) ? (int) $data['employeeId'] : null,
            isset($data['departmentId']) ? (int) $data['departmentId'] : null,
            $data['currency'],
            self::stringOrNull($query, 'display') ?? 'net',
        ));
    }
    #[OA\Get(
        path: '/payroll/debts/employees',
        summary: 'Задолженность по сотрудникам (агрегированно)',
        description: 'Одна строка на сотрудника и валюту: количество документов с долгом, начислено, выплачено, остаток и последняя выплата.',
        tags: ['Payroll'],
        parameters: [
            new OA\Parameter(name: 'from', in: 'query', required: false, schema: new OA\Schema(type: 'string', format: 'date')),
            new OA\Parameter(name: 'to', in: 'query', required: false, schema: new OA\Schema(type: 'string', format: 'date')),
            new OA\Parameter(name: 'employeeId', in: 'query', required: false, schema: new OA\Schema(type: 'integer')),
            new OA\Parameter(name: 'departmentId', in: 'query', required: false, schema: new OA\Schema(type: 'integer')),
            new OA\Parameter(name: 'currency', in: 'query', required: false, schema: new OA\Schema(type: 'string')),
            new OA\Parameter(name: 'status', in: 'query', required: false, schema: new OA\Schema(type: 'string', enum: ['has_debt', 'overdue', 'partially_paid'])),
            new OA\Parameter(name: 'search', in: 'query', required: false, schema: new OA\Schema(type: 'string')),
            new OA\Parameter(name: 'sort', in: 'query', required: false, schema: new OA\Schema(type: 'string', enum: ['employeeName', 'documents', 'accrued', 'paid', 'remaining', 'lastPayment'])),
            new OA\Parameter(name: 'order', in: 'query', required: false, schema: new OA\Schema(type: 'string', enum: ['asc', 'desc'])),
            new OA\Parameter(name: 'display', in: 'query', required: false, schema: new OA\Schema(type: 'string', enum: ['gross', 'net'])),
            new OA\Parameter(name: 'page', in: 'query', required: false, schema: new OA\Schema(type: 'integer', minimum: 1, default: 1)),
            new OA\Parameter(name: 'perPage', in: 'query', required: false, schema: new OA\Schema(type: 'integer', minimum: 1, maximum: 200, default: 50)),
        ],
        responses: [
            new OA\Response(response: 200, description: 'Агрегированный список сотрудников с задолженностью'),
            new OA\Response(response: 401, description: 'Не авторизован', content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
            new OA\Response(response: 403, description: 'Доступ запрещён', content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
            new OA\Response(response: 422, description: 'Ошибки валидации', content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
        ],
    )]
    public function employees(ServerRequestInterface $request): ResponseInterface
    {
        $query = $request->getQueryParams();
        $rules = array_merge([
            'from' => [new Date(format: 'php:Y-m-d', skipOnEmpty: true)],
            'to' => [new Date(format: 'php:Y-m-d', skipOnEmpty: true)],
            'employeeId' => [new Integer(min: 1, skipOnEmpty: true)],
            'departmentId' => [new Integer(min: 1, skipOnEmpty: true)],
            'currency' => [new StringValue(skipOnEmpty: true)],
            'status' => [new In(['has_debt', 'overdue', 'partially_paid'], skipOnEmpty: true)],
            'display' => [new In(['gross', 'net'], skipOnEmpty: true)],
            'search' => [new StringValue(skipOnEmpty: true)],
            'sort' => [new In(['employeeName', 'documents', 'accrued', 'paid', 'remaining', 'lastPayment'], skipOnEmpty: true)],
            'order' => [new In(['asc', 'desc'], skipOnEmpty: true)],
        ], PaginationParams::rules());
        $result = $this->validator->validate($query, $rules);
        if (!$result->isValid()) {
            return $this->responseFactory->failValidation($result);
        }

        $params = PaginationParams::fromQuery($query);
        $from = self::date($query['from'] ?? null);
        $to = self::date($query['to'] ?? null);

        return $this->responseFactory->success($this->service->employeesReport(
            $from,
            $to,
            isset($query['employeeId']) && $query['employeeId'] !== '' ? (int) $query['employeeId'] : null,
            isset($query['departmentId']) && $query['departmentId'] !== '' ? (int) $query['departmentId'] : null,
            self::stringOrNull($query, 'currency'),
            self::stringOrNull($query, 'status'),
            self::stringOrNull($query, 'search'),
            self::stringOrNull($query, 'sort') ?? 'employeeName',
            self::stringOrNull($query, 'order') ?? 'asc',
            $params->page,
            $params->perPage,
            self::stringOrNull($query, 'display') ?? 'net',
        ));
    }

    #[OA\Get(
        path: '/payroll/debts/employees/{employeeId}',
        summary: 'Детализация задолженности сотрудника',
        description: 'Сводка, документы с задолженностью и история выплат по сотруднику.',
        tags: ['Payroll'],
        parameters: [
            new OA\Parameter(name: 'employeeId', in: 'path', required: true, schema: new OA\Schema(type: 'integer')),
            new OA\Parameter(name: 'from', in: 'query', required: false, schema: new OA\Schema(type: 'string', format: 'date')),
            new OA\Parameter(name: 'to', in: 'query', required: false, schema: new OA\Schema(type: 'string', format: 'date')),
            new OA\Parameter(name: 'currency', in: 'query', required: false, schema: new OA\Schema(type: 'string')),
            new OA\Parameter(name: 'status', in: 'query', required: false, schema: new OA\Schema(type: 'string', enum: ['has_debt', 'overdue', 'partially_paid'])),
            new OA\Parameter(name: 'display', in: 'query', required: false, schema: new OA\Schema(type: 'string', enum: ['gross', 'net'])),
        ],
        responses: [
            new OA\Response(response: 200, description: 'Детализация задолженности сотрудника'),
            new OA\Response(response: 401, description: 'Не авторизован', content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
            new OA\Response(response: 403, description: 'Доступ запрещён', content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
            new OA\Response(response: 404, description: 'Сотрудник не найден', content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
            new OA\Response(response: 422, description: 'Ошибки валидации', content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
        ],
    )]
    public function employeeDetail(#[RouteArgument] int $employeeId, ServerRequestInterface $request): ResponseInterface
    {
        $query = $request->getQueryParams();
        $result = $this->validator->validate($query, [
            'from' => [new Date(format: 'php:Y-m-d', skipOnEmpty: true)],
            'to' => [new Date(format: 'php:Y-m-d', skipOnEmpty: true)],
            'currency' => [new StringValue(skipOnEmpty: true)],
            'status' => [new In(['has_debt', 'overdue', 'partially_paid'], skipOnEmpty: true)],
            'display' => [new In(['gross', 'net'], skipOnEmpty: true)],
        ]);
        if (!$result->isValid()) {
            return $this->responseFactory->failValidation($result);
        }

        try {
            $detail = $this->service->employeeDetail(
                $employeeId,
                self::date($query['from'] ?? null),
                self::date($query['to'] ?? null),
                self::stringOrNull($query, 'currency'),
                self::stringOrNull($query, 'status'),
                self::stringOrNull($query, 'display') ?? 'net',
            );
        } catch (EmployeeNotFoundException $e) {
            return $this->responseFactory->notFound($e->getMessage());
        }

        return $this->responseFactory->success($detail);
    }

    private static function date(mixed $value): ?DateTimeImmutable
    {
        if (!is_string($value) || $value === '') {
            return null;
        }

        return new DateTimeImmutable($value, new DateTimeZone('UTC'));
    }

    /** @param array<string, mixed> $query */
    private static function stringOrNull(array $query, string $key): ?string
    {
        $value = $query[$key] ?? null;

        return is_string($value) && $value !== '' ? $value : null;
    }

}

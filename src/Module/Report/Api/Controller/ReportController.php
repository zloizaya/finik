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

namespace App\Module\Report\Api\Controller;

use App\Api\Shared\LegalEntityScope;
use App\Api\Shared\ResponseFactory;
use App\Module\Category\Domain\Exception\CategoryNotFoundException;
use App\Module\Report\Domain\Service\AnomalyDetectionServiceInterface;
use App\Module\Report\Domain\Service\CashFlowForecastServiceInterface;
use App\Module\Report\Domain\Service\CustomerAnalyticsServiceInterface;
use App\Module\Report\Domain\Service\OwnerDashboardServiceInterface;
use App\Module\Report\Domain\Service\ReportServiceInterface;
use App\Module\DocumentTemplate\Domain\Exception\DocumentTemplateResolutionException;
use App\Module\Pdf\Api\PdfTemplateErrorResponder;
use App\Module\Pdf\Api\PdfTemplateRequest;
use App\Module\Pdf\Application\Service\PdfGeneratorInterface;
use App\Module\Wallet\Domain\Exception\WalletNotFoundException;
use App\Shared\Api\Pagination\PaginationParams;
use DateTimeImmutable;

use function strtoupper;
use DateTimeZone;
use InvalidArgumentException;
use Psr\Http\Message\ResponseFactoryInterface;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Yiisoft\Http\Status;
use Yiisoft\Validator\Rule\Date\Date;
use Yiisoft\Validator\Rule\In;
use Yiisoft\Validator\Rule\Integer;
use Yiisoft\Validator\Rule\Regex;
use Yiisoft\Validator\Rule\Required;
use Yiisoft\Validator\ValidatorInterface;

use OpenApi\Attributes as OA;

final readonly class ReportController
{
    public function __construct(
        private ReportServiceInterface $reportService,
        private CashFlowForecastServiceInterface $forecastService,
        private AnomalyDetectionServiceInterface $anomalyService,
        private CustomerAnalyticsServiceInterface $customerAnalytics,
        private OwnerDashboardServiceInterface $ownerDashboard,
        private PdfGeneratorInterface $pdfGenerator,
        private ResponseFactory $responseFactory,
        private ResponseFactoryInterface $psrResponseFactory,
        private ValidatorInterface $validator,
        private PdfTemplateErrorResponder $pdfTemplateErrors,
    ) {
    }

    #[OA\Get(
        path: '/reports/income-statement',
        summary: 'Отчёт о прибылях и убытках',
        tags: ['Report'],
        parameters: [
            new OA\Parameter(name: 'from', in: 'query', required: true, schema: new OA\Schema(type: 'string', format: 'date', example: '2026-09-01')),
            new OA\Parameter(name: 'to', in: 'query', required: true, schema: new OA\Schema(type: 'string', format: 'date', example: '2026-09-30')),
            new OA\Parameter(name: 'projectId', in: 'query', required: false, schema: new OA\Schema(type: 'integer'), description: 'Фильтр по проекту: только операции проекта'),
            new OA\Parameter(name: 'legalEntityId', in: 'query', required: false, schema: new OA\Schema(type: 'integer'), description: 'Фильтр по юрлицу: без параметра restricted-пользователь видит только доступные юрлица'),
new OA\Parameter(name: 'departmentId', in: 'query', required: false, schema: new OA\Schema(type: 'integer', minimum: 1), description: 'Фильтр по подразделению'),
            new OA\Parameter(name: 'method', in: 'query', required: false, schema: new OA\Schema(type: 'string', enum: ['cash', 'accrual'], default: 'cash'), description: 'Метод начисления: cash (по умолчанию) — по датам операций; accrual — выручка/расход по счетам (issuedAt), оплаты по invoice_payments исключены.'),
        ],
        responses: [
            new OA\Response(
                response: 200,
                description: 'Доходы/расходы/прибыль, EBITDA и разбивка по категориям. Непересчитанные суммы исключены из итогов и перечислены в warnings',
                content: new OA\JsonContent(
                    properties: [
                        new OA\Property(
                            property: 'data',
                            type: 'object',
                            properties: [
                                new OA\Property(property: 'income', type: 'integer', example: 120000),
                                new OA\Property(property: 'expense', type: 'integer', example: 40000),
                                new OA\Property(property: 'profit', type: 'integer', example: 80000),
                                new OA\Property(property: 'ebitda', type: 'integer', example: 128000),
                                new OA\Property(property: 'ebitdaMarginPercent', type: 'integer', nullable: true, example: 106),
                                new OA\Property(property: 'amortization', type: 'integer', example: 42000),
                                new OA\Property(property: 'taxes', type: 'integer', example: 6000),
                                new OA\Property(
                                    property: 'methodology',
                                    type: 'object',
                                    properties: [
                                        new OA\Property(property: 'amortizationIncluded', type: 'boolean', example: true),
                                        new OA\Property(property: 'taxesIncluded', type: 'boolean', example: true),
                                        new OA\Property(property: 'taxesBasis', type: 'string', example: 'cash'),
                                        new OA\Property(property: 'interestsIncluded', type: 'boolean', example: false),
                                    ],
                                ),
                            ],
                        ),
                    ],
                ),
            ),
            new OA\Response(response: 422, description: 'Ошибка валидации', content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
            new OA\Response(response: 401, description: 'Требуется аутентификация', content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
            new OA\Response(response: 403, description: 'Доступ запрещён', content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
        ],
    )]
    public function incomeStatement(ServerRequestInterface $request): ResponseInterface
    {
        $data = $request->getQueryParams();

        $validated = $this->validatePeriod($data);

        if ($validated !== null) {
            return $validated;
        }

        $validated = $this->validateMethod($data);

        if ($validated !== null) {
            return $validated;
        }

        $validated = $this->validateDepartmentId($data);

        if ($validated !== null) {
            return $validated;
        }

        $report = $this->reportService->incomeStatement(
            $this->parseDate((string) $data['from']),
            $this->parseDate((string) $data['to']),
            $this->baseCurrency($data),
            $this->projectId($data),
            LegalEntityScope::effectiveList($request),
            $this->departmentId($data),
            $this->method($data, 'cash'),
        );

        return $this->responseFactory->success($report);
    }

    #[OA\Get(
        path: '/reports/cash-flow',
        summary: 'Отчёт о движении денежных средств',
        tags: ['Report'],
        parameters: [
            new OA\Parameter(name: 'from', in: 'query', required: true, schema: new OA\Schema(type: 'string', format: 'date', example: '2026-09-01')),
            new OA\Parameter(name: 'to', in: 'query', required: true, schema: new OA\Schema(type: 'string', format: 'date', example: '2026-09-30')),
            new OA\Parameter(name: 'projectId', in: 'query', required: false, schema: new OA\Schema(type: 'integer'), description: 'Фильтр по проекту: только операции проекта'),
            new OA\Parameter(name: 'legalEntityId', in: 'query', required: false, schema: new OA\Schema(type: 'integer'), description: 'Фильтр по юрлицу: без параметра restricted-пользователь видит только доступные юрлица'),
new OA\Parameter(name: 'departmentId', in: 'query', required: false, schema: new OA\Schema(type: 'integer', minimum: 1), description: 'Фильтр по подразделению'),
            new OA\Parameter(name: 'method', in: 'query', required: false, schema: new OA\Schema(type: 'string', enum: ['cash', 'accrual'], default: 'cash'), description: 'Принимается и валидируется, но на ДДС не влияет: движение денег всегда по факту операций'),
        ],
        responses: [
            new OA\Response(response: 200, description: 'Операционная деятельность, netChange. Непересчитанные суммы исключены и перечислены в warnings'),
            new OA\Response(response: 422, description: 'Ошибка валидации', content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
            new OA\Response(response: 401, description: 'Требуется аутентификация', content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
            new OA\Response(response: 403, description: 'Доступ запрещён', content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
        ],
    )]
    public function cashFlow(ServerRequestInterface $request): ResponseInterface
    {
        $data = $request->getQueryParams();

        $validated = $this->validatePeriod($data);

        if ($validated !== null) {
            return $validated;
        }

        $validated = $this->validateMethod($data);

        if ($validated !== null) {
            return $validated;
        }

        $validated = $this->validateDepartmentId($data);

        if ($validated !== null) {
            return $validated;
        }

        $report = $this->reportService->cashFlow(
            $this->parseDate((string) $data['from']),
            $this->parseDate((string) $data['to']),
            $this->baseCurrency($data),
            $this->projectId($data),
            LegalEntityScope::effectiveList($request),
            $this->departmentId($data),
            $this->method($data, 'cash'),
        );

        return $this->responseFactory->success($report);
    }

    #[OA\Get(
        path: '/reports/balance-sheet',
        summary: 'Балансовый отчёт на дату',
        tags: ['Report'],
        parameters: [
            new OA\Parameter(name: 'asOf', in: 'query', required: true, schema: new OA\Schema(type: 'string', format: 'date', example: '2026-09-30'), description: 'Дата (Y-m-d)'),
            new OA\Parameter(name: 'baseCurrency', in: 'query', required: false, schema: new OA\Schema(type: 'string', example: 'RUB'), description: 'Базовая валюта пересчёта (по умолчанию currency.default)'),
            new OA\Parameter(name: 'projectId', in: 'query', required: false, schema: new OA\Schema(type: 'integer'), description: 'Фильтр по проекту: только операции и ОС проекта'),
            new OA\Parameter(name: 'legalEntityId', in: 'query', required: false, schema: new OA\Schema(type: 'integer'), description: 'Фильтр по юрлицу: без параметра restricted-пользователь видит только доступные юрлица'),
new OA\Parameter(name: 'departmentId', in: 'query', required: false, schema: new OA\Schema(type: 'integer', minimum: 1), description: 'Фильтр по подразделению'),
            new OA\Parameter(name: 'method', in: 'query', required: false, schema: new OA\Schema(type: 'string', enum: ['cash', 'accrual'], default: 'cash'), description: 'Метод начисления: cash (по умолчанию) — обязательства не ведутся; accrual — ДЗ добавляется в активы, КЗ становится обязательствами'),
        ],
        responses: [
            new OA\Response(response: 200, description: 'Активы/пассивы и детализация по кошелькам. Непересчитанные суммы исключены и перечислены в warnings; при непустых warnings exchangeDifference = null'),
            new OA\Response(response: 422, description: 'Ошибка валидации', content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
            new OA\Response(response: 401, description: 'Требуется аутентификация', content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
            new OA\Response(response: 403, description: 'Доступ запрещён', content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
        ],
    )]
    public function balanceSheet(ServerRequestInterface $request): ResponseInterface
    {
        $data = $request->getQueryParams();

        $result = $this->validator->validate($data, [
            'asOf' => [new Required(), new Date(format: 'php:Y-m-d')],
            'baseCurrency' => [new Regex('/^[A-Za-z]{3}$/', skipOnEmpty: true)],
            'projectId' => [new Integer(min: 1, skipOnEmpty: true)],
            'legalEntityId' => [new Integer(min: 1, skipOnEmpty: true)],
            'departmentId' => [new Integer(min: 1, skipOnEmpty: true)],
            'method' => [new In(['cash', 'accrual'], skipOnEmpty: true)],
        ]);

        if (!$result->isValid()) {
            return $this->responseFactory->failValidation($result);
        }

        $report = $this->reportService->balanceSheet(
            $this->parseDate((string) $data['asOf']),
            $this->baseCurrency($data),
            $this->projectId($data),
            LegalEntityScope::effectiveList($request),
            $this->departmentId($data),
            $this->method($data, 'cash'),
        );

        return $this->responseFactory->success($report);
    }

    #[OA\Get(
        path: '/reports/trial-balance',
        summary: 'Оборотно-сальдовая ведомость',
        description: 'Остатки и обороты по категориям. Трансферы исключены, дивиденды отнесены к расходам.',
        tags: ['Reports'],
        security: [['bearerAuth' => []]],
        parameters: [
            new OA\Parameter(name: 'asOf', in: 'query', required: true, schema: new OA\Schema(type: 'string', format: 'date', example: '2026-11-06')),
            new OA\Parameter(name: 'from', in: 'query', schema: new OA\Schema(type: 'string', format: 'date')),
            new OA\Parameter(name: 'to', in: 'query', schema: new OA\Schema(type: 'string', format: 'date')),
            new OA\Parameter(name: 'baseCurrency', in: 'query', schema: new OA\Schema(type: 'string', example: 'RUB')),
            new OA\Parameter(name: 'projectId', in: 'query', schema: new OA\Schema(type: 'integer', minimum: 1)),
            new OA\Parameter(name: 'legalEntityId', in: 'query', schema: new OA\Schema(type: 'integer', minimum: 1)),
            new OA\Parameter(name: 'departmentId', in: 'query', schema: new OA\Schema(type: 'integer', minimum: 1)),
        ],
        responses: [
            new OA\Response(response: 200, description: 'ОСВ', content: new OA\JsonContent(ref: '#/components/schemas/SuccessResponse')),
            new OA\Response(response: 401, description: 'Требуется аутентификация', content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
            new OA\Response(response: 403, description: 'Доступ запрещён', content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
            new OA\Response(response: 422, description: 'Ошибка валидации', content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
        ],
    )]
    public function trialBalance(ServerRequestInterface $request): ResponseInterface
    {
        $data = $request->getQueryParams();
        $result = $this->validator->validate($data, [
            'asOf' => [new Required(), new Date(format: 'php:Y-m-d')],
            'from' => [new Date(format: 'php:Y-m-d', skipOnEmpty: true)],
            'to' => [new Date(format: 'php:Y-m-d', skipOnEmpty: true)],
            'baseCurrency' => [new Regex('/^[A-Za-z]{3}$/', skipOnEmpty: true)],
            'projectId' => [new Integer(min: 1, skipOnEmpty: true)],
            'legalEntityId' => [new Integer(min: 1, skipOnEmpty: true)],
            'departmentId' => [new Integer(min: 1, skipOnEmpty: true)],
        ]);
        if (!$result->isValid()) {
            return $this->responseFactory->failValidation($result);
        }

        $asOf = $this->parseDate((string) $data['asOf']);
        $fromParam = $data['from'] ?? null;
        $toParam = $data['to'] ?? null;
        $from = is_string($fromParam) && $fromParam !== '' ? $this->parseDate($fromParam) : null;
        $to = is_string($toParam) && $toParam !== '' ? $this->parseDate($toParam) : null;
        $effectiveFrom = $from ?? $asOf->modify('first day of this month')->setTime(0, 0);
        $effectiveTo = $to ?? $asOf;
        if ($effectiveFrom > $effectiveTo) {
            return $this->responseFactory->fail('From date must not be later than To date.', httpCode: Status::UNPROCESSABLE_ENTITY);
        }

        $report = $this->reportService->trialBalance(
            $asOf,
            $from,
            $to,
            $this->baseCurrency($data),
            $this->projectId($data),
            LegalEntityScope::effectiveList($request),
            isset($data['departmentId']) ? (int) $data['departmentId'] : null,
        );

        return $this->responseFactory->success($report);
    }

    #[OA\Get(
        path: '/reports/account-card',
        summary: 'Карточка счёта категории',
        description: 'Операции категории за период с нарастающим остатком. Трансферы исключены.',
        tags: ['Reports'],
        security: [['bearerAuth' => []]],
        parameters: [
            new OA\Parameter(name: 'categoryId', in: 'query', required: true, schema: new OA\Schema(type: 'integer', minimum: 1)),
            new OA\Parameter(name: 'from', in: 'query', required: true, schema: new OA\Schema(type: 'string', format: 'date')),
            new OA\Parameter(name: 'to', in: 'query', required: true, schema: new OA\Schema(type: 'string', format: 'date')),
            new OA\Parameter(name: 'baseCurrency', in: 'query', schema: new OA\Schema(type: 'string', example: 'RUB')),
            new OA\Parameter(name: 'legalEntityId', in: 'query', schema: new OA\Schema(type: 'integer', minimum: 1)),
            new OA\Parameter(name: 'departmentId', in: 'query', schema: new OA\Schema(type: 'integer', minimum: 1)),
        ],
        responses: [
            new OA\Response(response: 200, description: 'Карточка счёта', content: new OA\JsonContent(ref: '#/components/schemas/SuccessResponse')),
            new OA\Response(response: 401, description: 'Требуется аутентификация', content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
            new OA\Response(response: 403, description: 'Доступ запрещён', content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
            new OA\Response(response: 404, description: 'Категория не найдена', content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
            new OA\Response(response: 422, description: 'Ошибка валидации', content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
        ],
    )]
    public function accountCard(ServerRequestInterface $request): ResponseInterface
    {
        $data = $request->getQueryParams();
        $result = $this->validator->validate($data, [
            'categoryId' => [new Required(), new Integer(min: 1)],
        ]);
        if (!$result->isValid()) {
            return $this->responseFactory->failValidation($result);
        }
        $periodError = $this->validatePeriod($data);
        if ($periodError !== null) {
            return $periodError;
        }

        try {
            $report = $this->reportService->accountCard(
                (int) $data['categoryId'],
                $this->parseDate((string) $data['from']),
                $this->parseDate((string) $data['to']),
                $this->baseCurrency($data),
                LegalEntityScope::effectiveList($request),
                isset($data['departmentId']) ? (int) $data['departmentId'] : null,
            );
        } catch (CategoryNotFoundException) {
            return $this->responseFactory->notFound('Category not found.');
        }

        return $this->responseFactory->success($report);
    }

    #[OA\Get(
        path: '/reports/receivables',
        summary: 'Дебиторка: задолженность контрагентов на дату',
        tags: ['Report'],
        parameters: [
            new OA\Parameter(name: 'asOf', in: 'query', required: true, schema: new OA\Schema(type: 'string', format: 'date', example: '2026-09-30')),
            new OA\Parameter(name: 'baseCurrency', in: 'query', required: false, schema: new OA\Schema(type: 'string', example: 'RUB'), description: 'Базовая валюта пересчёта (по умолчанию currency.default)'),
            new OA\Parameter(name: 'projectId', in: 'query', required: false, schema: new OA\Schema(type: 'integer'), description: 'Фильтр по проекту: только счета проекта'),
            new OA\Parameter(name: 'legalEntityId', in: 'query', required: false, schema: new OA\Schema(type: 'integer'), description: 'Фильтр по юрлицу: без параметра restricted-пользователь видит только доступные юрлица'),
new OA\Parameter(name: 'departmentId', in: 'query', required: false, schema: new OA\Schema(type: 'integer', minimum: 1), description: 'Фильтр по подразделению'),
            new OA\Parameter(name: 'method', in: 'query', required: false, schema: new OA\Schema(type: 'string', enum: ['cash', 'accrual'], default: 'cash'), description: 'Принимается и валидируется, но на расчёт не влияет: отчёт и так описывает счета'),
        ],
        responses: [
            new OA\Response(response: 200, description: 'Итоговая сумма и разбивка по контрагентам. Непересчитанные суммы исключены и перечислены в warnings'),
            new OA\Response(response: 422, description: 'Ошибка валидации', content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
            new OA\Response(response: 401, description: 'Требуется аутентификация', content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
            new OA\Response(response: 403, description: 'Доступ запрещён', content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
        ],
    )]
    public function receivables(ServerRequestInterface $request): ResponseInterface
    {
        $asOf = $this->requireAsOf($request);

        if ($asOf instanceof ResponseInterface) {
            return $asOf;
        }

        $data = $request->getQueryParams();
        $validated = $this->validateMethod($data);

        if ($validated !== null) {
            return $validated;
        }

        $validated = $this->validateDepartmentId($data);

        if ($validated !== null) {
            return $validated;
        }

        $report = $this->reportService->receivables(
            $asOf,
            $this->baseCurrency($data),
            $this->projectId($data),
            LegalEntityScope::effectiveList($request),
            $this->departmentId($data),
            $this->method($data, 'cash'),
        );

        return $this->responseFactory->success($report);
    }

    #[OA\Get(
        path: '/reports/payables',
        summary: 'Кредиторка: задолженность компании на дату',
        tags: ['Report'],
        parameters: [
            new OA\Parameter(name: 'asOf', in: 'query', required: true, schema: new OA\Schema(type: 'string', format: 'date', example: '2026-09-30')),
            new OA\Parameter(name: 'baseCurrency', in: 'query', required: false, schema: new OA\Schema(type: 'string', example: 'RUB'), description: 'Базовая валюта пересчёта (по умолчанию currency.default)'),
            new OA\Parameter(name: 'projectId', in: 'query', required: false, schema: new OA\Schema(type: 'integer'), description: 'Фильтр по проекту: только счета проекта'),
            new OA\Parameter(name: 'legalEntityId', in: 'query', required: false, schema: new OA\Schema(type: 'integer'), description: 'Фильтр по юрлицу: без параметра restricted-пользователь видит только доступные юрлица'),
new OA\Parameter(name: 'departmentId', in: 'query', required: false, schema: new OA\Schema(type: 'integer', minimum: 1), description: 'Фильтр по подразделению'),
            new OA\Parameter(name: 'method', in: 'query', required: false, schema: new OA\Schema(type: 'string', enum: ['cash', 'accrual'], default: 'cash'), description: 'Принимается и валидируется, но на расчёт не влияет: отчёт и так описывает счета'),
        ],
        responses: [
            new OA\Response(response: 200, description: 'Итоговая сумма и разбивка по контрагентам. Непересчитанные суммы исключены и перечислены в warnings'),
            new OA\Response(response: 422, description: 'Ошибка валидации', content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
            new OA\Response(response: 401, description: 'Требуется аутентификация', content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
            new OA\Response(response: 403, description: 'Доступ запрещён', content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
        ],
    )]
    public function payables(ServerRequestInterface $request): ResponseInterface
    {
        $asOf = $this->requireAsOf($request);

        if ($asOf instanceof ResponseInterface) {
            return $asOf;
        }

        $data = $request->getQueryParams();
        $validated = $this->validateMethod($data);

        if ($validated !== null) {
            return $validated;
        }

        $validated = $this->validateDepartmentId($data);

        if ($validated !== null) {
            return $validated;
        }

        $report = $this->reportService->payables(
            $asOf,
            $this->baseCurrency($data),
            $this->projectId($data),
            LegalEntityScope::effectiveList($request),
            $this->departmentId($data),
            $this->method($data, 'cash'),
        );

        return $this->responseFactory->success($report);
    }

    #[OA\Get(
        path: '/reports/aging',
        summary: 'Разбивка задолженности по срокам просрочки',
        tags: ['Report'],
        parameters: [
            new OA\Parameter(name: 'asOf', in: 'query', required: true, schema: new OA\Schema(type: 'string', format: 'date', example: '2026-09-30')),
            new OA\Parameter(name: 'baseCurrency', in: 'query', required: false, schema: new OA\Schema(type: 'string', example: 'RUB'), description: 'Базовая валюта пересчёта (по умолчанию currency.default)'),
            new OA\Parameter(name: 'kind', in: 'query', required: true, schema: new OA\Schema(type: 'string', enum: ['receivable', 'payable'])),
            new OA\Parameter(name: 'projectId', in: 'query', required: false, schema: new OA\Schema(type: 'integer'), description: 'Фильтр по проекту: только счета проекта'),
            new OA\Parameter(name: 'legalEntityId', in: 'query', required: false, schema: new OA\Schema(type: 'integer'), description: 'Фильтр по юрлицу: без параметра restricted-пользователь видит только доступные юрлица'),
new OA\Parameter(name: 'departmentId', in: 'query', required: false, schema: new OA\Schema(type: 'integer', minimum: 1), description: 'Фильтр по подразделению'),
            new OA\Parameter(name: 'method', in: 'query', required: false, schema: new OA\Schema(type: 'string', enum: ['cash', 'accrual'], default: 'cash'), description: 'Принимается и валидируется, но на расчёт не влияет: отчёт и так описывает счета'),
        ],
        responses: [
            new OA\Response(response: 200, description: 'Суммы по бакетам d0_30/d31_60/d61_90/d90plus. Непересчитанные суммы исключены и перечислены в warnings'),
            new OA\Response(response: 422, description: 'Ошибка валидации', content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
            new OA\Response(response: 401, description: 'Требуется аутентификация', content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
            new OA\Response(response: 403, description: 'Доступ запрещён', content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
        ],
    )]
    public function aging(ServerRequestInterface $request): ResponseInterface
    {
        $data = $request->getQueryParams();

        $result = $this->validator->validate($data, [
            'asOf' => [new Required(), new Date(format: 'php:Y-m-d')],
            'kind' => [new Required(), new In(['receivable', 'payable'])],
            'baseCurrency' => [new Regex('/^[A-Za-z]{3}$/', skipOnEmpty: true)],
            'projectId' => [new Integer(min: 1, skipOnEmpty: true)],
            'legalEntityId' => [new Integer(min: 1, skipOnEmpty: true)],
            'departmentId' => [new Integer(min: 1, skipOnEmpty: true)],
            'method' => [new In(['cash', 'accrual'], skipOnEmpty: true)],
        ]);

        if (!$result->isValid()) {
            return $this->responseFactory->failValidation($result);
        }

        $report = $this->reportService->agingReport(
            $this->parseDate((string) $data['asOf']),
            (string) $data['kind'],
            $this->baseCurrency($data),
            $this->projectId($data),
            LegalEntityScope::effectiveList($request),
            $this->departmentId($data),
            $this->method($data, 'cash'),
        );

        return $this->responseFactory->success($report);
    }

    #[OA\Get(
        path: '/reports/vat',
        summary: 'Книга продаж/покупок по НДС (счета-фактуры + сверка по операциям)',
        tags: ['Report'],
        parameters: [
            new OA\Parameter(name: 'from', in: 'query', required: true, schema: new OA\Schema(type: 'string', format: 'date', example: '2026-09-01')),
            new OA\Parameter(name: 'to', in: 'query', required: true, schema: new OA\Schema(type: 'string', format: 'date', example: '2026-09-30')),
            new OA\Parameter(name: 'legalEntityId', in: 'query', required: false, schema: new OA\Schema(type: 'integer'), description: 'Фильтр по юрлицу: без параметра restricted-пользователь видит только доступные юрлица'),
new OA\Parameter(name: 'departmentId', in: 'query', required: false, schema: new OA\Schema(type: 'integer', minimum: 1), description: 'Фильтр по подразделению'),
            new OA\Parameter(name: 'method', in: 'query', required: false, schema: new OA\Schema(type: 'string', enum: ['cash', 'accrual'], default: 'accrual'), description: 'Базис книги: accrual (по умолчанию) — по счетам-фактурам (issuedAt); cash — по операциям с НДС (даты операций).'),
        ],
        responses: [
            new OA\Response(response: 200, description: 'Итоги по продажам/покупкам, разбивка по ставкам и контрагентам, сверка по операциям. Непересчитанные суммы исключены и перечислены в warnings'),
            new OA\Response(response: 422, description: 'Ошибка валидации', content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
            new OA\Response(response: 401, description: 'Требуется аутентификация', content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
            new OA\Response(response: 403, description: 'Доступ запрещён', content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
        ],
    )]
    public function vat(ServerRequestInterface $request): ResponseInterface
    {
        $data = $request->getQueryParams();

        $validated = $this->validatePeriod($data);

        if ($validated !== null) {
            return $validated;
        }

        $validated = $this->validateMethod($data);

        if ($validated !== null) {
            return $validated;
        }

        $validated = $this->validateDepartmentId($data);

        if ($validated !== null) {
            return $validated;
        }

        $report = $this->reportService->vatReport(
            $this->parseDate((string) $data['from']),
            $this->parseDate((string) $data['to']),
            LegalEntityScope::effectiveList($request),
            $this->departmentId($data),
            $this->method($data, 'accrual'),
        );

        return $this->responseFactory->success($report);
    }

    #[OA\Get(
        path: '/reports/payroll',
        summary: 'Отчёт по ФОТ: начислено (гросс), НДФЛ, взносы, ИТОГО и к выплате',
        description: 'Учитываются начисления, период которых пересекается с [from, to] (статус cancelled исключается). '
            . 'Суммы пересчитываются в базовую валюту по курсу на дату окончания периода начисления. '
            . 'gross — начислено до НДФЛ, net — сумма после НДФЛ до удержаний, deduction — удержания после НДФЛ, payable — к выплате, '
            . 'total = net + НДФЛ + взносы (ИТОГО), totalCost = gross + взносы (полная стоимость ФОТ).',
        tags: ['Report'],
        parameters: [
            new OA\Parameter(name: 'from', in: 'query', required: true, schema: new OA\Schema(type: 'string', format: 'date', example: '2026-09-01')),
            new OA\Parameter(name: 'to', in: 'query', required: true, schema: new OA\Schema(type: 'string', format: 'date', example: '2026-09-30')),
            new OA\Parameter(name: 'baseCurrency', in: 'query', required: false, schema: new OA\Schema(type: 'string', example: 'RUB'), description: 'Базовая валюта пересчёта (по умолчанию currency.default)'),
            new OA\Parameter(name: 'legalEntityId', in: 'query', required: false, schema: new OA\Schema(type: 'integer'), description: 'Фильтр по юрлицу: без параметра restricted-пользователь видит только доступные юрлица'),
new OA\Parameter(name: 'departmentId', in: 'query', required: false, schema: new OA\Schema(type: 'integer', minimum: 1), description: 'Фильтр по подразделению'),
        ],
        responses: [
            new OA\Response(response: 200, description: 'Итоги по ФОТ и разбивка по сотрудникам. Непересчитанные суммы исключены и перечислены в warnings'),
            new OA\Response(response: 422, description: 'Ошибка валидации', content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
            new OA\Response(response: 401, description: 'Требуется аутентификация', content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
            new OA\Response(response: 403, description: 'Доступ запрещён', content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
        ],
    )]
    public function payroll(ServerRequestInterface $request): ResponseInterface
    {
        $data = $request->getQueryParams();

        $validated = $this->validatePeriod($data);

        if ($validated !== null) {
            return $validated;
        }

        $validated = $this->validateDepartmentId($data);

        if ($validated !== null) {
            return $validated;
        }

        $report = $this->reportService->payrollReport(
            $this->parseDate((string) $data['from']),
            $this->parseDate((string) $data['to']),
            $this->baseCurrency($data),
            LegalEntityScope::effectiveList($request),
            $this->departmentId($data),
        );

        return $this->responseFactory->success($report);
    }

    #[OA\Get(
        path: '/reports/cash-flow-forecast',
        summary: 'Прогноз кассовых разрывов',
        tags: ['Report'],
        parameters: [
            new OA\Parameter(name: 'from', in: 'query', schema: new OA\Schema(type: 'string', format: 'date', example: '2026-10-10'), description: 'Начало окна (Y-m-d), по умолчанию сегодня; не ранее сегодня'),
            new OA\Parameter(name: 'to', in: 'query', schema: new OA\Schema(type: 'string', format: 'date', example: '2026-11-09'), description: 'Конец окна (Y-m-d); при заданном перекрывает horizon'),
            new OA\Parameter(name: 'walletId', in: 'query', schema: new OA\Schema(type: 'integer'), description: 'Прогноз по одному кошельку (без параметра — суммарно по всем)'),
            new OA\Parameter(name: 'horizon', in: 'query', schema: new OA\Schema(type: 'integer', minimum: 1, maximum: 90), description: 'Горизонт в днях, по умолчанию 30 (игнорируется при заданном to)'),
            new OA\Parameter(name: 'baseCurrency', in: 'query', schema: new OA\Schema(type: 'string', example: 'RUB'), description: 'Базовая валюта пересчёта (по умолчанию currency.default)'),
            new OA\Parameter(name: 'legalEntityId', in: 'query', schema: new OA\Schema(type: 'integer'), description: 'Фильтр по юрлицу: без параметра restricted-пользователь видит только доступные юрлица'),
        ],
        responses: [
            new OA\Response(response: 200, description: 'Прогноз в базовой валюте: days (opening/inflow/outflow/closing/riskLevel), firstNegativeDate, minBalance, culprits (событие-виновник разрыва), warnings (непересчитанные суммы без курса)'),
            new OA\Response(response: 422, description: 'Ошибка валидации или неверный период/горизонт', content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
            new OA\Response(response: 404, description: 'Кошелёк не найден', content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
            new OA\Response(response: 401, description: 'Требуется аутентификация', content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
            new OA\Response(response: 403, description: 'Доступ запрещён', content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
        ],
    )]
    public function cashFlowForecast(ServerRequestInterface $request): ResponseInterface
    {
        $data = $request->getQueryParams();

        $result = $this->validator->validate($data, [
            'from' => [new Date(format: 'php:Y-m-d', skipOnEmpty: true)],
            'to' => [new Date(format: 'php:Y-m-d', skipOnEmpty: true)],
            'walletId' => [new Integer(min: 1, skipOnEmpty: true)],
            'horizon' => [new Integer(min: 1, max: 90, skipOnEmpty: true)],
            'baseCurrency' => [new Regex('/^[A-Za-z]{3}$/', skipOnEmpty: true)],
            'legalEntityId' => [new Integer(min: 1, skipOnEmpty: true)],
        ]);

        if (!$result->isValid()) {
            return $this->responseFactory->failValidation($result);
        }

        try {
            // Пустые query-параметры (Postman шлёт `walletId=`) не должны
            // превращаться в id=0/horizon=0 — это уже 404/422.
            $fromValue = (string) ($data['from'] ?? '');
            $toValue = (string) ($data['to'] ?? '');
            $walletValue = (string) ($data['walletId'] ?? '');
            $horizonValue = (string) ($data['horizon'] ?? '');

            $forecast = $this->forecastService->forecast(
                $fromValue !== ''
                    ? $this->parseDate($fromValue)
                    : new DateTimeImmutable('today', new DateTimeZone('UTC')),
                $toValue !== '' ? $this->parseDate($toValue) : null,
                $walletValue !== '' ? (int) $walletValue : null,
                $horizonValue !== '' ? (int) $horizonValue : null,
                LegalEntityScope::effectiveList($request),
                $this->baseCurrency($data),
            );
        } catch (WalletNotFoundException) {
            return $this->responseFactory->notFound('Wallet not found.');
        } catch (InvalidArgumentException $exception) {
            return $this->responseFactory->fail(
                $exception->getMessage(),
                httpCode: Status::UNPROCESSABLE_ENTITY,
            );
        }

        return $this->responseFactory->success($forecast->toArray());
    }

    #[OA\Get(
        path: '/reports/anomalies',
        summary: 'Детектор аномалий расходов',
        description: 'Объяснимая статистика: |amount − mean| > k·σ по категории/контрагенту за 90 дней до окна, либо всплеск частоты (count > mean_count + k·σ_count). Каждая аномалия сопровождается объяснением (mean, stddev, deviation, sampleSize, reason).',
        tags: ['Report'],
        parameters: [
            new OA\Parameter(name: 'from', in: 'query', schema: new OA\Schema(type: 'string', format: 'date', example: '2026-09-10'), description: 'Начало проверяемого окна (Y-m-d), по умолчанию сегодня − 30 дней'),
            new OA\Parameter(name: 'to', in: 'query', schema: new OA\Schema(type: 'string', format: 'date', example: '2026-10-10'), description: 'Конец окна (Y-m-d), по умолчанию сегодня; from > to или окно > 365 дней → 422'),
            new OA\Parameter(name: 'k', in: 'query', schema: new OA\Schema(type: 'integer', minimum: 1, maximum: 10, default: 3), description: 'Множитель порога k·σ (по умолчанию 3)'),
            new OA\Parameter(name: 'categoryId', in: 'query', schema: new OA\Schema(type: 'integer'), description: 'Фильтр населения выборки по категории'),
            new OA\Parameter(name: 'counterpartyId', in: 'query', schema: new OA\Schema(type: 'integer'), description: 'Фильтр населения выборки по контрагенту'),
            new OA\Parameter(name: 'legalEntityId', in: 'query', schema: new OA\Schema(type: 'integer'), description: 'Фильтр по юрлицу: без параметра restricted-пользователь видит только доступные юрлица'),
        ],
        responses: [
            new OA\Response(response: 200, description: 'Отчёт: items (аномальные суммы с объяснением), frequency (всплески частоты), summary, baseline (окно статистики)'),
            new OA\Response(response: 422, description: 'Ошибка валидации или неверный период', content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
            new OA\Response(response: 401, description: 'Требуется аутентификация', content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
            new OA\Response(response: 403, description: 'Доступ запрещён', content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
        ],
    )]
    public function anomalies(ServerRequestInterface $request): ResponseInterface
    {
        $data = $request->getQueryParams();

        $result = $this->validator->validate($data, [
            'from' => [new Date(format: 'php:Y-m-d', skipOnEmpty: true)],
            'to' => [new Date(format: 'php:Y-m-d', skipOnEmpty: true)],
            'k' => [new Integer(min: 1, max: 10, skipOnEmpty: true)],
            'categoryId' => [new Integer(min: 1, skipOnEmpty: true)],
            'counterpartyId' => [new Integer(min: 1, skipOnEmpty: true)],
            'legalEntityId' => [new Integer(min: 1, skipOnEmpty: true)],
        ]);

        if (!$result->isValid()) {
            return $this->responseFactory->failValidation($result);
        }

        try {
            // Пустые query-параметры (Postman шлёт `k=`) не должны
            // превращаться в k=0/фильтр id=0 — это уже 422/пустой отчёт.
            $fromValue = (string) ($data['from'] ?? '');
            $toValue = (string) ($data['to'] ?? '');
            $kValue = (string) ($data['k'] ?? '');
            $categoryValue = (string) ($data['categoryId'] ?? '');
            $counterpartyValue = (string) ($data['counterpartyId'] ?? '');

            $to = $toValue !== ''
                ? $this->parseDate($toValue)
                : new DateTimeImmutable('today', new DateTimeZone('UTC'));
            $from = $fromValue !== ''
                ? $this->parseDate($fromValue)
                : $to->modify('-' . AnomalyDetectionServiceInterface::DEFAULT_PERIOD_DAYS . ' days');

            $report = $this->anomalyService->detect(
                $from,
                $to,
                $kValue !== '' ? (int) $kValue : AnomalyDetectionServiceInterface::DEFAULT_K,
                $categoryValue !== '' ? (int) $categoryValue : null,
                $counterpartyValue !== '' ? (int) $counterpartyValue : null,
                LegalEntityScope::effectiveList($request),
            );
        } catch (InvalidArgumentException $exception) {
            return $this->responseFactory->fail(
                $exception->getMessage(),
                httpCode: Status::UNPROCESSABLE_ENTITY,
            );
        }

        return $this->responseFactory->success($report->toArray());
    }

    #[OA\Get(
        path: '/reports/customer-profitability',
        summary: 'Рентабельность клиентов',
        tags: ['Report'],
        parameters: [
            new OA\Parameter(name: 'from', in: 'query', required: true, schema: new OA\Schema(type: 'string', format: 'date', example: '2026-09-01')),
            new OA\Parameter(name: 'to', in: 'query', required: true, schema: new OA\Schema(type: 'string', format: 'date', example: '2026-09-30')),
            new OA\Parameter(name: 'baseCurrency', in: 'query', required: false, schema: new OA\Schema(type: 'string', maxLength: 3), description: 'Базовая валюта отчёта (по умолчанию настройка currency.default)'),
            new OA\Parameter(name: 'projectId', in: 'query', required: false, schema: new OA\Schema(type: 'integer'), description: 'Фильтр по проекту: только операции проекта'),
            new OA\Parameter(name: 'legalEntityId', in: 'query', required: false, schema: new OA\Schema(type: 'integer'), description: 'Фильтр по юрлицу: без параметра restricted-пользователь видит только доступные юрлица'),
            new OA\Parameter(name: 'counterpartyId', in: 'query', required: false, schema: new OA\Schema(type: 'integer'), description: 'Ограничение одним контрагентом (мини-виджет в карточке)'),
            new OA\Parameter(name: 'sort', in: 'query', required: false, schema: new OA\Schema(type: 'string', enum: ['margin', 'income', 'ltv'], default: 'margin'), description: 'Сортировка: margin (по возрастанию маржи, по умолчанию), income (по убыванию дохода); ltv в этом отчёте отображается как margin'),
            new OA\Parameter(name: 'page', in: 'query', required: false, schema: new OA\Schema(type: 'integer', default: 1)),
            new OA\Parameter(name: 'perPage', in: 'query', required: false, schema: new OA\Schema(type: 'integer', default: 50, maximum: 200)),
        ],
        responses: [
            new OA\Response(response: 200, description: 'Итоги + строки по контрагентам (постранично: byCounterparty + total/page/perPage/pages). Непересчитанные суммы перечислены в warnings и в построчном warning'),
            new OA\Response(response: 422, description: 'Ошибка валидации', content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
            new OA\Response(response: 401, description: 'Требуется аутентификация', content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
            new OA\Response(response: 403, description: 'Доступ запрещён', content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
        ],
    )]
    public function customerProfitability(ServerRequestInterface $request): ResponseInterface
    {
        $data = $request->getQueryParams();

        $validated = $this->validatePeriod($data);

        if ($validated !== null) {
            return $validated;
        }

        $result = $this->validator->validate($data, [
            'sort' => [new In(['margin', 'income', 'ltv'], skipOnEmpty: true)],
            'counterpartyId' => [new Integer(min: 1, skipOnEmpty: true)],
            ...PaginationParams::rules(),
        ]);

        if (!$result->isValid()) {
            return $this->responseFactory->failValidation($result);
        }

        $counterpartyValue = (string) ($data['counterpartyId'] ?? '');
        $sortValue = (string) ($data['sort'] ?? '');
        $pagination = PaginationParams::fromQuery($data);

        $report = $this->customerAnalytics->profitability(
            $this->parseDate((string) $data['from']),
            $this->parseDate((string) $data['to']),
            $this->baseCurrency($data),
            $this->projectId($data),
            LegalEntityScope::effectiveList($request),
            $counterpartyValue !== '' ? (int) $counterpartyValue : null,
            $sortValue !== '' ? $sortValue : 'margin',
        );

        // Постраничный срез делает контроллер: итоги (totals) считаются по
        // ВСЕМ контрагентам, страница отрезается после расчёта.
        $payload = $report->toArray();
        /** @var list<array<string, mixed>> $allRows */
        $allRows = $payload['byCounterparty'];
        $total = count($allRows);
        $payload['byCounterparty'] = array_slice($allRows, $pagination->offset(), $pagination->perPage);
        $payload['total'] = $total;
        $payload['page'] = $pagination->page;
        $payload['perPage'] = $pagination->perPage;
        $payload['pages'] = $total > 0 ? (int) ceil($total / $pagination->perPage) : 0;

        return $this->responseFactory->success($payload);
    }

    #[OA\Get(
        path: '/reports/customer-cohorts',
        summary: 'Когортный анализ клиентов (Retention/LTV)',
        tags: ['Report'],
        parameters: [
            new OA\Parameter(name: 'months', in: 'query', required: false, schema: new OA\Schema(type: 'integer', default: 12, minimum: 1, maximum: 36), description: 'Окно в месяцах до текущего включительно'),
            new OA\Parameter(name: 'baseCurrency', in: 'query', required: false, schema: new OA\Schema(type: 'string', maxLength: 3), description: 'Базовая валюта отчёта (по умолчанию настройка currency.default)'),
            new OA\Parameter(name: 'legalEntityId', in: 'query', required: false, schema: new OA\Schema(type: 'integer'), description: 'Фильтр по юрлицу: без параметра restricted-пользователь видит только доступные юрлица'),
        ],
        responses: [
            new OA\Response(response: 200, description: 'Матрица когорт: строки на пары «когорта × месяц» (месяцы окна + ячейки cohorts). Непересчитанные суммы перечислены в warnings'),
            new OA\Response(response: 422, description: 'Ошибка валидации', content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
            new OA\Response(response: 401, description: 'Требуется аутентификация', content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
            new OA\Response(response: 403, description: 'Доступ запрещён', content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
        ],
    )]
    public function customerCohorts(ServerRequestInterface $request): ResponseInterface
    {
        $data = $request->getQueryParams();

        $result = $this->validator->validate($data, [
            'months' => [new Integer(min: 1, max: CustomerAnalyticsServiceInterface::MAX_MONTHS, skipOnEmpty: true)],
            'baseCurrency' => [new Regex('/^[A-Za-z]{3}$/', skipOnEmpty: true)],
            'legalEntityId' => [new Integer(min: 1, skipOnEmpty: true)],
        ]);

        if (!$result->isValid()) {
            return $this->responseFactory->failValidation($result);
        }

        // Пустые query-значения (Postman шлёт `months=`) не должны давать 0.
        $monthsValue = (string) ($data['months'] ?? '');

        $report = $this->customerAnalytics->cohorts(
            $monthsValue !== '' ? (int) $monthsValue : CustomerAnalyticsServiceInterface::DEFAULT_MONTHS,
            $this->baseCurrency($data),
            LegalEntityScope::effectiveList($request),
        );

        return $this->responseFactory->success($report->toArray());
    }

    #[OA\Get(
        path: '/reports/owner-dashboard',
        summary: 'Дашборд собственника: сколько я могу вывести',
        description: 'Свободный кэш (остатки − резервы под обязательства в горизонте 30 дней), чистая прибыль '
            . '(3 месяца и YTD), дивидендный потенциал и запас прочности в месяцах. Методология закреплена в '
            . 'поле methodology (free_cash_reserves).',
        tags: ['Report'],
        parameters: [
            new OA\Parameter(name: 'asOf', in: 'query', required: false, schema: new OA\Schema(type: 'string', format: 'date'), description: 'Дата среза (Y-m-d), по умолчанию сегодня (UTC)'),
            new OA\Parameter(name: 'baseCurrency', in: 'query', required: false, schema: new OA\Schema(type: 'string', example: 'RUB'), description: 'Базовая валюта пересчёта (по умолчанию currency.default)'),
            new OA\Parameter(name: 'legalEntityId', in: 'query', required: false, schema: new OA\Schema(type: 'integer'), description: 'Фильтр по юрлицу: без параметра restricted-пользователь видит только доступные юрлица'),
        ],
        responses: [
            new OA\Response(response: 200, description: 'cash (total/byWallet/reserved), freeCash, profit, dividends, safetyMonths, warnings, methodology'),
            new OA\Response(response: 422, description: 'Ошибка валидации', content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
            new OA\Response(response: 401, description: 'Требуется аутентификация', content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
            new OA\Response(response: 403, description: 'Доступ запрещён', content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
        ],
    )]
    public function ownerDashboard(ServerRequestInterface $request): ResponseInterface
    {
        $data = $request->getQueryParams();

        $result = $this->validator->validate($data, [
            'asOf' => [new Date(format: 'php:Y-m-d', skipOnEmpty: true)],
            'baseCurrency' => [new Regex('/^[A-Za-z]{3}$/', skipOnEmpty: true)],
            'legalEntityId' => [new Integer(min: 1, skipOnEmpty: true)],
        ]);

        if (!$result->isValid()) {
            return $this->responseFactory->failValidation($result);
        }

        // Пустая строка (Postman шлёт `asOf=`) — это «сегодня», не 422.
        $asOfValue = (string) ($data['asOf'] ?? '');
        $asOf = $asOfValue !== ''
            ? $this->parseDate($asOfValue)
            : new DateTimeImmutable('today', new DateTimeZone('UTC'));

        $dashboard = $this->ownerDashboard->dashboard(
            $asOf,
            $this->baseCurrency($data),
            LegalEntityScope::effectiveList($request),
        );

        return $this->responseFactory->success($dashboard);
    }

    #[OA\Get(
        path: '/reports/dividend-decision/pdf',
        summary: 'Решение о дивидендах в PDF',
        description: 'Печатная форма по данным дашборда собственника. Если для вида «Решение о дивидендах» '
            . 'загружен активный шаблон документа — печатается он, иначе встроенная форма.',
        tags: ['Report'],
        parameters: [
            new OA\Parameter(name: 'asOf', in: 'query', required: false, schema: new OA\Schema(type: 'string', format: 'date'), description: 'Дата среза (Y-m-d), по умолчанию сегодня (UTC)'),
            new OA\Parameter(name: 'baseCurrency', in: 'query', required: false, schema: new OA\Schema(type: 'string', example: 'RUB'), description: 'Базовая валюта пересчёта (по умолчанию currency.default)'),
            new OA\Parameter(name: 'legalEntityId', in: 'query', required: false, schema: new OA\Schema(type: 'integer'), description: 'Фильтр по юрлицу'),
        ],
        responses: [
            new OA\Response(response: 200, description: 'PDF-документ', content: new OA\MediaType(mediaType: 'application/pdf')),
            new OA\Response(response: 422, description: 'Ошибка валидации', content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
            new OA\Response(response: 401, description: 'Требуется аутентификация', content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
            new OA\Response(response: 403, description: 'Доступ запрещён', content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
        ],
    )]
    public function dividendDecisionPdf(ServerRequestInterface $request): ResponseInterface
    {
        $data = $request->getQueryParams();

        $result = $this->validator->validate($data, [
            'asOf' => [new Date(format: 'php:Y-m-d', skipOnEmpty: true)],
            'baseCurrency' => [new Regex('/^[A-Za-z]{3}$/', skipOnEmpty: true)],
            'legalEntityId' => [new Integer(min: 1, skipOnEmpty: true)],
        ]);

        if (!$result->isValid()) {
            return $this->responseFactory->failValidation($result);
        }

        $asOfValue = (string) ($data['asOf'] ?? '');
        $asOf = $asOfValue !== ''
            ? $this->parseDate($asOfValue)
            : new DateTimeImmutable('today', new DateTimeZone('UTC'));

        $dashboard = $this->ownerDashboard->dashboard(
            $asOf,
            $this->baseCurrency($data),
            LegalEntityScope::effectiveList($request),
        );

        $response = $this->psrResponseFactory->createResponse(Status::OK);
        try {
            $contents = $this->pdfGenerator->dividendDecision(
                $dashboard,
                PdfTemplateRequest::templateId($request),
            );
        } catch (DocumentTemplateResolutionException $exception) {
            return $this->pdfTemplateErrors->respond($exception);
        }
        $response->getBody()->write($contents);

        return $response
            ->withHeader('Content-Type', 'application/pdf')
            ->withHeader('Content-Disposition', 'attachment; filename="dividend_decision_' . $dashboard['asOf'] . '.pdf"');
    }

    /** @return DateTimeImmutable|ResponseInterface */
    private function requireAsOf(ServerRequestInterface $request): DateTimeImmutable|ResponseInterface
    {
        $data = $request->getQueryParams();

        $result = $this->validator->validate($data, [
            'asOf' => [new Required(), new Date(format: 'php:Y-m-d')],
            'baseCurrency' => [new Regex('/^[A-Za-z]{3}$/', skipOnEmpty: true)],
            'projectId' => [new Integer(min: 1, skipOnEmpty: true)],
            'legalEntityId' => [new Integer(min: 1, skipOnEmpty: true)],
        ]);

        if (!$result->isValid()) {
            return $this->responseFactory->failValidation($result);
        }

        return $this->parseDate((string) $data['asOf']);
    }

    /**
     * @param array<array-key, mixed> $data
     */
    private function baseCurrency(array $data): ?string
    {
        return isset($data['baseCurrency']) ? strtoupper((string) $data['baseCurrency']) : null;
    }

    /**
     * @param array<array-key, mixed> $data
     */
    private function projectId(array $data): ?int
    {
        return isset($data['projectId']) ? (int) $data['projectId'] : null;
    }

    /**
     * @param array<array-key, mixed> $data
     */
    private function validatePeriod(array $data): ?ResponseInterface
    {
        $result = $this->validator->validate($data, [
            'from' => [new Required(), new Date(format: 'php:Y-m-d')],
            'to' => [new Required(), new Date(format: 'php:Y-m-d')],
            'baseCurrency' => [new Regex('/^[A-Za-z]{3}$/', skipOnEmpty: true)],
            'projectId' => [new Integer(min: 1, skipOnEmpty: true)],
            'legalEntityId' => [new Integer(min: 1, skipOnEmpty: true)],
        ]);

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
     * Валидация query-параметра `method` (cash|accrual); невалидное значение — 422.
     * Пустая строка (Postman шлёт `method=`) считается незаданной и берётся дефолт.
     */
    private function validateMethod(array $data): ?ResponseInterface
    {
        $result = $this->validator->validate($data, [
            'method' => [new In(['cash', 'accrual'], skipOnEmpty: true)],
        ]);

        if (!$result->isValid()) {
            return $this->responseFactory->failValidation($result);
        }

        return null;
    }

    /**
     * Метод начисления из query: переданное значение или дефолт отчёта.
     *
     * @param array<array-key, mixed> $data
     */
    private function method(array $data, string $default): string
    {
        $value = $data['method'] ?? '';

        return \is_string($value) && $value !== '' ? $value : $default;
    }

    private function parseDate(string $value): DateTimeImmutable
    {
        return new DateTimeImmutable($value, new DateTimeZone('UTC'));
    }

    /**
     * @param array<array-key, mixed> $data
     */
    private function validateDepartmentId(array $data): ?ResponseInterface
    {
        if (!isset($data['departmentId'])) {
            return null;
        }

        $result = $this->validator->validate($data, [
            'departmentId' => [new Integer(min: 1)],
        ]);

        return $result->isValid() ? null : $this->responseFactory->failValidation($result);
    }

    /**
     * @param array<array-key, mixed> $data
     */
    private function departmentId(array $data): ?int
    {
        return isset($data['departmentId']) ? (int) $data['departmentId'] : null;
    }

}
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

use App\Api\Shared\ResponseFactory;
use App\Module\Currency\Domain\Exception\CurrencyRateNotAvailableException;
use App\Module\Report\Domain\Service\ReportServiceInterface;
use DateTimeImmutable;

use function strtoupper;
use DateTimeZone;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Yiisoft\Http\Status;
use Yiisoft\Validator\Rule\Date\Date;
use Yiisoft\Validator\Rule\In;
use Yiisoft\Validator\Rule\Regex;
use Yiisoft\Validator\Rule\Required;
use Yiisoft\Validator\ValidatorInterface;

use OpenApi\Attributes as OA;

final readonly class ReportController
{
    public function __construct(
        private ReportServiceInterface $reportService,
        private ResponseFactory $responseFactory,
        private ValidatorInterface $validator,
    ) {
    }

    #[OA\Get(
        path: '/reports/income-statement',
        summary: 'Отчёт о прибылях и убытках',
        tags: ['Report'],
        parameters: [
            new OA\Parameter(name: 'from', in: 'query', required: true, schema: new OA\Schema(type: 'string', format: 'date', example: '2026-09-01')),
            new OA\Parameter(name: 'to', in: 'query', required: true, schema: new OA\Schema(type: 'string', format: 'date', example: '2026-09-30')),
        ],
        responses: [
            new OA\Response(response: 200, description: 'Доходы/расходы/прибыль с разбивкой по категориям'),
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

        try {
            $report = $this->reportService->incomeStatement(
                $this->parseDate((string) $data['from']),
                $this->parseDate((string) $data['to']),
                $this->baseCurrency($data),
            );
        } catch (CurrencyRateNotAvailableException $exception) {
            return $this->rateUnavailable($exception);
        }

        return $this->responseFactory->success($report);
    }

    #[OA\Get(
        path: '/reports/cash-flow',
        summary: 'Отчёт о движении денежных средств',
        tags: ['Report'],
        parameters: [
            new OA\Parameter(name: 'from', in: 'query', required: true, schema: new OA\Schema(type: 'string', format: 'date', example: '2026-09-01')),
            new OA\Parameter(name: 'to', in: 'query', required: true, schema: new OA\Schema(type: 'string', format: 'date', example: '2026-09-30')),
        ],
        responses: [
            new OA\Response(response: 200, description: 'Операционная деятельность, netChange'),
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

        try {
            $report = $this->reportService->cashFlow(
                $this->parseDate((string) $data['from']),
                $this->parseDate((string) $data['to']),
                $this->baseCurrency($data),
            );
        } catch (CurrencyRateNotAvailableException $exception) {
            return $this->rateUnavailable($exception);
        }

        return $this->responseFactory->success($report);
    }

    #[OA\Get(
        path: '/reports/balance-sheet',
        summary: 'Балансовый отчёт на дату',
        tags: ['Report'],
        parameters: [
            new OA\Parameter(name: 'asOf', in: 'query', required: true, schema: new OA\Schema(type: 'string', format: 'date', example: '2026-09-30'), description: 'Дата (Y-m-d)'),
            new OA\Parameter(name: 'baseCurrency', in: 'query', required: false, schema: new OA\Schema(type: 'string', example: 'RUB'), description: 'Базовая валюта пересчёта (по умолчанию currency.default)'),
        ],
        responses: [
            new OA\Response(response: 200, description: 'Активы/пассивы и детализация по кошелькам'),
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
        ]);

        if (!$result->isValid()) {
            return $this->responseFactory->failValidation($result);
        }

        try {
            $report = $this->reportService->balanceSheet(
                $this->parseDate((string) $data['asOf']),
                $this->baseCurrency($data),
            );
        } catch (CurrencyRateNotAvailableException $exception) {
            return $this->rateUnavailable($exception);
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
        ],
        responses: [
            new OA\Response(response: 200, description: 'Итоговая сумма и разбивка по контрагентам'),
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

        try {
            $report = $this->reportService->receivables($asOf, $this->baseCurrency($request->getQueryParams()));
        } catch (CurrencyRateNotAvailableException $exception) {
            return $this->rateUnavailable($exception);
        }

        return $this->responseFactory->success($report);
    }

    #[OA\Get(
        path: '/reports/payables',
        summary: 'Кредиторка: задолженность компании на дату',
        tags: ['Report'],
        parameters: [
            new OA\Parameter(name: 'asOf', in: 'query', required: true, schema: new OA\Schema(type: 'string', format: 'date', example: '2026-09-30')),
            new OA\Parameter(name: 'baseCurrency', in: 'query', required: false, schema: new OA\Schema(type: 'string', example: 'RUB'), description: 'Базовая валюта пересчёта (по умолчанию currency.default)'),
        ],
        responses: [
            new OA\Response(response: 200, description: 'Итоговая сумма и разбивка по контрагентам'),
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

        try {
            $report = $this->reportService->payables($asOf, $this->baseCurrency($request->getQueryParams()));
        } catch (CurrencyRateNotAvailableException $exception) {
            return $this->rateUnavailable($exception);
        }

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
        ],
        responses: [
            new OA\Response(response: 200, description: 'Суммы по бакетам d0_30/d31_60/d61_90/d90plus'),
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
        ]);

        if (!$result->isValid()) {
            return $this->responseFactory->failValidation($result);
        }

        try {
            $report = $this->reportService->agingReport(
                $this->parseDate((string) $data['asOf']),
                (string) $data['kind'],
                $this->baseCurrency($data),
            );
        } catch (CurrencyRateNotAvailableException $exception) {
            return $this->rateUnavailable($exception);
        }

        return $this->responseFactory->success($report);
    }

    #[OA\Get(
        path: '/reports/vat',
        summary: 'Книга продаж/покупок по НДС (счета-фактуры + сверка по операциям)',
        tags: ['Report'],
        parameters: [
            new OA\Parameter(name: 'from', in: 'query', required: true, schema: new OA\Schema(type: 'string', format: 'date', example: '2026-09-01')),
            new OA\Parameter(name: 'to', in: 'query', required: true, schema: new OA\Schema(type: 'string', format: 'date', example: '2026-09-30')),
        ],
        responses: [
            new OA\Response(response: 200, description: 'Итоги по продажам/покупкам, разбивка по ставкам и контрагентам, сверка по операциям'),
            new OA\Response(response: 422, description: 'Ошибка валидации или отсутствует курс валюты', content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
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

        try {
            $report = $this->reportService->vatReport(
                $this->parseDate((string) $data['from']),
                $this->parseDate((string) $data['to']),
            );
        } catch (CurrencyRateNotAvailableException $exception) {
            return $this->rateUnavailable($exception);
        }

        return $this->responseFactory->success($report);
    }

    /** @return DateTimeImmutable|ResponseInterface */
    private function requireAsOf(ServerRequestInterface $request): DateTimeImmutable|ResponseInterface
    {
        $data = $request->getQueryParams();

        $result = $this->validator->validate($data, [
            'asOf' => [new Required(), new Date(format: 'php:Y-m-d')],
            'baseCurrency' => [new Regex('/^[A-Za-z]{3}$/', skipOnEmpty: true)],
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

    private function rateUnavailable(CurrencyRateNotAvailableException $exception): ResponseInterface
    {
        return $this->responseFactory->fail(
            $exception->getMessage(),
            httpCode: Status::UNPROCESSABLE_ENTITY,
        );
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

    private function parseDate(string $value): DateTimeImmutable
    {
        return new DateTimeImmutable($value, new DateTimeZone('UTC'));
    }
}
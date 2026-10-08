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

namespace App\Module\PaymentSchedule\Api\Controller;

use App\Api\Shared\LegalEntityScope;
use App\Api\Shared\ResponseFactory;
use App\Module\PaymentSchedule\Domain\Service\ScheduledPaymentServiceInterface;
use App\Module\PaymentSchedule\Domain\ValueObject\CashFlowForecastDay;
use App\Module\Wallet\Domain\Exception\WalletNotFoundException;
use DateTimeImmutable;
use DateTimeZone;
use InvalidArgumentException;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Yiisoft\Http\Status;
use Yiisoft\Validator\Rule\Date\Date;
use Yiisoft\Validator\Rule\Integer;
use Yiisoft\Validator\Rule\Required;
use Yiisoft\Validator\ValidatorInterface;

use OpenApi\Attributes as OA;

final readonly class PaymentCalendarController
{
    public function __construct(
        private ScheduledPaymentServiceInterface $scheduledPaymentService,
        private ResponseFactory $responseFactory,
        private ValidatorInterface $validator,
    ) {
    }

    #[OA\Get(
        path: '/reports/payment-calendar',
        summary: 'Прогноз остатков (платёжный календарь) на период по дням',
        tags: ['Report'],
        parameters: [
            new OA\Parameter(name: 'from', in: 'query', required: true, schema: new OA\Schema(type: 'string', format: 'date', example: '2026-09-01')),
            new OA\Parameter(name: 'to', in: 'query', required: true, schema: new OA\Schema(type: 'string', format: 'date', example: '2026-10-31')),
            new OA\Parameter(name: 'walletId', in: 'query', schema: new OA\Schema(type: 'integer'), description: 'Фильтр по кошельку (по умолчанию — все кошельки)'),
            new OA\Parameter(name: 'projectId', in: 'query', schema: new OA\Schema(type: 'integer'), description: 'Фильтр по проекту (этап N1): операции и плановые платежи проекта'),
            new OA\Parameter(name: 'legalEntityId', in: 'query', schema: new OA\Schema(type: 'integer'), description: 'Фильтр по юрлицу (этап N4): остаток считается по операциям юрлица; плановые платежи без юрлица не фильтруются'),
        ],
        responses: [
            new OA\Response(response: 200, description: 'Прогноз по дням: openingBalance/inflow/outflow/closingBalance'),
            new OA\Response(response: 422, description: 'Ошибка валидации', content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
            new OA\Response(response: 404, description: 'Кошелёк не найден', content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
            new OA\Response(response: 401, description: 'Требуется аутентификация', content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
            new OA\Response(response: 403, description: 'Доступ запрещён', content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
        ],
    )]
    public function index(ServerRequestInterface $request): ResponseInterface
    {
        $data = $request->getQueryParams();

        $result = $this->validator->validate($data, [
            'from' => [new Required(), new Date(format: 'php:Y-m-d')],
            'to' => [new Required(), new Date(format: 'php:Y-m-d')],
            'walletId' => [new Integer(min: 1, skipOnEmpty: true)],
            'projectId' => [new Integer(min: 1, skipOnEmpty: true)],
            'legalEntityId' => [new Integer(min: 1, skipOnEmpty: true)],
        ]);

        if (!$result->isValid()) {
            return $this->responseFactory->failValidation($result);
        }

        try {
            $rows = $this->scheduledPaymentService->getForecast(
                $this->parseDate((string) $data['from']),
                $this->parseDate((string) $data['to']),
                isset($data['walletId']) ? (int) $data['walletId'] : null,
                isset($data['projectId']) ? (int) $data['projectId'] : null,
                LegalEntityScope::effectiveList($request),
            );
        } catch (WalletNotFoundException) {
            return $this->responseFactory->notFound('Wallet not found.');
        } catch (InvalidArgumentException) {
            return $this->responseFactory->fail(
                'From must be less than or equal to to.',
                httpCode: Status::UNPROCESSABLE_ENTITY,
            );
        }

        return $this->responseFactory->success($this->serialize($rows));
    }

    /**
     * @param list<CashFlowForecastDay> $rows
     *
     * @return array{rows: list<array{date: string, openingBalance: int, inflow: int, outflow: int, closingBalance: int}>, totals: array{openingBalance: int, totalInflow: int, totalOutflow: int, closingBalance: int}}
     */
    private function serialize(array $rows): array
    {
        $openingBalance = 0;
        $totalInflow = 0;
        $totalOutflow = 0;
        $closingBalance = 0;
        $serialized = [];

        foreach ($rows as $row) {
            $openingBalance = $row->openingBalance;
            $totalInflow += $row->inflow;
            $totalOutflow += $row->outflow;
            $closingBalance = $row->closingBalance;
            $serialized[] = $row->toArray();
        }

        return [
            'rows' => $serialized,
            'totals' => [
                'openingBalance' => $openingBalance,
                'totalInflow' => $totalInflow,
                'totalOutflow' => $totalOutflow,
                'closingBalance' => $closingBalance,
            ],
        ];
    }

    private function parseDate(string $value): DateTimeImmutable
    {
        return new DateTimeImmutable($value, new DateTimeZone('UTC'));
    }
}
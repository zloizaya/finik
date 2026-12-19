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
use App\Module\Payroll\Domain\Entity\ProductionCalendarDay;
use App\Module\Payroll\Domain\Service\ProductionCalendarServiceInterface;
use DateTimeImmutable;
use DateTimeZone;
use InvalidArgumentException;
use OpenApi\Attributes as OA;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Yiisoft\Http\Status;
use Yiisoft\Router\HydratorAttribute\RouteArgument;

use function array_key_exists;
use function count;
use function is_array;
use function is_bool;
use function is_string;

final readonly class ProductionCalendarController
{
    public function __construct(
        private ProductionCalendarServiceInterface $service,
        private ResponseFactory $responseFactory,
    ) {
    }

    #[OA\Get(
        path: '/payroll/calendars/{year}',
        summary: 'Производственный календарь на год',
        tags: ['Payroll'],
        parameters: [
            new OA\Parameter(name: 'year', in: 'path', required: true, schema: new OA\Schema(type: 'integer')),
        ],
        responses: [
            new OA\Response(response: 200, description: 'Дни календаря'),
            new OA\Response(response: 401, description: 'Не авторизован', content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
            new OA\Response(response: 403, description: 'Доступ запрещён', content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
            new OA\Response(response: 422, description: 'Некорректный год', content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
        ],
    )]
    public function view(#[RouteArgument] int $year): ResponseInterface
    {
        if ($year < 1900 || $year > 2200) {
            return $this->responseFactory->fail('year: must be between 1900 and 2200.', httpCode: Status::UNPROCESSABLE_ENTITY);
        }

        return $this->responseFactory->success($this->presentYear($year, $this->service->findYear($year)));
    }

    #[OA\Put(
        path: '/payroll/calendars/{year}',
        summary: 'Заменить производственный календарь на год',
        tags: ['Payroll'],
        parameters: [
            new OA\Parameter(name: 'year', in: 'path', required: true, schema: new OA\Schema(type: 'integer')),
        ],
        requestBody: new OA\RequestBody(
            required: true,
            content: new OA\JsonContent(properties: [
                new OA\Property(property: 'days', type: 'array', items: new OA\Items(properties: [
                    new OA\Property(property: 'date', type: 'string', format: 'date'),
                    new OA\Property(property: 'isWorking', type: 'boolean'),
                    new OA\Property(property: 'note', type: 'string', nullable: true),
                ])),
            ]),
        ),
        responses: [
            new OA\Response(response: 200, description: 'Календарь сохранён'),
            new OA\Response(response: 401, description: 'Не авторизован', content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
            new OA\Response(response: 403, description: 'Доступ запрещён', content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
            new OA\Response(response: 422, description: 'Ошибка валидации', content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
        ],
    )]
    public function update(ServerRequestInterface $request, #[RouteArgument] int $year): ResponseInterface
    {
        if ($year < 1900 || $year > 2200) {
            return $this->responseFactory->fail('year: must be between 1900 and 2200.', httpCode: Status::UNPROCESSABLE_ENTITY);
        }

        $body = $request->getParsedBody();
        if (!is_array($body) || !array_key_exists('days', $body) || !is_array($body['days'])) {
            return $this->responseFactory->fail('days: must be an array.', httpCode: Status::UNPROCESSABLE_ENTITY);
        }

        $normalized = [];
        foreach ($body['days'] as $index => $item) {
            if (!is_array($item)) {
                return $this->responseFactory->fail("days[{$index}]: must be an object.", httpCode: Status::UNPROCESSABLE_ENTITY);
            }
            $dateValue = $item['date'] ?? null;
            if (!is_string($dateValue) || $dateValue === '') {
                return $this->responseFactory->fail("days[{$index}].date: must be a Y-m-d date.", httpCode: Status::UNPROCESSABLE_ENTITY);
            }
            $date = DateTimeImmutable::createFromFormat('!Y-m-d', $dateValue, new DateTimeZone('UTC'));
            if ($date === false || $date->format('Y-m-d') !== $dateValue) {
                return $this->responseFactory->fail("days[{$index}].date: must be a Y-m-d date.", httpCode: Status::UNPROCESSABLE_ENTITY);
            }
            $isWorkingRaw = $item['isWorking'] ?? true;
            if (is_bool($isWorkingRaw)) {
                $isWorking = $isWorkingRaw;
            } elseif ($isWorkingRaw === '1' || $isWorkingRaw === 1) {
                $isWorking = true;
            } elseif ($isWorkingRaw === '0' || $isWorkingRaw === 0) {
                $isWorking = false;
            } else {
                return $this->responseFactory->fail("days[{$index}].isWorking: must be boolean.", httpCode: Status::UNPROCESSABLE_ENTITY);
            }
            $note = $item['note'] ?? null;
            if ($note !== null && !is_string($note)) {
                return $this->responseFactory->fail("days[{$index}].note: must be a string or null.", httpCode: Status::UNPROCESSABLE_ENTITY);
            }
            $normalized[] = [
                'date' => $date,
                'isWorking' => $isWorking,
                'note' => $note,
            ];
        }

        try {
            $days = $this->service->replaceYear($year, $normalized);
        } catch (InvalidArgumentException $e) {
            return $this->responseFactory->fail($e->getMessage(), httpCode: Status::UNPROCESSABLE_ENTITY);
        }

        return $this->responseFactory->success($this->presentYear($year, $days));
    }

    /**
     * @param list<ProductionCalendarDay> $days
     * @return array<string, mixed>
     */
    private function presentYear(int $year, array $days): array
    {
        $working = 0;
        $items = [];
        foreach ($days as $day) {
            if ($day->isWorking()) {
                $working++;
            }
            $items[] = [
                'date' => $day->getDate()->format('Y-m-d'),
                'isWorking' => $day->isWorking(),
                'note' => $day->getNote(),
            ];
        }

        return [
            'year' => $year,
            'totalDays' => count($days),
            'workingDays' => $working,
            'days' => $items,
        ];
    }
}

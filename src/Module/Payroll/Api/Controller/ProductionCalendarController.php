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
use App\Module\Payroll\Domain\Enum\ProductionCalendarDayType;
use App\Module\Payroll\Domain\Exception\ProductionCalendarBaseMissingException;
use App\Module\Payroll\Domain\Exception\ProductionCalendarSourceUnavailableException;
use App\Module\Payroll\Domain\Service\ProductionCalendarImportServiceInterface;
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
use function implode;
use function in_array;
use function is_array;
use function is_bool;
use function is_finite;
use function is_float;
use function is_int;
use function is_numeric;
use function is_string;
use function round;
use function sprintf;

final readonly class ProductionCalendarController
{
    private const YEAR_MIN = 1900;
    private const YEAR_MAX = 2200;

    public function __construct(
        private ProductionCalendarServiceInterface $service,
        private ProductionCalendarImportServiceInterface $importService,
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
            new OA\Response(response: 200, description: 'Дни календаря и сводка'),
            new OA\Response(response: 401, description: 'Не авторизован', content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
            new OA\Response(response: 403, description: 'Доступ запрещён', content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
            new OA\Response(response: 404, description: 'Календарь не найден', content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
            new OA\Response(response: 422, description: 'Некорректный год', content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
        ],
    )]
    public function view(#[RouteArgument] int $year): ResponseInterface
    {
        if ($year < self::YEAR_MIN || $year > self::YEAR_MAX) {
            return $this->responseFactory->fail(
                sprintf('year: must be between %d and %d.', self::YEAR_MIN, self::YEAR_MAX),
                httpCode: Status::UNPROCESSABLE_ENTITY,
            );
        }

        return $this->responseFactory->success($this->presentYear($year, $this->service->findYear($year)));
    }

    #[OA\Put(
        path: '/payroll/calendars/{year}',
        summary: 'Заменить производственный календарь на год',
        description: 'Поддерживает legacy-формат {date,isWorking,note} и расширенный {date,dayType,hours,isWorking,note}. '
            . 'Нормативы часов: working=8, shortened=7, weekend/holiday=0; явный hours переопределяет норматив.',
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
                    new OA\Property(property: 'dayType', type: 'string', enum: ['working', 'weekend', 'holiday', 'shortened']),
                    new OA\Property(property: 'hours', type: 'number', minimum: 0, maximum: 24, nullable: true),
                    new OA\Property(property: 'note', type: 'string', nullable: true),
                ])),
            ]),
        ),
        responses: [
            new OA\Response(response: 200, description: 'Календарь сохранён'),
            new OA\Response(response: 401, description: 'Не авторизован', content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
            new OA\Response(response: 403, description: 'Доступ запрещён', content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
            new OA\Response(response: 404, description: 'Календарь не найден', content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
            new OA\Response(response: 422, description: 'Ошибка валидации', content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
        ],
    )]
    public function update(ServerRequestInterface $request, #[RouteArgument] int $year): ResponseInterface
    {
        if (!$this->isValidYear($year)) {
            return $this->failYear();
        }

        $body = $request->getParsedBody();
        if (!is_array($body) || !array_key_exists('days', $body) || !is_array($body['days'])) {
            return $this->responseFactory->fail('days: must be an array.', httpCode: Status::UNPROCESSABLE_ENTITY);
        }

        $normalized = [];
        foreach ($body['days'] as $index => $item) {
            if (!is_array($item)) {
                return $this->responseFactory->fail(
                    "days[{$index}]: must be an object.",
                    httpCode: Status::UNPROCESSABLE_ENTITY,
                );
            }
            $dateValue = $item['date'] ?? null;
            if (!is_string($dateValue) || $dateValue === '') {
                return $this->responseFactory->fail(
                    "days[{$index}].date: must be a Y-m-d date.",
                    httpCode: Status::UNPROCESSABLE_ENTITY,
                );
            }
            $date = DateTimeImmutable::createFromFormat('!Y-m-d', $dateValue, new DateTimeZone('UTC'));
            if ($date === false || $date->format('Y-m-d') !== $dateValue) {
                return $this->responseFactory->fail(
                    "days[{$index}].date: must be a Y-m-d date.",
                    httpCode: Status::UNPROCESSABLE_ENTITY,
                );
            }

            $dayTypeRaw = $item['dayType'] ?? null;
            if ($dayTypeRaw !== null) {
                if (!is_string($dayTypeRaw) || !in_array($dayTypeRaw, ProductionCalendarDayType::values(), true)) {
                    return $this->responseFactory->fail(
                        "days[{$index}].dayType: must be one of " . implode(', ', ProductionCalendarDayType::values()) . '.',
                        httpCode: Status::UNPROCESSABLE_ENTITY,
                    );
                }
                $dayType = ProductionCalendarDayType::from($dayTypeRaw);
            } else {
                $isWorkingRaw = $item['isWorking'] ?? true;
                if (is_bool($isWorkingRaw)) {
                    $isWorking = $isWorkingRaw;
                } elseif ($isWorkingRaw === '1' || $isWorkingRaw === 1) {
                    $isWorking = true;
                } elseif ($isWorkingRaw === '0' || $isWorkingRaw === 0) {
                    $isWorking = false;
                } else {
                    return $this->responseFactory->fail(
                        "days[{$index}].isWorking: must be boolean.",
                        httpCode: Status::UNPROCESSABLE_ENTITY,
                    );
                }
                $dayType = $isWorking
                    ? ProductionCalendarDayType::WORKING
                    : ProductionCalendarDayType::WEEKEND;
            }

            $hours = null;
            if (array_key_exists('hours', $item) && $item['hours'] !== null && $item['hours'] !== '') {
                $hoursRaw = $item['hours'];
                if (
                    !is_int($hoursRaw)
                    && !is_float($hoursRaw)
                    && !(is_string($hoursRaw) && is_numeric($hoursRaw))
                ) {
                    return $this->responseFactory->fail(
                        "days[{$index}].hours: must be a number.",
                        httpCode: Status::UNPROCESSABLE_ENTITY,
                    );
                }
                $hours = (float) $hoursRaw;
                if (!is_finite($hours) || $hours < 0.0 || $hours > 24.0) {
                    return $this->responseFactory->fail(
                        "days[{$index}].hours: must be between 0 and 24.",
                        httpCode: Status::UNPROCESSABLE_ENTITY,
                    );
                }
            }

            $note = $item['note'] ?? null;
            if ($note !== null && !is_string($note)) {
                return $this->responseFactory->fail(
                    "days[{$index}].note: must be a string or null.",
                    httpCode: Status::UNPROCESSABLE_ENTITY,
                );
            }

            $normalized[] = [
                'date' => $date,
                'dayType' => $dayType->value,
                'hours' => $hours ?? $dayType->defaultHours(),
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

    #[OA\Post(
        path: '/payroll/calendars/{year}/bulk',
        summary: 'Массово изменить дни производственного календаря',
        tags: ['Payroll'],
        parameters: [
            new OA\Parameter(name: 'year', in: 'path', required: true, schema: new OA\Schema(type: 'integer')),
        ],
        requestBody: new OA\RequestBody(
            required: true,
            content: new OA\JsonContent(properties: [
                new OA\Property(
                    property: 'dates',
                    type: 'array',
                    items: new OA\Items(type: 'string', format: 'date'),
                ),
                new OA\Property(
                    property: 'action',
                    type: 'string',
                    enum: ['make_working', 'make_weekend', 'make_holiday', 'make_shortened'],
                ),
                new OA\Property(property: 'note', type: 'string', nullable: true),
            ]),
        ),
        responses: [
            new OA\Response(response: 200, description: 'Обновлённый календарь и affectedCount'),
            new OA\Response(response: 401, description: 'Не авторизован', content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
            new OA\Response(response: 403, description: 'Доступ запрещён', content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
            new OA\Response(response: 404, description: 'Календарь не найден', content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
            new OA\Response(response: 422, description: 'Ошибка валидации', content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
        ],
    )]
    public function bulk(ServerRequestInterface $request, #[RouteArgument] int $year): ResponseInterface
    {
        if (!$this->isValidYear($year)) {
            return $this->failYear();
        }
        $body = $request->getParsedBody();
        if (!is_array($body)) {
            return $this->responseFactory->fail('Request body must be an object.', httpCode: Status::UNPROCESSABLE_ENTITY);
        }
        $datesRaw = $body['dates'] ?? null;
        if (!is_array($datesRaw) || $datesRaw === []) {
            return $this->responseFactory->fail('dates: must be a non-empty array.', httpCode: Status::UNPROCESSABLE_ENTITY);
        }
        $dates = [];
        foreach ($datesRaw as $index => $dateValue) {
            $date = $this->parseDate($dateValue);
            if ($date === null) {
                return $this->responseFactory->fail(
                    sprintf('dates[%d]: must be a Y-m-d date.', $index),
                    httpCode: Status::UNPROCESSABLE_ENTITY,
                );
            }
            $dates[] = $date;
        }

        $actionRaw = $body['action'] ?? null;
        if (!is_string($actionRaw)) {
            return $this->responseFactory->fail('action: must be a string.', httpCode: Status::UNPROCESSABLE_ENTITY);
        }
        $action = match ($actionRaw) {
            'make_working' => ProductionCalendarDayType::WORKING,
            'make_weekend' => ProductionCalendarDayType::WEEKEND,
            'make_holiday' => ProductionCalendarDayType::HOLIDAY,
            'make_shortened' => ProductionCalendarDayType::SHORTENED,
            default => null,
        };
        if ($action === null) {
            return $this->responseFactory->fail(
                'action: must be one of make_working, make_weekend, make_holiday, make_shortened.',
                httpCode: Status::UNPROCESSABLE_ENTITY,
            );
        }
        $note = $body['note'] ?? null;
        if ($note !== null && !is_string($note)) {
            return $this->responseFactory->fail('note: must be a string or null.', httpCode: Status::UNPROCESSABLE_ENTITY);
        }

        try {
            $result = $this->service->bulkUpdate($year, $dates, $action, $note);
        } catch (InvalidArgumentException $e) {
            return $this->responseFactory->fail($e->getMessage(), httpCode: Status::UNPROCESSABLE_ENTITY);
        }

        return $this->responseFactory->success(
            $this->presentYear($year, $result['days']) + ['affectedCount' => $result['affectedCount']],
        );
    }

    #[OA\Post(
        path: '/payroll/calendars/{year}/reset',
        summary: 'Сбросить производственный календарь к эталонной базе',
        description: 'Без поля dates (или с пустым массивом) сбрасывает весь год; с непустым dates — только выбранные дни.',
        tags: ['Payroll'],
        parameters: [
            new OA\Parameter(name: 'year', in: 'path', required: true, schema: new OA\Schema(type: 'integer')),
        ],
        requestBody: new OA\RequestBody(
            required: false,
            content: new OA\JsonContent(properties: [
                new OA\Property(
                    property: 'dates',
                    type: 'array',
                    nullable: true,
                    items: new OA\Items(type: 'string', format: 'date'),
                ),
            ]),
        ),
        responses: [
            new OA\Response(response: 200, description: 'Обновлённый календарь и affectedCount'),
            new OA\Response(response: 401, description: 'Не авторизован', content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
            new OA\Response(response: 403, description: 'Доступ запрещён', content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
            new OA\Response(response: 404, description: 'Календарь не найден', content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
            new OA\Response(response: 422, description: 'Некорректные даты или отсутствует эталонная база (calendar_base_missing)', content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
        ],
    )]
    public function reset(ServerRequestInterface $request, #[RouteArgument] int $year): ResponseInterface
    {
        if (!$this->isValidYear($year)) {
            return $this->failYear();
        }
        $body = $request->getParsedBody();
        if ($body !== null && !is_array($body)) {
            return $this->responseFactory->fail('Request body must be an object.', httpCode: Status::UNPROCESSABLE_ENTITY);
        }
        $datesRaw = is_array($body) ? ($body['dates'] ?? null) : null;
        $dates = null;
        if ($datesRaw !== null) {
            if (!is_array($datesRaw)) {
                return $this->responseFactory->fail('dates: must be an array or null.', httpCode: Status::UNPROCESSABLE_ENTITY);
            }
            $parsed = [];
            foreach ($datesRaw as $index => $dateValue) {
                $date = $this->parseDate($dateValue);
                if ($date === null) {
                    return $this->responseFactory->fail(
                        sprintf('dates[%d]: must be a Y-m-d date.', $index),
                        httpCode: Status::UNPROCESSABLE_ENTITY,
                    );
                }
                $parsed[] = $date;
            }
            $dates = $parsed === [] ? null : $parsed;
        }

        try {
            $result = $this->service->resetYear($year, $dates);
        } catch (ProductionCalendarBaseMissingException $e) {
            return $this->responseFactory->fail(
                $e->getMessage(),
                $e->toErrorData(),
                httpCode: Status::UNPROCESSABLE_ENTITY,
            );
        } catch (InvalidArgumentException $e) {
            return $this->responseFactory->fail($e->getMessage(), httpCode: Status::UNPROCESSABLE_ENTITY);
        }

        return $this->responseFactory->success(
            $this->presentYear($year, $result['days']) + ['affectedCount' => $result['affectedCount']],
        );
    }

    #[OA\Get(
        path: '/payroll/calendars/{year}/source-preview',
        summary: 'Предпросмотр внешнего производственного календаря',
        description: 'Загружает (или берёт из кеша) календарь из внешних источников и возвращает сводку, '
            . 'предупреждения и список конфликтующих ручных правок. Требует право payroll-calendar/sync.',
        tags: ['Payroll'],
        parameters: [
            new OA\Parameter(name: 'year', in: 'path', required: true, schema: new OA\Schema(type: 'integer')),
            new OA\Parameter(
                name: 'force',
                in: 'query',
                required: false,
                schema: new OA\Schema(type: 'boolean', default: false),
                description: 'Принудительно обойти кеш (0/1)',
            ),
        ],
        responses: [
            new OA\Response(
                response: 200,
                description: 'Данные предпросмотра источника',
                content: new OA\JsonContent(properties: [
                    new OA\Property(property: 'year', type: 'integer'),
                    new OA\Property(property: 'source', type: 'string', example: 'xmlcalendar.ru'),
                    new OA\Property(property: 'fromCache', type: 'boolean'),
                    new OA\Property(property: 'fetchedAt', type: 'string', format: 'date-time'),
                    new OA\Property(property: 'forecast', type: 'boolean'),
                    new OA\Property(property: 'totalDays', type: 'integer'),
                    new OA\Property(property: 'workingDays', type: 'integer'),
                    new OA\Property(property: 'weekendDays', type: 'integer'),
                    new OA\Property(property: 'holidayDays', type: 'integer'),
                    new OA\Property(property: 'shortenedDays', type: 'integer'),
                    new OA\Property(property: 'totalHours', type: 'number'),
                    new OA\Property(property: 'conflictsCount', type: 'integer'),
                    new OA\Property(property: 'conflictingDates', type: 'array', items: new OA\Items(type: 'string', format: 'date')),
                    new OA\Property(property: 'warnings', type: 'array', items: new OA\Items(type: 'string')),
                ]),
            ),
            new OA\Response(response: 401, description: 'Не авторизован', content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
            new OA\Response(response: 403, description: 'Доступ запрещён', content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
            new OA\Response(response: 422, description: 'Некорректный год или параметр force', content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
            new OA\Response(response: 503, description: 'Источники недоступны (calendar_source_unavailable)', content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
        ],
    )]
    public function sourcePreview(ServerRequestInterface $request, #[RouteArgument] int $year): ResponseInterface
    {
        if (!$this->isValidYear($year)) {
            return $this->failYear();
        }

        $query = $request->getQueryParams();
        $forceRaw = $query['force'] ?? '0';
        $force = $this->parseBool($forceRaw);
        if ($force === null) {
            return $this->responseFactory->fail('force: must be a boolean (0 or 1).', httpCode: Status::UNPROCESSABLE_ENTITY);
        }

        try {
            $preview = $this->importService->preview($year, $force, $this->currentUserId($request));
        } catch (ProductionCalendarSourceUnavailableException $exception) {
            return $this->responseFactory->fail(
                $exception->getMessage(),
                $exception->toErrorData(),
                httpCode: Status::SERVICE_UNAVAILABLE,
            );
        }

        return $this->responseFactory->success($preview);
    }

    #[OA\Post(
        path: '/payroll/calendars/{year}/sync',
        summary: 'Загрузить производственный календарь из внешних источников',
        description: 'Загружает календарь года из открытых источников (xmlcalendar.ru → isdayoff.ru → production-calendar.ru), '
            . 'кеширует ответ, сохраняет дни идемпотентным upsert по дате. Ручные правки сохраняются, '
            . 'если не передан overwriteOverrides=true. Поддерживает Idempotency-Key.',
        tags: ['Payroll'],
        parameters: [
            new OA\Parameter(name: 'year', in: 'path', required: true, schema: new OA\Schema(type: 'integer')),
        ],
        requestBody: new OA\RequestBody(
            required: false,
            content: new OA\JsonContent(properties: [
                new OA\Property(property: 'force', type: 'boolean', default: false),
                new OA\Property(property: 'overwriteOverrides', type: 'boolean', default: false),
            ]),
        ),
        responses: [
            new OA\Response(
                response: 200,
                description: 'Календарь сохранён; поля календаря и сведения об источнике',
                content: new OA\JsonContent(properties: [
                    new OA\Property(property: 'year', type: 'integer'),
                    new OA\Property(property: 'source', type: 'string', example: 'xmlcalendar.ru'),
                    new OA\Property(property: 'fromCache', type: 'boolean'),
                    new OA\Property(property: 'fetchedAt', type: 'string', format: 'date-time'),
                    new OA\Property(property: 'forecast', type: 'boolean'),
                    new OA\Property(property: 'updated', type: 'integer'),
                    new OA\Property(property: 'skippedOverrides', type: 'integer'),
                    new OA\Property(property: 'overridesCount', type: 'integer'),
                    new OA\Property(property: 'warnings', type: 'array', items: new OA\Items(type: 'string')),
                ]),
            ),
            new OA\Response(response: 401, description: 'Не авторизован', content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
            new OA\Response(response: 403, description: 'Доступ запрещён', content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
            new OA\Response(response: 409, description: 'Конфликт Idempotency-Key', content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
            new OA\Response(response: 422, description: 'Некорректный год или тело запроса', content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
            new OA\Response(response: 503, description: 'Источники недоступны (calendar_source_unavailable)', content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
        ],
    )]
    public function sync(ServerRequestInterface $request, #[RouteArgument] int $year): ResponseInterface
    {
        if (!$this->isValidYear($year)) {
            return $this->failYear();
        }

        $body = $request->getParsedBody();
        if ($body !== null && !is_array($body)) {
            return $this->responseFactory->fail('Request body must be an object.', httpCode: Status::UNPROCESSABLE_ENTITY);
        }

        $force = false;
        if (is_array($body) && array_key_exists('force', $body)) {
            $parsed = $this->parseBool($body['force']);
            if ($parsed === null) {
                return $this->responseFactory->fail('force: must be boolean.', httpCode: Status::UNPROCESSABLE_ENTITY);
            }
            $force = $parsed;
        }

        $overwriteOverrides = false;
        if (is_array($body) && array_key_exists('overwriteOverrides', $body)) {
            $parsed = $this->parseBool($body['overwriteOverrides']);
            if ($parsed === null) {
                return $this->responseFactory->fail('overwriteOverrides: must be boolean.', httpCode: Status::UNPROCESSABLE_ENTITY);
            }
            $overwriteOverrides = $parsed;
        }

        try {
            $result = $this->importService->sync(
                $year,
                $force,
                $overwriteOverrides,
                $this->currentUserId($request),
            );
        } catch (ProductionCalendarSourceUnavailableException $exception) {
            return $this->responseFactory->fail(
                $exception->getMessage(),
                $exception->toErrorData(),
                httpCode: Status::SERVICE_UNAVAILABLE,
            );
        }

        $payload = $this->presentYear($year, $result['days']);
        $payload['source'] = $result['source'];
        $payload['fromCache'] = $result['fromCache'];
        $payload['fetchedAt'] = $result['fetchedAt'];
        $payload['forecast'] = $result['forecast'];
        $payload['updated'] = $result['updated'];
        $payload['skippedOverrides'] = $result['skippedOverrides'];
        $payload['warnings'] = $result['warnings'];

        return $this->responseFactory->success($payload);
    }

    /**
     * @param list<ProductionCalendarDay> $days
     * @return array<string, mixed>
     */
    private function presentYear(int $year, array $days): array
    {
        $working = 0;
        $weekend = 0;
        $holiday = 0;
        $shortened = 0;
        $totalHours = 0.0;
        $items = [];
        foreach ($days as $day) {
            $type = $day->getDayType();
            if ($day->isWorking()) {
                $working++;
            }
            if ($type === ProductionCalendarDayType::WEEKEND->value) {
                $weekend++;
            } elseif ($type === ProductionCalendarDayType::HOLIDAY->value) {
                $holiday++;
            } elseif ($type === ProductionCalendarDayType::SHORTENED->value) {
                $shortened++;
            }
            $totalHours += $day->getHours();
            $items[] = [
                'date' => $day->getDate()->format('Y-m-d'),
                'isWorking' => $day->isWorking(),
                'note' => $day->getNote(),
                'dayType' => $type,
                'hours' => $day->getHours(),
                'source' => $day->getSource(),
                'isOverride' => $day->isOverride(),
            ];
        }

        return [
            'year' => $year,
            'totalDays' => count($days),
            'workingDays' => $working,
            'weekendDays' => $weekend,
            'holidayDays' => $holiday,
            'shortenedDays' => $shortened,
            'totalHours' => round($totalHours, 2),
            'days' => $items,
            ...$this->importService->yearMetadata($year, $days),
        ];
    }

    private function isValidYear(int $year): bool
    {
        return $year >= self::YEAR_MIN && $year <= self::YEAR_MAX;
    }

    private function failYear(): ResponseInterface
    {
        return $this->responseFactory->fail(
            sprintf('year: must be between %d and %d.', self::YEAR_MIN, self::YEAR_MAX),
            httpCode: Status::UNPROCESSABLE_ENTITY,
        );
    }

    private function parseBool(mixed $value): ?bool
    {
        if (is_bool($value)) {
            return $value;
        }
        if ($value === 0 || $value === '0' || $value === 'false') {
            return false;
        }
        if ($value === 1 || $value === '1' || $value === 'true') {
            return true;
        }

        return null;
    }

    private function currentUserId(ServerRequestInterface $request): ?string
    {
        $userId = $request->getAttribute('userId');

        return is_string($userId) && $userId !== '' ? $userId : null;
    }

    private function parseDate(mixed $value): ?DateTimeImmutable
    {
        if (!is_string($value) || $value === '') {
            return null;
        }
        $date = DateTimeImmutable::createFromFormat('!Y-m-d', $value, new DateTimeZone('UTC'));
        if ($date === false || $date->format('Y-m-d') !== $value) {
            return null;
        }

        return $date;
    }
}

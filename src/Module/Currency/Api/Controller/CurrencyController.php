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

namespace App\Module\Currency\Api\Controller;

use App\Api\Shared\Presenter\CollectionPresenter;
use App\Api\Shared\ResponseFactory;
use App\Module\Currency\Api\Presenter\CurrencyRatePresenter;
use App\Module\Currency\Domain\Entity\CurrencyRate;
use App\Module\Currency\Domain\Exception\CurrencyImportFailedException;
use App\Module\Currency\Domain\Exception\CurrencyValidationException;
use App\Module\Currency\Domain\Exception\CurrencyRateNotAvailableException;
use App\Module\Currency\Domain\Exception\CurrencyRateNotFoundException;
use App\Module\Currency\Domain\Service\CurrencyServiceInterface;
use App\Shared\Api\Pagination\PaginationParams;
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
use Yiisoft\Validator\ValidatorInterface;

use function is_array;
use function strtoupper;

/**
 * Курсы валют: ручной учёт и импорт с ЦБ РФ.
 */
final readonly class CurrencyController
{
    /**
     * Код валюты — три заглавные латинские буквы (ISO 4217).
     */
    private const ISO_4217_PATTERN = '/^[A-Z]{3}$/';

    public function __construct(
        private CurrencyServiceInterface $currencyService,
        private ResponseFactory $responseFactory,
        private ValidatorInterface $validator,
    ) {
    }

    #[OA\Get(
        path: '/currency/codes',
        summary: 'Справочник активных валют для селектов',
        description: 'Возвращает только активные валюты с minorUnits, symbol и признаком isDefault.',
        tags: ['Currency'],
        responses: [
            new OA\Response(response: 200, description: 'Активные валюты', content: new OA\JsonContent(ref: '#/components/schemas/SuccessResponse')),
            new OA\Response(response: 401, description: 'Требуется аутентификация', content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
            new OA\Response(response: 403, description: 'Доступ запрещён', content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
        ],
        security: [['bearerAuth' => []]],
    )]
    public function codes(): ResponseInterface
    {
        return $this->responseFactory->success($this->currencyService->listCodes());
    }

    #[OA\Get(
        path: '/currency/rates',
        summary: 'Список курсов валют',
        description: 'Постраничный ответ: data = {items, total, page, perPage, pages}. '
            . 'При заданных `from` и `to` дополнительно возвращается расчётный курс пары `conversion`.',
        tags: ['Currency'],
        parameters: [
            new OA\Parameter(name: 'from', in: 'query', required: false, schema: new OA\Schema(type: 'string', example: 'USD'), description: 'Котируемая валюта (ISO 4217)'),
            new OA\Parameter(name: 'to', in: 'query', required: false, schema: new OA\Schema(type: 'string', example: 'RUB'), description: 'Базовая валюта (ISO 4217)'),
            new OA\Parameter(name: 'date', in: 'query', required: false, schema: new OA\Schema(type: 'string', format: 'date'), description: 'Дата курса (точное совпадение)'),
            new OA\Parameter(name: 'source', in: 'query', required: false, schema: new OA\Schema(type: 'string', enum: ['cbr', 'manual']), description: 'Источник курса'),
            new OA\Parameter(name: 'page', in: 'query', required: false, schema: new OA\Schema(type: 'integer', minimum: 1, default: 1), description: 'Номер страницы (с 1)'),
            new OA\Parameter(name: 'perPage', in: 'query', required: false, schema: new OA\Schema(type: 'integer', minimum: 1, maximum: 200, default: 50), description: 'Размер страницы (1..200)'),
        ],
        responses: [
            new OA\Response(response: 200, description: 'Страница курсов валют', content: new OA\JsonContent(ref: '#/components/schemas/PaginatedResponse')),
            new OA\Response(response: 401, description: 'Требуется аутентификация', content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
            new OA\Response(response: 403, description: 'Доступ запрещён', content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
            new OA\Response(response: 422, description: 'Ошибка валидации', content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
        ],
        security: [['bearerAuth' => []]],
    )]
    public function index(ServerRequestInterface $request): ResponseInterface
    {
        $query = $request->getQueryParams();

        $result = $this->validator->validate($query, [
            'from' => [new Regex('/^[A-Za-z]{3}$/', skipOnEmpty: true)],
            'to' => [new Regex('/^[A-Za-z]{3}$/', skipOnEmpty: true)],
            'date' => [new Date(format: 'php:Y-m-d', skipOnEmpty: true)],
            'source' => [new In(['cbr', 'manual'], skipOnEmpty: true)],
        ] + PaginationParams::rules());

        if (!$result->isValid()) {
            return $this->responseFactory->failValidation($result);
        }

        $currency = isset($query['from']) ? strtoupper((string) $query['from']) : null;
        $baseCurrency = isset($query['to']) ? strtoupper((string) $query['to']) : null;
        $date = $this->parseDate(isset($query['date']) ? (string) $query['date'] : null);
        $source = isset($query['source']) ? (string) $query['source'] : null;

        $page = $this->currencyService->listRates(
            PaginationParams::fromQuery($query),
            $currency,
            $baseCurrency,
            $date,
            $source,
        );

        $conversion = null;
        if ($currency !== null && $baseCurrency !== null) {
            $conversion = [
                'from' => $currency,
                'to' => $baseCurrency,
                'rate' => $currency === $baseCurrency
                    ? null
                    : $this->currencyService->getRate(
                        $currency,
                        $baseCurrency,
                        $date ?? new DateTimeImmutable('today', new DateTimeZone('UTC')),
                    ),
            ];
        }

        return $this->responseFactory->success([
            'items' => (new CollectionPresenter(new CurrencyRatePresenter()))->present($page->getItems()),
            'total' => $page->getTotal(),
            'page' => $page->getPage(),
            'perPage' => $page->getPerPage(),
            'pages' => $page->getPages(),
            'conversion' => $conversion,
        ]);
    }

    #[OA\Get(
        path: '/currency/rates/{id}',
        summary: 'Курс валюты по id',
        tags: ['Currency'],
        parameters: [
            new OA\Parameter(name: 'id', in: 'path', required: true, schema: new OA\Schema(type: 'integer')),
        ],
        responses: [
            new OA\Response(response: 200, description: 'Курс валюты', content: new OA\JsonContent(ref: '#/components/schemas/SuccessResponse')),
            new OA\Response(response: 404, description: 'Курс не найден', content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
        ],
        security: [['bearerAuth' => []]],
    )]
    public function view(#[RouteArgument] int $id): ResponseInterface
    {
        $rate = $this->currencyService->findById($id);

        if ($rate === null) {
            return $this->responseFactory->notFound('Currency rate not found.');
        }

        return $this->responseFactory->success((new CurrencyRatePresenter())->present($rate));
    }

    #[OA\Post(
        path: '/currency/rates',
        summary: 'Создать/обновить курс вручную',
        description: 'Идемпотентно по паре валют и дате: существующий курс обновляется.',
        tags: ['Currency'],
        requestBody: new OA\RequestBody(
            required: true,
            content: new OA\JsonContent(
                properties: [
                    new OA\Property(property: 'currency', type: 'string', example: 'USD'),
                    new OA\Property(property: 'baseCurrency', type: 'string', example: 'RUB'),
                    new OA\Property(property: 'rate', type: 'integer', example: 9250, description: 'Минорных единиц базовой валюты на 1 единицу котируемой'),
                    new OA\Property(property: 'rateDate', type: 'string', format: 'date', example: '2026-09-25'),
                ],
                required: ['currency', 'baseCurrency', 'rate'],
            ),
        ),
        responses: [
            new OA\Response(response: 201, description: 'Курс сохранён', content: new OA\JsonContent(ref: '#/components/schemas/SuccessResponse')),
            new OA\Response(response: 422, description: 'Ошибка валидации', content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
        ],
        security: [['bearerAuth' => []]],
    )]
    public function create(ServerRequestInterface $request): ResponseInterface
    {
        /** @var array<string, mixed> $data */
        $data = is_array($request->getParsedBody()) ? $request->getParsedBody() : [];

        $result = $this->validator->validate($data, [
            'currency' => [new Required(), new StringValue(), new Regex(self::ISO_4217_PATTERN), new Length(exactly: 3)],
            'baseCurrency' => [new Required(), new StringValue(), new Regex(self::ISO_4217_PATTERN), new Length(exactly: 3)],
            'rate' => [new Required(), new Integer(min: 1)],
            'rateDate' => [new Date(format: 'php:Y-m-d', skipOnEmpty: true)],
        ]);

        if (!$result->isValid()) {
            return $this->responseFactory->failValidation($result);
        }

        try {
            $rate = $this->currencyService->saveManualRate(
                (string) $data['currency'],
                (string) $data['baseCurrency'],
                (int) $data['rate'],
                $this->parseDate(isset($data['rateDate']) ? (string) $data['rateDate'] : null)
                    ?? new DateTimeImmutable('today', new DateTimeZone('UTC')),
            );
        } catch (CurrencyRateNotAvailableException $exception) {
            return $this->responseFactory->fail(
                $exception->getMessage(),
                $exception->toErrorData(),
                httpCode: Status::UNPROCESSABLE_ENTITY,
            );
        }

        $presented = (new CurrencyRatePresenter())->present($rate);

        return $this->responseFactory
            ->success($presented)
            ->withStatus(Status::CREATED);
    }

    #[OA\Patch(
        path: '/currency/rates/{id}',
        summary: 'Изменить курс вручную',
        tags: ['Currency'],
        requestBody: new OA\RequestBody(
            required: true,
            content: new OA\JsonContent(
                properties: [
                    new OA\Property(property: 'rate', type: 'integer', example: 9300),
                    new OA\Property(property: 'rateDate', type: 'string', format: 'date', example: '2026-09-25'),
                ],
            ),
        ),
        responses: [
            new OA\Response(response: 200, description: 'Курс обновлён', content: new OA\JsonContent(ref: '#/components/schemas/SuccessResponse')),
            new OA\Response(response: 404, description: 'Курс не найден', content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
            new OA\Response(response: 422, description: 'Ошибка валидации', content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
        ],
        security: [['bearerAuth' => []]],
    )]
    public function update(#[RouteArgument] int $id, ServerRequestInterface $request): ResponseInterface
    {
        /** @var array<string, mixed> $data */
        $data = is_array($request->getParsedBody()) ? $request->getParsedBody() : [];

        $result = $this->validator->validate($data, [
            'rate' => [new Required(), new Integer(min: 1)],
            'rateDate' => [new Date(format: 'php:Y-m-d', skipOnEmpty: true)],
        ]);

        if (!$result->isValid()) {
            return $this->responseFactory->failValidation($result);
        }

        try {
            $rate = $this->currencyService->updateManualRate(
                $id,
                (int) $data['rate'],
                $this->parseDate(isset($data['rateDate']) ? (string) $data['rateDate'] : null),
            );
        } catch (CurrencyRateNotFoundException) {
            return $this->responseFactory->notFound('Currency rate not found.');
        } catch (CurrencyRateNotAvailableException $exception) {
            return $this->responseFactory->fail(
                $exception->getMessage(),
                $exception->toErrorData(),
                httpCode: Status::UNPROCESSABLE_ENTITY,
            );
        }

        return $this->responseFactory->success((new CurrencyRatePresenter())->present($rate));
    }

    #[OA\Delete(
        path: '/currency/rates/{id}',
        summary: 'Удалить курс',
        tags: ['Currency'],
        responses: [
            new OA\Response(response: 200, description: 'Курс удалён', content: new OA\JsonContent(ref: '#/components/schemas/SuccessResponse')),
            new OA\Response(response: 404, description: 'Курс не найден', content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
        ],
        security: [['bearerAuth' => []]],
    )]
    public function delete(#[RouteArgument] int $id): ResponseInterface
    {
        try {
            $this->currencyService->deleteRate($id);
        } catch (CurrencyRateNotFoundException) {
            return $this->responseFactory->notFound('Currency rate not found.');
        }

        return $this->responseFactory->success();
    }

    #[OA\Post(
        path: '/currency/rates/import',
        summary: 'Импортировать курсы ЦБ РФ',
        tags: ['Currency'],
        requestBody: new OA\RequestBody(
            required: false,
            content: new OA\JsonContent(
                properties: [
                    new OA\Property(property: 'date', type: 'string', format: 'date', example: '2026-09-25'),
                ],
            ),
        ),
        responses: [
            new OA\Response(response: 200, description: 'Результат импорта курсов', content: new OA\JsonContent(ref: '#/components/schemas/SuccessResponse')),
            new OA\Response(response: 422, description: 'Ошибка валидации', content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
            new OA\Response(response: 502, description: 'ЦБ РФ недоступен или вернул некорректный ответ', content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
        ],
        security: [['bearerAuth' => []]],
    )]
    public function import(ServerRequestInterface $request): ResponseInterface
    {
        /** @var array<string, mixed> $data */
        $data = is_array($request->getParsedBody()) ? $request->getParsedBody() : [];

        $result = $this->validator->validate($data, [
            'date' => [new Date(format: 'php:Y-m-d', skipOnEmpty: true)],
        ]);

        if (!$result->isValid()) {
            return $this->responseFactory->failValidation($result);
        }

        $date = $this->parseDate(isset($data['date']) ? (string) $data['date'] : null)
            ?? new DateTimeImmutable('today', new DateTimeZone('UTC'));

        try {
            $resultData = $this->currencyService->importCbrRates($date);
        } catch (CurrencyImportFailedException $exception) {
            return $this->responseFactory->fail(
                $exception->getMessage(),
                httpCode: Status::BAD_GATEWAY,
            );
        } catch (CurrencyValidationException $exception) {
            return $this->responseFactory->fail(
                $exception->getMessage(),
                httpCode: Status::UNPROCESSABLE_ENTITY,
            );
        }

        return $this->responseFactory->success($resultData);
    }

    private function parseDate(?string $value): ?DateTimeImmutable
    {
        if ($value === null || $value === '') {
            return null;
        }

        return DateTimeImmutable::createFromFormat('!Y-m-d', $value, new DateTimeZone('UTC')) ?: null;
    }
}

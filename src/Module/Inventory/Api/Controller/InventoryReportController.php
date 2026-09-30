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

namespace App\Module\Inventory\Api\Controller;

use App\Api\Shared\ResponseFactory;
use App\Module\Inventory\Domain\Exception\WarehouseNotFoundException;
use App\Module\Inventory\Domain\Service\StockServiceInterface;
use DateTimeImmutable;
use DateTimeZone;
use OpenApi\Attributes as OA;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Yiisoft\Validator\Rule\Date\Date;
use Yiisoft\Validator\Rule\Integer;
use Yiisoft\Validator\ValidatorInterface;

/**
 * Отчёт по складу живёт в модуле Inventory (путь /reports/* — как у календаря
 * платежей), чтобы модуль Report не зависел от Inventory: маршрут называется
 * `stock/inventory-valuation` и выдаётся роли manager по префиксу `stock`.
 */
final readonly class InventoryReportController
{
    public function __construct(
        private StockServiceInterface $stockService,
        private ValidatorInterface $validator,
        private ResponseFactory $responseFactory,
    ) {
    }

    #[OA\Get(
        path: '/reports/inventory-valuation',
        summary: 'Оценка запасов: количество, средняя себестоимость, стоимость остатков',
        description: 'Метод скользящего среднего (moving average): приход добавляет стоимость по входной цене, '
            . 'расход и инвентаризация уменьшают её пропорционально остатку. У товара нет валюты — '
            . 'суммы в рублях (копейки), параметр baseCurrency не применяется.',
        tags: ['Inventory'],
        parameters: [
            new OA\Parameter(name: 'warehouseId', in: 'query', required: false, schema: new OA\Schema(type: 'integer'), description: 'Оценка одного склада'),
            new OA\Parameter(name: 'asOf', in: 'query', required: false, schema: new OA\Schema(type: 'string', format: 'date'), description: 'Дата оценки (по умолчанию — сегодня)'),
        ],
        responses: [
            new OA\Response(response: 200, description: 'Итоги оценки и разбивка по товарам'),
            new OA\Response(response: 404, description: 'Склад не найден', content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
            new OA\Response(response: 422, description: 'Ошибки валидации', content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
        ],
    )]
    public function valuation(ServerRequestInterface $request): ResponseInterface
    {
        $query = $request->getQueryParams();

        $result = $this->validator->validate($query, [
            'warehouseId' => [new Integer(min: 1, skipOnEmpty: true)],
            'asOf' => [new Date(format: 'php:Y-m-d', skipOnEmpty: true)],
        ]);

        if (!$result->isValid()) {
            return $this->responseFactory->failValidation($result);
        }

        try {
            $valuation = $this->stockService->getValuation(
                isset($query['warehouseId']) ? (int) $query['warehouseId'] : null,
                isset($query['asOf']) && $query['asOf'] !== ''
                    ? new DateTimeImmutable((string) $query['asOf'], new DateTimeZone('UTC'))
                    : null,
            );
        } catch (WarehouseNotFoundException $e) {
            return $this->responseFactory->notFound($e->getMessage());
        }

        return $this->responseFactory->success($valuation->toArray());
    }
}

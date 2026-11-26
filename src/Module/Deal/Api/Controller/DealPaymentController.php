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

namespace App\Module\Deal\Api\Controller;

use App\Api\Shared\ResponseFactory;
use App\Module\Deal\Api\DealApiExceptionMapper;
use App\Module\Deal\Api\Presenter\DealPaymentsPresenter;
use App\Module\Deal\Domain\Service\DealPaymentServiceInterface;
use OpenApi\Attributes as OA;
use Psr\Http\Message\ResponseInterface;
use Yiisoft\Router\HydratorAttribute\RouteArgument;

final readonly class DealPaymentController
{
    public function __construct(
        private DealPaymentServiceInterface $payments,
        private DealPaymentsPresenter $presenter,
        private ResponseFactory $responseFactory,
        private DealApiExceptionMapper $errors,
    ) {
    }

    #[OA\Get(
        path: '/deals/{id}/payments',
        summary: 'Платежи сделки',
        description: 'Все платежи по счетам сделки и итоги: сумма сделки, оплачено, осталось.',
        tags: ['Deal'],
        parameters: [
            new OA\Parameter(name: 'id', in: 'path', required: true, schema: new OA\Schema(type: 'integer')),
        ],
        responses: [
            new OA\Response(response: 200, description: 'Платежи и итоги оплаты'),
            new OA\Response(response: 404, description: 'Сделка не найдена'),
        ],
    )]
    public function index(#[RouteArgument] int $id): ResponseInterface
    {
        try {
            $result = $this->payments->getPayments($id);
        } catch (\Throwable $exception) {
            return $this->errors->toResponse($exception);
        }

        return $this->responseFactory->success($result, $this->presenter);
    }
}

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

namespace App\Module\Bizon365\Api\Controller;

use App\Api\Shared\Presenter\CollectionPresenter;
use App\Api\Shared\ResponseFactory;
use App\Module\Bizon365\Api\Presenter\Bizon365OrderPresenter;
use App\Module\Bizon365\Api\Presenter\Bizon365ViewerPresenter;
use App\Module\Bizon365\Api\Presenter\Bizon365WebinarPresenter;
use App\Module\Bizon365\Domain\Repository\Bizon365OrderRepositoryInterface;
use App\Module\Bizon365\Domain\Repository\Bizon365ViewerRepositoryInterface;
use App\Module\Bizon365\Domain\Repository\Bizon365WebinarRepositoryInterface;
use App\Module\Bizon365\Domain\Service\Bizon365CounterpartyMetricsInterface;
use App\Shared\Api\Pagination\PaginationParams;
use DateTimeImmutable;
use Exception;
use OpenApi\Attributes as OA;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Yiisoft\Router\HydratorAttribute\RouteArgument;

use function array_slice;
use function is_numeric;
use function is_string;
use function trim;

final readonly class Bizon365ReportController
{
    public function __construct(
        private Bizon365WebinarRepositoryInterface $webinars,
        private Bizon365ViewerRepositoryInterface $viewers,
        private Bizon365OrderRepositoryInterface $orders,
        private Bizon365CounterpartyMetricsInterface $metrics,
        private Bizon365WebinarPresenter $webinarPresenter,
        private Bizon365ViewerPresenter $viewerPresenter,
        private Bizon365OrderPresenter $orderPresenter,
        private ResponseFactory $responseFactory,
    ) {
    }

    #[OA\Get(
        path: '/bizon365/webinars',
        summary: 'Вебинары Bizon365',
        tags: ['Bizon365'],
        responses: [new OA\Response(response: 200, description: 'Список вебинаров')],
    )]
    public function webinars(ServerRequestInterface $request): ResponseInterface
    {
        $query = $request->getQueryParams();
        $params = PaginationParams::fromQuery($query);
        $type = isset($query['type']) && is_string($query['type']) ? trim($query['type']) : null;
        $from = $this->date($query['from'] ?? null);
        $to = $this->date($query['to'] ?? null);

        return $this->responseFactory->paginated(
            $this->webinars->page($type === '' ? null : $type, $from, $to, $params),
            $this->webinarPresenter,
        );
    }

    #[OA\Get(
        path: '/bizon365/webinars/{id}/viewers',
        summary: 'Зрители вебинара Bizon365',
        tags: ['Bizon365'],
        responses: [
            new OA\Response(response: 200, description: 'Список зрителей'),
            new OA\Response(response: 404, description: 'Вебинар не найден'),
        ],
    )]
    public function viewers(ServerRequestInterface $request, #[RouteArgument] int $id): ResponseInterface
    {
        if ($this->webinars->findById($id) === null) {
            return $this->responseFactory->notFound('Вебинар Bizon365 #' . $id . ' не найден.');
        }

        return $this->responseFactory->paginated(
            $this->viewers->pageByWebinar($id, PaginationParams::fromQuery($request->getQueryParams())),
            $this->viewerPresenter,
        );
    }

    #[OA\Get(
        path: '/bizon365/orders',
        summary: 'Заказы Bizon365',
        tags: ['Bizon365'],
        responses: [new OA\Response(response: 200, description: 'Список заказов')],
    )]
    public function orders(ServerRequestInterface $request): ResponseInterface
    {
        $query = $request->getQueryParams();
        $counterpartyId = null;
        if (isset($query['counterpartyId']) && is_numeric($query['counterpartyId'])) {
            $counterpartyId = (int) $query['counterpartyId'];
        }

        return $this->responseFactory->paginated(
            $this->orders->page(
                $counterpartyId,
                $this->date($query['from'] ?? null),
                $this->date($query['to'] ?? null),
                PaginationParams::fromQuery($query),
            ),
            $this->orderPresenter,
        );
    }

    #[OA\Get(
        path: '/bizon365/counterparty/{id}',
        summary: 'Активность контрагента в Bizon365',
        tags: ['Bizon365'],
        responses: [new OA\Response(response: 200, description: 'Активность')],
    )]
    public function counterparty(#[RouteArgument] int $id): ResponseInterface
    {
        $viewerPresenter = new CollectionPresenter($this->viewerPresenter);
        $orderPresenter = new CollectionPresenter($this->orderPresenter);

        return $this->responseFactory->success([
            'activity' => $this->metrics->forCounterparty($id),
            'viewers' => $viewerPresenter->present(array_slice($this->viewers->findByCounterparty($id), 0, 10)),
            'orders' => $orderPresenter->present(array_slice($this->orders->findByCounterparty($id), 0, 10)),
        ]);
    }

    private function date(mixed $value): ?DateTimeImmutable
    {
        if (!is_string($value) || trim($value) === '') {
            return null;
        }

        try {
            return new DateTimeImmutable($value);
        } catch (Exception) {
            return null;
        }
    }
}

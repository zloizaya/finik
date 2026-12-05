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

namespace App\Module\Salebot\Api\Controller;

use App\Api\Shared\ResponseFactory;
use App\Module\Salebot\Api\Presenter\SalebotClientPresenter;
use App\Module\Salebot\Api\Presenter\SalebotMessagePresenter;
use App\Module\Salebot\Domain\Exception\SalebotException;
use App\Module\Salebot\Domain\Exception\SalebotNotFoundException;
use App\Module\Salebot\Domain\Service\SalebotClientServiceInterface;
use App\Module\Salebot\Domain\Service\SalebotCounterpartyMetricsInterface;
use App\Module\Salebot\Domain\Service\SalebotMessageServiceInterface;
use App\Shared\Api\Pagination\PaginationParams;
use OpenApi\Attributes as OA;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Yiisoft\Http\Status;
use Yiisoft\Router\HydratorAttribute\RouteArgument;

use function array_map;
use function is_array;
use function is_string;
use function max;
use function min;
use function trim;

final readonly class SalebotClientController
{
    public function __construct(
        private SalebotClientServiceInterface $clients,
        private SalebotMessageServiceInterface $messages,
        private SalebotCounterpartyMetricsInterface $metrics,
        private SalebotClientPresenter $clientPresenter,
        private SalebotMessagePresenter $messagePresenter,
        private ResponseFactory $responseFactory,
    ) {
    }

    #[OA\Get(
        path: '/salebot/clients',
        summary: 'Клиенты Salebot',
        tags: ['Salebot'],
        responses: [new OA\Response(response: 200, description: 'Список клиентов')],
    )]
    public function index(ServerRequestInterface $request): ResponseInterface
    {
        $query = $request->getQueryParams();
        $params = PaginationParams::fromQuery($query);
        $search = isset($query['search']) && is_string($query['search']) ? trim($query['search']) : null;
        $unmatched = null;
        if (isset($query['unmatched']) && is_string($query['unmatched'])) {
            if ($query['unmatched'] === 'true') {
                $unmatched = true;
            } elseif ($query['unmatched'] === 'false') {
                $unmatched = false;
            }
        }

        return $this->responseFactory->paginated(
            $this->clients->page($search, $unmatched, $params),
            $this->clientPresenter,
        );
    }

    #[OA\Get(
        path: '/salebot/clients/{id}/messages',
        summary: 'История сообщений клиента Salebot',
        tags: ['Salebot'],
        responses: [
            new OA\Response(response: 200, description: 'Сообщения'),
            new OA\Response(response: 404, description: 'Клиент не найден'),
        ],
    )]
    public function messages(ServerRequestInterface $request, #[RouteArgument] int $id): ResponseInterface
    {
        try {
            $this->clients->get($id);
        } catch (SalebotNotFoundException $exception) {
            return $this->responseFactory->notFound($exception->getMessage());
        }

        $params = PaginationParams::fromQuery($request->getQueryParams());

        return $this->responseFactory->paginated(
            $this->messages->paginate($id, $params),
            $this->messagePresenter,
        );
    }

    #[OA\Post(
        path: '/salebot/clients/{id}/send-message',
        summary: 'Отправить сообщение клиенту Salebot',
        tags: ['Salebot'],
        responses: [
            new OA\Response(response: 201, description: 'Сообщение отправлено'),
            new OA\Response(response: 404, description: 'Клиент не найден'),
            new OA\Response(response: 422, description: 'Ошибка отправки'),
        ],
    )]
    public function send(ServerRequestInterface $request, #[RouteArgument] int $id): ResponseInterface
    {
        $body = $request->getParsedBody();
        $rawText = is_array($body) ? ($body['text'] ?? null) : null;
        $text = is_string($rawText) ? trim($rawText) : '';
        if ($text === '') {
            return $this->responseFactory->fail('Field "text" is required.', httpCode: Status::UNPROCESSABLE_ENTITY);
        }

        try {
            $message = $this->messages->send($id, $text);
        } catch (SalebotNotFoundException $exception) {
            return $this->responseFactory->notFound($exception->getMessage());
        } catch (SalebotException $exception) {
            return $this->responseFactory->fail($exception->getMessage(), httpCode: Status::UNPROCESSABLE_ENTITY);
        }

        return $this->responseFactory
            ->success($message, $this->messagePresenter)
            ->withStatus(Status::CREATED);
    }

    #[OA\Get(
        path: '/salebot/counterparties/{id}',
        summary: 'Salebot-клиенты и сообщения контрагента',
        tags: ['Salebot'],
        responses: [new OA\Response(response: 200, description: 'Состояние интеграции по контрагенту')],
    )]
    public function counterparty(#[RouteArgument] int $id): ResponseInterface
    {
        $clients = $this->clients->listForCounterparty($id);
        $items = [];
        foreach ($clients as $client) {
            $clientId = $client->getId();
            $recent = $clientId === null ? [] : $this->messages->recent($clientId, 20);
            $items[] = [
                'client' => $this->clientPresenter->present($client),
                'messages' => array_map($this->messagePresenter->present(...), $recent),
            ];
        }

        return $this->responseFactory->success([
            'metrics' => $this->metrics->forCounterparty($id),
            'clients' => $items,
        ]);
    }

    #[OA\Post(
        path: '/salebot/sync/clients',
        summary: 'Синхронизировать клиентов из Salebot',
        tags: ['Salebot'],
        responses: [
            new OA\Response(response: 200, description: 'Синхронизация выполнена'),
            new OA\Response(response: 422, description: 'Ошибка Salebot'),
        ],
    )]
    public function sync(ServerRequestInterface $request): ResponseInterface
    {
        $body = $request->getParsedBody();
        $data = is_array($body) ? $body : [];
        $afterId = isset($data['afterId']) && is_string($data['afterId']) ? $data['afterId'] : null;
        $limit = isset($data['limit']) ? (int) $data['limit'] : 500;
        $maxPages = isset($data['maxPages']) ? (int) $data['maxPages'] : 20;

        try {
            $pages = $this->clients->syncClients($afterId, max(1, min(500, $limit)), max(1, min(100, $maxPages)));
        } catch (SalebotException $exception) {
            return $this->responseFactory->fail($exception->getMessage(), httpCode: Status::UNPROCESSABLE_ENTITY);
        }

        return $this->responseFactory->success([
            'pages' => $pages,
            'syncedAt' => (new \DateTimeImmutable())->format(DATE_ATOM),
        ]);
    }
}

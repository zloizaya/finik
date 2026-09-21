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

namespace App\Module\SberCorrespondent\Api\Controller;

use App\Api\Shared\Presenter\CollectionPresenter;
use App\Api\Shared\ResponseFactory;
use App\Module\SberCorrespondent\Api\Presenter\SberCorrespondentPresenter;
use App\Module\SberCorrespondent\Domain\Exception\SberCorrespondentSyncException;
use App\Module\SberCorrespondent\Domain\Service\SberCorrespondentSyncServiceInterface;
use OpenApi\Attributes as OA;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Yiisoft\Http\Status;
use Yiisoft\Router\HydratorAttribute\RouteArgument;
use Yiisoft\Validator\Rule\IntegerValue;
use Yiisoft\Validator\Rule\Length;
use Yiisoft\Validator\Rule\StringValue;

use function is_scalar;

final readonly class SberCorrespondentController
{
    private const DEFAULT_LIMIT = 100;
    private const MAX_LIMIT = 1000;

    public function __construct(
        private SberCorrespondentSyncServiceInterface $syncService,
        private ResponseFactory $responseFactory,
    ) {
    }

    #[OA\Post(
        path: '/sber/correspondents/sync',
        summary: 'Синхронизация справочника контрагентов из SberAPI',
        tags: ['Sber'],
        responses: [
            new OA\Response(response: 200, description: 'Результат синхронизации'),
            new OA\Response(response: 400, description: 'Ошибка запроса к Sber', content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
        ],
    )]
    public function sync(): ResponseInterface
    {
        try {
            $result = $this->syncService->syncCorrespondents();
        } catch (SberCorrespondentSyncException $e) {
            return $this->responseFactory->fail(
                $e->getMessage(),
                httpCode: Status::BAD_REQUEST,
            );
        }

        return $this->responseFactory->success($result->toArray());
    }

    #[OA\Get(
        path: '/sber/correspondents',
        summary: 'Список контрагентов из справочника',
        tags: ['Sber'],
        parameters: [
            new OA\Parameter(name: 'search', in: 'query', required: false, schema: new OA\Schema(type: 'string'), description: 'Поиск по name/inn/account_number'),
            new OA\Parameter(name: 'limit', in: 'query', required: false, schema: new OA\Schema(type: 'integer', default: 100), description: 'Лимит (макс. 1000)'),
            new OA\Parameter(name: 'offset', in: 'query', required: false, schema: new OA\Schema(type: 'integer', default: 0), description: 'Смещение'),
        ],
        responses: [
            new OA\Response(response: 200, description: 'Список контрагентов'),
            new OA\Response(response: 422, description: 'Ошибка валидации query', content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
        ],
    )]
    public function index(ServerRequestInterface $request): ResponseInterface
    {
        $query = $request->getQueryParams();

        $search = '';
        if (isset($query['search']) && is_scalar($query['search']) && trim((string) $query['search']) !== '') {
            $search = trim((string) $query['search']);
        }

        $limit = $this->parseInt($query['limit'] ?? null, self::DEFAULT_LIMIT);
        $offset = $this->parseInt($query['offset'] ?? null, 0);

        if ($limit < 1 || $limit > self::MAX_LIMIT || $offset < 0) {
            return $this->responseFactory->fail(
                'Invalid pagination parameters.',
                httpCode: Status::UNPROCESSABLE_ENTITY,
            );
        }

        $correspondents = $this->syncService->search($search, $limit, $offset);

        return $this->responseFactory->success(
            $correspondents,
            new CollectionPresenter(new SberCorrespondentPresenter()),
        );
    }

    #[OA\Get(
        path: '/sber/correspondents/{id}',
        summary: 'Детали контрагента',
        tags: ['Sber'],
        parameters: [
            new OA\Parameter(name: 'id', in: 'path', required: true, schema: new OA\Schema(type: 'integer'), description: 'ID контрагента'),
        ],
        responses: [
            new OA\Response(response: 200, description: 'Контрагент найден'),
            new OA\Response(response: 404, description: 'Контрагент не найден', content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
        ],
    )]
    public function view(#[RouteArgument] int $id): ResponseInterface
    {
        $correspondent = $this->syncService->findById($id);

        if ($correspondent === null) {
            return $this->responseFactory->notFound('Sber correspondent not found.');
        }

        return $this->responseFactory->success($correspondent, new SberCorrespondentPresenter());
    }

    private function parseInt(mixed $value, int $default): int
    {
        if ($value === null || $value === '') {
            return $default;
        }

        return is_scalar($value) && (string) (int) $value === (string) $value ? (int) $value : -1;
    }
}
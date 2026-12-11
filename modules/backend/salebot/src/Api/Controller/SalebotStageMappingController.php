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

use App\Api\Shared\Presenter\CollectionPresenter;
use App\Api\Shared\ResponseFactory;
use App\Module\Salebot\Api\Presenter\SalebotStageMappingPresenter;
use App\Module\Salebot\Domain\Service\SalebotStageMappingServiceInterface;
use InvalidArgumentException;
use OpenApi\Attributes as OA;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Yiisoft\Http\Status;
use Yiisoft\Router\HydratorAttribute\RouteArgument;

use function is_array;

final readonly class SalebotStageMappingController
{
    public function __construct(
        private SalebotStageMappingServiceInterface $service,
        private SalebotStageMappingPresenter $presenter,
        private ResponseFactory $responseFactory,
    ) {
    }

    #[OA\Get(
        path: '/salebot/stage-mappings',
        summary: 'Маппинг этапов Salebot → Finik',
        tags: ['Salebot'],
        responses: [new OA\Response(response: 200, description: 'Список маппингов')],
    )]
    public function index(): ResponseInterface
    {
        return $this->responseFactory->success(
            $this->service->list(),
            new CollectionPresenter($this->presenter),
        );
    }

    #[OA\Patch(
        path: '/salebot/stage-mappings/{id}',
        summary: 'Назначить этап Finik для этапа Salebot',
        tags: ['Salebot'],
        responses: [
            new OA\Response(response: 200, description: 'Маппинг обновлён'),
            new OA\Response(response: 422, description: 'Ошибка валидации'),
        ],
    )]
    public function update(ServerRequestInterface $request, #[RouteArgument] int $id): ResponseInterface
    {
        $body = $request->getParsedBody();
        $data = is_array($body) ? $body : [];
        $pipelineId = isset($data['pipelineId']) ? (int) $data['pipelineId'] : 0;
        $stageId = isset($data['stageId']) ? (int) $data['stageId'] : 0;
        if ($pipelineId < 1 || $stageId < 1) {
            return $this->responseFactory->fail(
                'Fields "pipelineId" and "stageId" are required.',
                httpCode: Status::UNPROCESSABLE_ENTITY,
            );
        }

        try {
            $mapping = $this->service->link($id, $pipelineId, $stageId);
        } catch (InvalidArgumentException $exception) {
            return $this->responseFactory->fail($exception->getMessage(), httpCode: Status::UNPROCESSABLE_ENTITY);
        }

        return $this->responseFactory->success($mapping, $this->presenter);
    }

    #[OA\Delete(
        path: '/salebot/stage-mappings/{id}',
        summary: 'Удалить маппинг этапа Salebot',
        tags: ['Salebot'],
        responses: [new OA\Response(response: 200, description: 'Маппинг удалён')],
    )]
    public function delete(#[RouteArgument] int $id): ResponseInterface
    {
        try {
            $this->service->delete($id);
        } catch (InvalidArgumentException $exception) {
            return $this->responseFactory->notFound($exception->getMessage());
        }

        return $this->responseFactory->success();
    }
}

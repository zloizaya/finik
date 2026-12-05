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

namespace App\Module\Imbox\Api\Controller;

use App\Api\Shared\Presenter\CollectionPresenter;
use App\Api\Shared\ResponseFactory;
use App\Module\Imbox\Api\Presenter\ImboxParticipantPresenter;
use App\Module\Imbox\Api\Service\ImboxAccessScopeFactory;
use App\Module\Imbox\Application\Service\ImboxServiceInterface;
use App\Module\Imbox\Domain\Exception\ImboxException;
use OpenApi\Attributes as OA;
use Psr\Http\Message\ResponseInterface;
use Yiisoft\Router\HydratorAttribute\RouteArgument;

final readonly class ImboxParticipantController
{
    public function __construct(
        private ImboxServiceInterface $service,
        private ImboxAccessScopeFactory $scopeFactory,
        private ImboxParticipantPresenter $presenter,
        private ResponseFactory $responseFactory,
    ) {
    }

    #[OA\Get(
        path: '/imbox/conversations/{id}/participants',
        summary: 'Участники беседы',
        tags: ['Imbox'],
        responses: [new OA\Response(response: 200, description: 'Участники беседы')],
    )]
    public function index(#[RouteArgument] int $id): ResponseInterface
    {
        try {
            $participants = $this->service->getParticipants(
                $id,
                $this->scopeFactory->forCurrentUser(),
            );
        } catch (ImboxException $exception) {
            return $this->responseFactory->fail(
                $exception->getMessage(),
                httpCode: $exception->getHttpStatusCode(),
            );
        }

        return $this->responseFactory->success(
            $participants,
            new CollectionPresenter($this->presenter),
        );
    }
}

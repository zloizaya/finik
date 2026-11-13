<?php

declare(strict_types=1);

/*
 * Finik — система управленческого финансового учёта
 * Copyright (C) 2026 zloizaya (Sergey Demin) <imperka24@yandex.ru>
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace App\Module\Contact\Api\Controller;

use App\Api\Shared\ResponseFactory;
use App\Module\Contact\Api\Presenter\ContactFeedPresenter;
use App\Module\Contact\Domain\Exception\ContactNotFoundException;
use App\Module\Contact\Domain\Service\ContactActivityServiceInterface;
use OpenApi\Attributes as OA;
use Psr\Http\Message\ResponseInterface;
use Yiisoft\Router\HydratorAttribute\RouteArgument;

final readonly class ContactFeedController
{
    public function __construct(
        private ContactActivityServiceInterface $service,
        private ResponseFactory $responseFactory,
        private ContactFeedPresenter $presenter,
    ) {
    }

    #[OA\Get(
        path: '/contacts/{id}/feed',
        summary: 'Лента контакта',
        description: 'Комментарии и счётчики связанных задач, сделок и документов.',
        tags: ['Contact'],
        parameters: [
            new OA\Parameter(name: 'id', in: 'path', required: true, schema: new OA\Schema(type: 'integer')),
        ],
        responses: [
            new OA\Response(response: 200, description: 'Лента контакта'),
            new OA\Response(response: 404, description: 'Контакт не найден'),
        ],
    )]
    public function view(#[RouteArgument] int $id): ResponseInterface
    {
        try {
            $feed = $this->service->getFeed($id);
        } catch (ContactNotFoundException $exception) {
            return $this->responseFactory->notFound($exception->getMessage());
        }

        return $this->responseFactory->success($feed, $this->presenter);
    }
}

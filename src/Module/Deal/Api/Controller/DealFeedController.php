<?php

declare(strict_types=1);

namespace App\Module\Deal\Api\Controller;

use App\Api\Shared\ResponseFactory;
use App\Module\Deal\Api\DealApiExceptionMapper;
use App\Module\Deal\Api\Presenter\DealFeedPresenter;
use App\Module\Deal\Application\Service\DealActivityServiceInterface;
use OpenApi\Attributes as OA;
use Psr\Http\Message\ResponseInterface;
use Yiisoft\Router\HydratorAttribute\RouteArgument;

final readonly class DealFeedController
{
    public function __construct(
        private DealActivityServiceInterface $service,
        private ResponseFactory $responseFactory,
        private DealFeedPresenter $presenter,
        private DealApiExceptionMapper $errors,
    ) {}

    #[OA\Get(
        path: '/deals/{id}/feed',
        summary: 'Лента сделки',
        description: 'Задачи, документы, счета, комментарии и проводки с counts.',
        tags: ['Deal'],
        parameters: [
            new OA\Parameter(name: 'id', in: 'path', required: true, schema: new OA\Schema(type: 'integer')),
        ],
        responses: [
            new OA\Response(response: 200, description: 'Лента сделки'),
            new OA\Response(response: 404, description: 'Сделка не найдена'),
        ],
    )]
    public function index(#[RouteArgument] int $id): ResponseInterface
    {
        try {
            $feed = $this->service->getFeed($id);
        } catch (\Throwable $exception) {
            return $this->errors->toResponse($exception);
        }

        return $this->responseFactory->success($feed, $this->presenter);
    }
}

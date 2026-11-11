<?php

declare(strict_types=1);

namespace App\Module\Accounting\Api\Controller;

use App\Api\Shared\Presenter\CollectionPresenter;
use App\Api\Shared\ResponseFactory;
use App\Module\Accounting\Api\AccountingApiExceptionMapper;
use App\Module\Accounting\Api\Presenter\AccountingPeriodPresenter;
use App\Module\Accounting\Domain\Service\AccountingPeriodServiceInterface;
use App\Shared\CurrentUser\CurrentUserIdHolder;
use OpenApi\Attributes as OA;
use Psr\Http\Message\ResponseInterface;
use Yiisoft\Router\HydratorAttribute\RouteArgument;

/**
 * Учётные периоды: список, закрытие и повторное открытие.
 */
final readonly class AccountingPeriodController
{
    public function __construct(
        private AccountingPeriodServiceInterface $service,
        private CurrentUserIdHolder $currentUser,
        private ResponseFactory $responseFactory,
        private AccountingPeriodPresenter $presenter,
        private AccountingApiExceptionMapper $errors,
    ) {}

    #[OA\Get(
        path: '/accounting/periods',
        summary: 'Список учётных периодов',
        tags: ['Accounting'],
        responses: [
            new OA\Response(response: 200, description: 'Периоды', content: new OA\JsonContent(ref: '#/components/schemas/SuccessResponse')),
            new OA\Response(response: 401, description: 'Требуется аутентификация', content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
            new OA\Response(response: 403, description: 'Доступ запрещён', content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
        ],
        security: [['bearerAuth' => []]],
    )]
    public function index(): ResponseInterface
    {
        return $this->responseFactory->success(
            $this->service->findAll(),
            new CollectionPresenter($this->presenter),
        );
    }

    #[OA\Post(
        path: '/accounting/periods/{id}/close',
        summary: 'Закрыть учётный период',
        description: '409, если в периоде остались черновики или failed-проводки.',
        tags: ['Accounting'],
        parameters: [
            new OA\Parameter(name: 'id', in: 'path', required: true, schema: new OA\Schema(type: 'integer')),
        ],
        responses: [
            new OA\Response(response: 200, description: 'Период закрыт', content: new OA\JsonContent(ref: '#/components/schemas/SuccessResponse')),
            new OA\Response(response: 404, description: 'Период не найден', content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
            new OA\Response(response: 409, description: 'В периоде есть непроведённые проводки', content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
        ],
        security: [['bearerAuth' => []]],
    )]
    public function close(#[RouteArgument] int $id): ResponseInterface
    {
        try {
            $period = $this->service->close($id, $this->currentUser->get());
        } catch (\Throwable $exception) {
            return $this->errors->toResponse($exception);
        }

        return $this->responseFactory->success($period, $this->presenter);
    }

    #[OA\Post(
        path: '/accounting/periods/{id}/reopen',
        summary: 'Открыть учётный период повторно',
        tags: ['Accounting'],
        parameters: [
            new OA\Parameter(name: 'id', in: 'path', required: true, schema: new OA\Schema(type: 'integer')),
        ],
        responses: [
            new OA\Response(response: 200, description: 'Период открыт', content: new OA\JsonContent(ref: '#/components/schemas/SuccessResponse')),
            new OA\Response(response: 404, description: 'Период не найден', content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
        ],
        security: [['bearerAuth' => []]],
    )]
    public function reopen(#[RouteArgument] int $id): ResponseInterface
    {
        try {
            $period = $this->service->reopen($id, $this->currentUser->get());
        } catch (\Throwable $exception) {
            return $this->errors->toResponse($exception);
        }

        return $this->responseFactory->success($period, $this->presenter);
    }
}

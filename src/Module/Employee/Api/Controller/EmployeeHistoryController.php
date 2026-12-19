<?php

declare(strict_types=1);

namespace App\Module\Employee\Api\Controller;

use App\Api\Shared\ResponseFactory;
use App\Module\Employee\Domain\Service\EmployeeHistoryServiceInterface;
use App\Module\Payroll\Domain\Exception\EmployeeNotFoundException;
use OpenApi\Attributes as OA;
use Psr\Http\Message\ResponseInterface;
use Yiisoft\Router\HydratorAttribute\RouteArgument;

final readonly class EmployeeHistoryController
{
    public function __construct(
        private EmployeeHistoryServiceInterface $history,
        private ResponseFactory $responseFactory,
    ) {
    }

    #[OA\Get(path: '/employees/{id}/history', summary: 'История кадровых событий сотрудника', tags: ['Employee History'], responses: [
        new OA\Response(response: 200, description: 'Список событий'),
        new OA\Response(response: 401, description: 'Не авторизован'),
        new OA\Response(response: 403, description: 'Нет доступа'),
        new OA\Response(response: 404, description: 'Сотрудник не найден'),
    ])]
    public function index(#[RouteArgument] int $id): ResponseInterface
    {
        try {
            return $this->responseFactory->success($this->history->findForEmployee($id));
        } catch (EmployeeNotFoundException $e) {
            return $this->responseFactory->notFound($e->getMessage());
        }
    }
}

<?php

declare(strict_types=1);

namespace App\Module\Employee\Api\Controller;

use App\Api\Shared\ResponseFactory;
use App\Module\Employee\Domain\Service\StaffingServiceInterface;
use OpenApi\Attributes as OA;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Yiisoft\Validator\Rule\Integer;
use Yiisoft\Validator\ValidatorInterface;

final readonly class StaffingController
{
    public function __construct(
        private StaffingServiceInterface $service,
        private ValidatorInterface $validator,
        private ResponseFactory $responseFactory,
    ) {
    }

    #[OA\Get(path: '/staffing/coverage', summary: 'Укомплектованность штатного расписания', tags: ['Staffing'], responses: [
        new OA\Response(response: 200, description: 'Строки coverage по должностям и итоги'),
        new OA\Response(response: 401, description: 'Не авторизован'),
        new OA\Response(response: 403, description: 'Нет доступа'),
        new OA\Response(response: 422, description: 'Ошибка валидации'),
    ])]
    public function coverage(ServerRequestInterface $request): ResponseInterface
    {
        $query = $request->getQueryParams();
        $result = $this->validator->validate($query, [
            'departmentId' => [new Integer(min: 1, skipOnEmpty: true)],
        ]);
        if (!$result->isValid()) {
            return $this->responseFactory->failValidation($result);
        }

        return $this->responseFactory->success($this->service->coverage(
            isset($query['departmentId']) ? (int) $query['departmentId'] : null,
        ));
    }
}

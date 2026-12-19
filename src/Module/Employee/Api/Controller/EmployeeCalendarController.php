<?php

declare(strict_types=1);

namespace App\Module\Employee\Api\Controller;

use App\Api\Shared\ResponseFactory;
use App\Module\Employee\Domain\Service\EmployeeCalendarServiceInterface;
use InvalidArgumentException;
use OpenApi\Attributes as OA;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Yiisoft\Http\Status;
use Yiisoft\Validator\Rule\Date\Date;
use Yiisoft\Validator\Rule\Required;
use Yiisoft\Validator\ValidatorInterface;

use function is_string;

final readonly class EmployeeCalendarController
{
    public function __construct(
        private EmployeeCalendarServiceInterface $service,
        private ValidatorInterface $validator,
        private ResponseFactory $responseFactory,
    ) {
    }

    #[OA\Get(
        path: '/employees/calendar',
        summary: 'Календарь кадровых событий',
        description: 'Дни рождения, годовщины, окончание испытательного срока и договоров, '
            . 'истекающие документы/сертификаты/согласия и отсутствия за период (даты включительно).',
        tags: ['Employee'],
        parameters: [
            new OA\Parameter(
                name: 'from',
                in: 'query',
                required: true,
                schema: new OA\Schema(type: 'string', format: 'date'),
            ),
            new OA\Parameter(
                name: 'to',
                in: 'query',
                required: true,
                schema: new OA\Schema(type: 'string', format: 'date'),
            ),
            new OA\Parameter(
                name: 'types',
                in: 'query',
                description: 'Список типов через запятую: birthday, work_anniversary, probation_end, '
                    . 'contract_end, document_expiring, certification_expiring, consent_expiring, absence. '
                    . 'Без параметра — все типы.',
                schema: new OA\Schema(type: 'string'),
            ),
        ],
        responses: [
            new OA\Response(
                response: 200,
                description: 'События календаря: {events: [{date, type, employeeId, employeeName, title, meta}]}',
            ),
            new OA\Response(
                response: 401,
                description: 'Не авторизован',
                content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse'),
            ),
            new OA\Response(
                response: 403,
                description: 'Доступ запрещён',
                content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse'),
            ),
            new OA\Response(
                response: 422,
                description: 'Ошибка валидации дат/диапазона/типов',
                content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse'),
            ),
        ],
    )]
    public function index(ServerRequestInterface $request): ResponseInterface
    {
        $query = $request->getQueryParams();
        $result = $this->validator->validate($query, [
            'from' => [new Required(), new Date(format: 'php:Y-m-d')],
            'to' => [new Required(), new Date(format: 'php:Y-m-d')],
        ]);
        if (!$result->isValid()) {
            return $this->responseFactory->failValidation($result);
        }

        $types = $query['types'] ?? null;
        if ($types !== null && !is_string($types)) {
            return $this->responseFactory->fail(
                'types: must be a comma-separated string.',
                httpCode: Status::UNPROCESSABLE_ENTITY,
            );
        }

        try {
            $events = $this->service->events(
                (string) $query['from'],
                (string) $query['to'],
                $types,
            );
        } catch (InvalidArgumentException $exception) {
            return $this->responseFactory->fail(
                $exception->getMessage(),
                httpCode: Status::UNPROCESSABLE_ENTITY,
            );
        }

        return $this->responseFactory->success(['events' => $events]);
    }
}

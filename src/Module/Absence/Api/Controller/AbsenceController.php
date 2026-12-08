<?php

declare(strict_types=1);

namespace App\Module\Absence\Api\Controller;

use App\Api\Shared\Presenter\CollectionPresenter;
use App\Api\Shared\ResponseFactory;
use App\Module\Absence\Api\Presenter\AbsenceEmployeePresenter;
use App\Module\Absence\Api\Presenter\AbsencePresenter;
use App\Module\Absence\Api\Request\AbsenceInput;
use App\Module\Absence\Domain\Exception\AbsenceNotFoundException;
use App\Module\Absence\Domain\Exception\AbsenceOverlapException;
use App\Module\Absence\Domain\Exception\AbsenceTypeNotFoundException;
use App\Module\Absence\Domain\Repository\AbsenceTypeRepositoryInterface;
use App\Module\Absence\Domain\Service\AbsenceServiceInterface;
use App\Module\Auth\Domain\Repository\UserRepositoryInterface;
use App\Module\Payroll\Domain\Repository\EmployeeRepositoryInterface;
use App\Shared\CurrentUser\CurrentUserIdHolder;
use InvalidArgumentException;
use OpenApi\Attributes as OA;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Yiisoft\DataResponse\ResponseFactory\DataResponseFactoryInterface;
use Yiisoft\Http\Status;
use Yiisoft\Router\HydratorAttribute\RouteArgument;
use Yiisoft\Validator\Rule\Date\Date;
use Yiisoft\Validator\Rule\Integer;
use Yiisoft\Validator\Rule\Required;
use Yiisoft\Validator\ValidatorInterface;

use function is_array;
use function is_string;

final readonly class AbsenceController
{
    public function __construct(
        private AbsenceServiceInterface $service,
        private UserRepositoryInterface $users,
        private EmployeeRepositoryInterface $employees,
        private AbsenceTypeRepositoryInterface $absenceTypes,
        private AbsenceEmployeePresenter $employeePresenter,
        private CurrentUserIdHolder $currentUser,
        private ValidatorInterface $validator,
        private ResponseFactory $responseFactory,
        private DataResponseFactoryInterface $dataResponseFactory,
    ) {}

    #[OA\Get(
        path: '/absences',
        summary: 'Список отсутствий',
        description: 'Пересекающиеся с периодом записи. Удалённые отсутствия не возвращаются.',
        tags: ['Absence'],
        parameters: [
            new OA\Parameter(name: 'from', in: 'query', schema: new OA\Schema(type: 'string', format: 'date')),
            new OA\Parameter(name: 'to', in: 'query', schema: new OA\Schema(type: 'string', format: 'date')),
            new OA\Parameter(name: 'employeeId', in: 'query', schema: new OA\Schema(type: 'integer')),
            new OA\Parameter(name: 'typeId', in: 'query', schema: new OA\Schema(type: 'integer')),
        ],
        responses: [
            new OA\Response(response: 200, description: 'Отсутствия'),
            new OA\Response(response: 422, description: 'Ошибка валидации'),
        ],
    )]
    public function index(ServerRequestInterface $request): ResponseInterface
    {
        /** @var array<string, mixed> $query */
        $query = $request->getQueryParams();
        $result = $this->validator->validate($query, [
            'from' => [new Date(format: 'php:Y-m-d', skipOnEmpty: true)],
            'to' => [new Date(format: 'php:Y-m-d', skipOnEmpty: true)],
            'employeeId' => [new Integer(min: 1, skipOnEmpty: true)],
            'typeId' => [new Integer(min: 1, skipOnEmpty: true)],
        ]);
        if (!$result->isValid()) {
            return $this->responseFactory->failValidation($result);
        }

        $filters = [
            'from' => $this->stringOrNull($query['from'] ?? null),
            'to' => $this->stringOrNull($query['to'] ?? null),
            'employeeId' => $this->intOrNull($query['employeeId'] ?? null),
            'typeId' => $this->intOrNull($query['typeId'] ?? null),
        ];

        try {
            return $this->responseFactory->success(
                $this->service->findAll($filters),
                new CollectionPresenter($this->presenter()),
            );
        } catch (InvalidArgumentException $exception) {
            return $this->responseFactory->fail($exception->getMessage(), httpCode: Status::UNPROCESSABLE_ENTITY);
        }
    }

    #[OA\Get(
        path: '/absences/calendar',
        summary: 'Календарь отсутствий',
        description: 'Все дни каждой записи в запрошенном диапазоне, даты включительно.',
        tags: ['Absence'],
        parameters: [
            new OA\Parameter(name: 'from', in: 'query', required: true, schema: new OA\Schema(type: 'string', format: 'date')),
            new OA\Parameter(name: 'to', in: 'query', required: true, schema: new OA\Schema(type: 'string', format: 'date')),
        ],
        responses: [
            new OA\Response(response: 200, description: '{from, to, employees, days}'),
            new OA\Response(response: 422, description: 'Ошибка валидации'),
        ],
    )]
    public function calendar(ServerRequestInterface $request): ResponseInterface
    {
        /** @var array<string, mixed> $query */
        $query = $request->getQueryParams();
        $result = $this->validator->validate($query, [
            'from' => [new Required(), new Date(format: 'php:Y-m-d')],
            'to' => [new Required(), new Date(format: 'php:Y-m-d')],
        ]);
        if (!$result->isValid()) {
            return $this->responseFactory->failValidation($result);
        }

        try {
            $calendar = $this->service->calendar(
                (string) $query['from'],
                (string) $query['to'],
            );
        } catch (InvalidArgumentException $exception) {
            return $this->responseFactory->fail($exception->getMessage(), httpCode: Status::UNPROCESSABLE_ENTITY);
        }

        return $this->responseFactory->success($calendar);
    }

    #[OA\Get(
        path: '/absences/employees',
        summary: 'Сотрудники для календаря отсутствий',
        description: 'Справочник `employees`, включая сотрудников без системного пользователя. Admin-only `GET /users` не требуется.',
        tags: ['Absence'],
        responses: [
            new OA\Response(response: 200, description: 'Список сотрудников'),
        ],
    )]
    public function employees(): ResponseInterface
    {
        return $this->responseFactory->success(array_map(
            fn(array $employee): array => $this->employeePresenter->present($employee),
            $this->service->employees(),
        ));
    }

    #[OA\Post(
        path: '/absences',
        summary: 'Создать отсутствие',
        tags: ['Absence'],
        responses: [
            new OA\Response(response: 201, description: 'Отсутствие создано'),
            new OA\Response(response: 404, description: 'Тип отсутствия не найден'),
            new OA\Response(response: 409, description: 'Пересечение с другим отсутствием'),
            new OA\Response(response: 422, description: 'Ошибка валидации'),
        ],
    )]
    public function create(ServerRequestInterface $request): ResponseInterface
    {
        $body = $request->getParsedBody();
        if (!is_array($body)) {
            return $this->responseFactory->fail('body: Invalid JSON body.');
        }

        $data = AbsenceInput::normalize($body);
        $result = $this->validator->validate($data, AbsenceInput::createRules());
        if (!$result->isValid()) {
            return $this->responseFactory->failValidation($result);
        }
        $rangeError = $this->rangeError($data);
        if ($rangeError !== null) {
            return $this->responseFactory->fail($rangeError, httpCode: Status::UNPROCESSABLE_ENTITY);
        }

        try {
            $absence = $this->service->create(AbsenceInput::createPayload($data), $this->currentUser->get());
        } catch (AbsenceOverlapException $exception) {
            return $this->overlapResponse($exception);
        } catch (AbsenceTypeNotFoundException $exception) {
            return $this->responseFactory->notFound($exception->getMessage());
        } catch (InvalidArgumentException $exception) {
            return $this->responseFactory->fail($exception->getMessage(), httpCode: Status::UNPROCESSABLE_ENTITY);
        }

        return $this->responseFactory
            ->success($absence, $this->presenter())
            ->withStatus(Status::CREATED);
    }

    #[OA\Patch(
        path: '/absences/{id}',
        summary: 'Обновить отсутствие',
        tags: ['Absence'],
        parameters: [
            new OA\Parameter(name: 'id', in: 'path', required: true, schema: new OA\Schema(type: 'integer')),
        ],
        responses: [
            new OA\Response(response: 200, description: 'Отсутствие обновлено'),
            new OA\Response(response: 404, description: 'Отсутствие или тип не найдены'),
            new OA\Response(response: 409, description: 'Пересечение с другим отсутствием'),
            new OA\Response(response: 422, description: 'Ошибка валидации'),
        ],
    )]
    public function update(ServerRequestInterface $request, #[RouteArgument] int $id): ResponseInterface
    {
        $body = $request->getParsedBody();
        $data = is_array($body) ? AbsenceInput::normalize($body) : [];
        if ($data === []) {
            return $this->responseFactory->fail(
                'body: Request body must contain at least one field.',
                httpCode: Status::UNPROCESSABLE_ENTITY,
            );
        }

        $result = $this->validator->validate($data, AbsenceInput::updateRules($data));
        if (!$result->isValid()) {
            return $this->responseFactory->failValidation($result);
        }
        $rangeError = $this->rangeError($data);
        if ($rangeError !== null) {
            return $this->responseFactory->fail($rangeError, httpCode: Status::UNPROCESSABLE_ENTITY);
        }

        try {
            $absence = $this->service->update($id, AbsenceInput::updatePayload($data), $this->currentUser->get());
        } catch (AbsenceNotFoundException $exception) {
            return $this->responseFactory->notFound($exception->getMessage());
        } catch (AbsenceOverlapException $exception) {
            return $this->overlapResponse($exception);
        } catch (AbsenceTypeNotFoundException $exception) {
            return $this->responseFactory->notFound($exception->getMessage());
        } catch (InvalidArgumentException $exception) {
            return $this->responseFactory->fail($exception->getMessage(), httpCode: Status::UNPROCESSABLE_ENTITY);
        }

        return $this->responseFactory->success($absence, $this->presenter());
    }

    #[OA\Delete(
        path: '/absences/{id}',
        summary: 'Удалить отсутствие (мягко)',
        tags: ['Absence'],
        parameters: [
            new OA\Parameter(name: 'id', in: 'path', required: true, schema: new OA\Schema(type: 'integer')),
        ],
        responses: [
            new OA\Response(response: 200, description: 'Отсутствие удалено'),
            new OA\Response(response: 404, description: 'Отсутствие не найдено'),
        ],
    )]
    public function delete(#[RouteArgument] int $id): ResponseInterface
    {
        try {
            $this->service->delete($id, $this->currentUser->get());
        } catch (AbsenceNotFoundException $exception) {
            return $this->responseFactory->notFound($exception->getMessage());
        }

        return $this->responseFactory->success(['deleted' => true]);
    }

    private function presenter(): AbsencePresenter
    {
        // Презентер кэширует справочники в рамках запроса; создаём его здесь,
        // а не держим в контейнере FrankenPHP-воркера.
        return new AbsencePresenter($this->users, $this->employees, $this->absenceTypes);
    }

    private function overlapResponse(AbsenceOverlapException $exception): ResponseInterface
    {
        $conflict = $exception->getConflict();

        return $this->dataResponseFactory
            ->createResponse([
                'error' => [
                    'code' => 'ABSENCE_OVERLAP',
                    'message' => $exception->getMessage(),
                    'conflict' => [
                        'id' => $conflict->getId(),
                        'employeeId' => $conflict->getEmployeeId(),
                        'employeeName' => $this->employees->findById($conflict->getEmployeeId())?->getFullName(),
                        'typeId' => $conflict->getTypeId(),
                        'typeName' => $exception->getTypeName(),
                        'startDate' => $conflict->getStartDate()->format('Y-m-d'),
                        'endDate' => $conflict->getEndDate()->format('Y-m-d'),
                    ],
                ],
            ])
            ->withStatus(Status::CONFLICT);
    }

    /**
     * @param array<array-key, mixed> $data
     */
    private function rangeError(array $data): ?string
    {
        if (!isset($data['startDate'], $data['endDate'])) {
            return null;
        }
        if (!is_string($data['startDate']) || !is_string($data['endDate'])) {
            return null;
        }

        return $data['startDate'] > $data['endDate']
            ? 'Дата начала не может быть позже даты окончания.'
            : null;
    }

    private function stringOrNull(mixed $value): ?string
    {
        return is_string($value) && $value !== '' ? $value : null;
    }

    private function intOrNull(mixed $value): ?int
    {
        if ($value === null || $value === '') {
            return null;
        }

        return (int) $value;
    }
}

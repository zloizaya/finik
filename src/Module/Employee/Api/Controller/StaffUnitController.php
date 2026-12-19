<?php

declare(strict_types=1);

namespace App\Module\Employee\Api\Controller;

use App\Api\Shared\ResponseFactory;
use App\Module\Employee\Domain\Exception\StaffPositionNotFoundException;
use App\Module\Employee\Domain\Exception\StaffUnitConflictException;
use App\Module\Employee\Domain\Exception\StaffUnitNotFoundException;
use App\Module\Employee\Domain\Service\StaffingServiceInterface;
use App\Module\Payroll\Domain\Exception\EmployeeNotFoundException;
use App\Shared\CurrentUser\CurrentUserIdHolder;
use InvalidArgumentException;
use OpenApi\Attributes as OA;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Yiisoft\Http\Status;
use Yiisoft\Router\HydratorAttribute\RouteArgument;
use Yiisoft\Validator\Rule\BooleanValue;
use Yiisoft\Validator\Rule\Date\Date;
use Yiisoft\Validator\Rule\Integer;
use Yiisoft\Validator\Rule\Regex;
use Yiisoft\Validator\Rule\Required;
use Yiisoft\Validator\ValidatorInterface;

use function array_key_exists;
use function is_array;

final readonly class StaffUnitController
{
    public function __construct(
        private StaffingServiceInterface $service,
        private CurrentUserIdHolder $currentUser,
        private ValidatorInterface $validator,
        private ResponseFactory $responseFactory,
    ) {
    }

    #[OA\Get(path: '/staff-units', summary: 'Штатные единицы', tags: ['Staffing'], responses: [
        new OA\Response(response: 200, description: 'Список единиц'),
        new OA\Response(response: 401, description: 'Не авторизован'),
        new OA\Response(response: 403, description: 'Нет доступа'),
        new OA\Response(response: 422, description: 'Ошибка валидации'),
    ])]
    public function index(ServerRequestInterface $request): ResponseInterface
    {
        $query = $request->getQueryParams();
        $result = $this->validator->validate($query, [
            'positionId' => [new Integer(min: 1, skipOnEmpty: true)],
            'employeeId' => [new Integer(min: 1, skipOnEmpty: true)],
            'activeOnly' => [new BooleanValue(skipOnEmpty: true)],
        ]);
        if (!$result->isValid()) {
            return $this->responseFactory->failValidation($result);
        }

        return $this->responseFactory->success($this->service->findUnits(
            isset($query['positionId']) ? (int) $query['positionId'] : null,
            isset($query['employeeId']) ? (int) $query['employeeId'] : null,
            isset($query['activeOnly']) && (bool) $query['activeOnly'],
        ));
    }

    #[OA\Get(path: '/staff-units/{id}', summary: 'Штатная единица', tags: ['Staffing'], responses: [
        new OA\Response(response: 200, description: 'Единица'),
        new OA\Response(response: 401, description: 'Не авторизован'),
        new OA\Response(response: 403, description: 'Нет доступа'),
        new OA\Response(response: 404, description: 'Не найдено'),
    ])]
    public function view(#[RouteArgument] int $id): ResponseInterface
    {
        try {
            return $this->responseFactory->success($this->service->findUnit($id));
        } catch (StaffUnitNotFoundException $e) {
            return $this->responseFactory->notFound($e->getMessage());
        }
    }

    #[OA\Post(path: '/staff-units', summary: 'Создать/назначить штатную единицу', tags: ['Staffing'], responses: [
        new OA\Response(response: 201, description: 'Создана'),
        new OA\Response(response: 401, description: 'Не авторизован'),
        new OA\Response(response: 403, description: 'Нет доступа'),
        new OA\Response(response: 404, description: 'Должность/сотрудник не найдены'),
        new OA\Response(response: 409, description: 'У сотрудника уже есть активная единица'),
        new OA\Response(response: 422, description: 'Ошибка валидации'),
    ])]
    public function create(ServerRequestInterface $request): ResponseInterface
    {
        $data = $this->body($request);
        $rules = [
            'positionId' => [new Required(), new Integer(min: 1)],
            'startDate' => [new Required(), new Date(format: 'php:Y-m-d')],
        ];
        if (array_key_exists('employeeId', $data) && $data['employeeId'] !== null) {
            $rules['employeeId'] = [new Integer(min: 1)];
        }
        if (array_key_exists('endDate', $data) && $data['endDate'] !== null && $data['endDate'] !== '') {
            $rules['endDate'] = [new Date(format: 'php:Y-m-d')];
        }
        if (array_key_exists('rate', $data)) {
            $rules['rate'] = [new Regex('/^\\d{1,2}(\\.\\d{1,2})?$/')];
        }
        if (array_key_exists('salaryKopecks', $data)) {
            $rules['salaryKopecks'] = [new Integer(min: 0)];
        }
        $result = $this->validator->validate($data, $rules);
        if (!$result->isValid()) {
            return $this->responseFactory->failValidation($result);
        }
        try {
            $unit = $this->service->createUnit($data, $this->currentUser->get());
        } catch (StaffPositionNotFoundException | EmployeeNotFoundException $e) {
            return $this->responseFactory->notFound($e->getMessage());
        } catch (StaffUnitConflictException $e) {
            return $this->responseFactory->fail($e->getMessage(), httpCode: Status::CONFLICT);
        } catch (InvalidArgumentException $e) {
            return $this->responseFactory->fail($e->getMessage(), httpCode: Status::UNPROCESSABLE_ENTITY);
        }

        return $this->responseFactory->success($unit)->withStatus(Status::CREATED);
    }

    #[OA\Patch(path: '/staff-units/{id}', summary: 'Изменить штатную единицу', tags: ['Staffing'], responses: [
        new OA\Response(response: 200, description: 'Изменена'),
        new OA\Response(response: 401, description: 'Не авторизован'),
        new OA\Response(response: 403, description: 'Нет доступа'),
        new OA\Response(response: 404, description: 'Не найдено'),
        new OA\Response(response: 409, description: 'Конфликт активных единиц'),
        new OA\Response(response: 422, description: 'Ошибка валидации'),
    ])]
    public function update(ServerRequestInterface $request, #[RouteArgument] int $id): ResponseInterface
    {
        $data = $this->body($request);
        $rules = [];
        foreach (['positionId', 'employeeId'] as $field) {
            if (array_key_exists($field, $data) && $data[$field] !== null) {
                $rules[$field] = [new Integer(min: 1)];
            }
        }
        foreach (['startDate', 'endDate'] as $field) {
            if (array_key_exists($field, $data) && $data[$field] !== null && $data[$field] !== '') {
                $rules[$field] = [new Date(format: 'php:Y-m-d')];
            }
        }
        if (array_key_exists('rate', $data)) {
            $rules['rate'] = [new Regex('/^\\d{1,2}(\\.\\d{1,2})?$/')];
        }
        if (array_key_exists('salaryKopecks', $data)) {
            $rules['salaryKopecks'] = [new Integer(min: 0)];
        }
        if ($rules === []) {
            return $this->responseFactory->fail('No fields to update.', httpCode: Status::UNPROCESSABLE_ENTITY);
        }
        $result = $this->validator->validate($data, $rules);
        if (!$result->isValid()) {
            return $this->responseFactory->failValidation($result);
        }
        try {
            $unit = $this->service->updateUnit($id, $data, $this->currentUser->get());
        } catch (StaffUnitNotFoundException | StaffPositionNotFoundException | EmployeeNotFoundException $e) {
            return $this->responseFactory->notFound($e->getMessage());
        } catch (StaffUnitConflictException $e) {
            return $this->responseFactory->fail($e->getMessage(), httpCode: Status::CONFLICT);
        } catch (InvalidArgumentException $e) {
            return $this->responseFactory->fail($e->getMessage(), httpCode: Status::UNPROCESSABLE_ENTITY);
        }

        return $this->responseFactory->success($unit);
    }

    #[OA\Delete(path: '/staff-units/{id}', summary: 'Удалить штатную единицу', tags: ['Staffing'], responses: [
        new OA\Response(response: 200, description: 'Удалена'),
        new OA\Response(response: 401, description: 'Не авторизован'),
        new OA\Response(response: 403, description: 'Нет доступа'),
        new OA\Response(response: 404, description: 'Не найдено'),
    ])]
    public function delete(#[RouteArgument] int $id): ResponseInterface
    {
        try {
            $this->service->deleteUnit($id, $this->currentUser->get());
        } catch (StaffUnitNotFoundException $e) {
            return $this->responseFactory->notFound($e->getMessage());
        }

        return $this->responseFactory->success(['deleted' => true]);
    }

    #[OA\Post(path: '/staff-units/{id}/release', summary: 'Освободить штатную единицу', tags: ['Staffing'], responses: [
        new OA\Response(response: 200, description: 'Освобождена'),
        new OA\Response(response: 401, description: 'Не авторизован'),
        new OA\Response(response: 403, description: 'Нет доступа'),
        new OA\Response(response: 404, description: 'Не найдено'),
        new OA\Response(response: 422, description: 'Ошибка валидации'),
    ])]
    public function release(ServerRequestInterface $request, #[RouteArgument] int $id): ResponseInterface
    {
        $data = $this->body($request);
        if (array_key_exists('endDate', $data) && $data['endDate'] !== null && $data['endDate'] !== '') {
            $result = $this->validator->validate($data, ['endDate' => [new Date(format: 'php:Y-m-d')]]);
            if (!$result->isValid()) {
                return $this->responseFactory->failValidation($result);
            }
        }
        try {
            $unit = $this->service->releaseUnit(
                $id,
                isset($data['endDate']) && $data['endDate'] !== '' ? (string) $data['endDate'] : null,
                $this->currentUser->get(),
            );
        } catch (StaffUnitNotFoundException $e) {
            return $this->responseFactory->notFound($e->getMessage());
        } catch (InvalidArgumentException $e) {
            return $this->responseFactory->fail($e->getMessage(), httpCode: Status::UNPROCESSABLE_ENTITY);
        }

        return $this->responseFactory->success($unit);
    }

    /** @return array<string, mixed> */
    private function body(ServerRequestInterface $request): array
    {
        $body = $request->getParsedBody();

        return is_array($body) ? $body : [];
    }
}

<?php

declare(strict_types=1);

namespace App\Module\Employee\Api\Controller;

use App\Api\Shared\ResponseFactory;
use App\Module\Employee\Domain\Enum\StaffPositionStatus;
use App\Module\Employee\Domain\Exception\StaffPositionConflictException;
use App\Module\Employee\Domain\Exception\StaffPositionInUseException;
use App\Module\Employee\Domain\Exception\StaffPositionNotFoundException;
use App\Module\Employee\Domain\Service\StaffingServiceInterface;
use App\Shared\CurrentUser\CurrentUserIdHolder;
use InvalidArgumentException;
use OpenApi\Attributes as OA;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Yiisoft\Http\Status;
use Yiisoft\Router\HydratorAttribute\RouteArgument;
use Yiisoft\Validator\Rule\BooleanValue;
use Yiisoft\Validator\Rule\In;
use Yiisoft\Validator\Rule\Integer;
use Yiisoft\Validator\Rule\Regex;
use Yiisoft\Validator\Rule\Required;
use Yiisoft\Validator\Rule\StringValue;
use Yiisoft\Validator\ValidatorInterface;

use function array_key_exists;
use function is_array;

final readonly class StaffPositionController
{
    public function __construct(
        private StaffingServiceInterface $service,
        private CurrentUserIdHolder $currentUser,
        private ValidatorInterface $validator,
        private ResponseFactory $responseFactory,
    ) {
    }

    #[OA\Get(path: '/staff-positions', summary: 'Штатные должности', tags: ['Staffing'], responses: [
        new OA\Response(response: 200, description: 'Список должностей'),
        new OA\Response(response: 401, description: 'Не авторизован'),
        new OA\Response(response: 403, description: 'Нет доступа'),
        new OA\Response(response: 422, description: 'Ошибка валидации'),
    ])]
    public function index(ServerRequestInterface $request): ResponseInterface
    {
        $query = $request->getQueryParams();
        $result = $this->validator->validate($query, [
            'activeOnly' => [new BooleanValue(skipOnEmpty: true)],
            'departmentId' => [new Integer(min: 1, skipOnEmpty: true)],
        ]);
        if (!$result->isValid()) {
            return $this->responseFactory->failValidation($result);
        }

        return $this->responseFactory->success($this->service->findPositions(
            isset($query['activeOnly']) && (bool) $query['activeOnly'],
            isset($query['departmentId']) ? (int) $query['departmentId'] : null,
        ));
    }

    #[OA\Get(path: '/staff-positions/{id}', summary: 'Штатная должность', tags: ['Staffing'], responses: [
        new OA\Response(response: 200, description: 'Должность'),
        new OA\Response(response: 401, description: 'Не авторизован'),
        new OA\Response(response: 403, description: 'Нет доступа'),
        new OA\Response(response: 404, description: 'Не найдено'),
    ])]
    public function view(#[RouteArgument] int $id): ResponseInterface
    {
        try {
            return $this->responseFactory->success($this->service->findPosition($id));
        } catch (StaffPositionNotFoundException $e) {
            return $this->responseFactory->notFound($e->getMessage());
        }
    }

    #[OA\Post(path: '/staff-positions', summary: 'Создать штатную должность', tags: ['Staffing'], responses: [
        new OA\Response(response: 201, description: 'Создана'),
        new OA\Response(response: 401, description: 'Не авторизован'),
        new OA\Response(response: 403, description: 'Нет доступа'),
        new OA\Response(response: 409, description: 'Код уже используется'),
        new OA\Response(response: 422, description: 'Ошибка валидации'),
    ])]
    public function create(ServerRequestInterface $request): ResponseInterface
    {
        $data = $this->body($request);
        $rules = [
            'name' => [new Required(), new StringValue()],
            'code' => [new Required(), new StringValue()],
        ];
        if (array_key_exists('rate', $data) && $data['rate'] !== null) {
            $rules['rate'] = [new StringValue(), new Regex('/^\\d{1,2}(\\.\\d{1,2})?$/')];
        }
        $result = $this->validator->validate($data, $rules + $this->optionalRules($data));
        if (!$result->isValid()) {
            return $this->responseFactory->failValidation($result);
        }
        try {
            $position = $this->service->createPosition($data, $this->currentUser->get());
        } catch (StaffPositionConflictException $e) {
            return $this->responseFactory->fail($e->getMessage(), httpCode: Status::CONFLICT);
        } catch (InvalidArgumentException $e) {
            return $this->responseFactory->fail($e->getMessage(), httpCode: Status::UNPROCESSABLE_ENTITY);
        }

        return $this->responseFactory->success($position)->withStatus(Status::CREATED);
    }

    #[OA\Patch(path: '/staff-positions/{id}', summary: 'Изменить/архивировать должность', tags: ['Staffing'], responses: [
        new OA\Response(response: 200, description: 'Изменена'),
        new OA\Response(response: 401, description: 'Не авторизован'),
        new OA\Response(response: 403, description: 'Нет доступа'),
        new OA\Response(response: 404, description: 'Не найдено'),
        new OA\Response(response: 409, description: 'Дубликат кода'),
        new OA\Response(response: 422, description: 'Ошибка валидации'),
    ])]
    public function update(ServerRequestInterface $request, #[RouteArgument] int $id): ResponseInterface
    {
        $data = $this->body($request);
        $rules = [];
        if (array_key_exists('name', $data)) {
            $rules['name'] = [new StringValue()];
        }
        if (array_key_exists('code', $data)) {
            $rules['code'] = [new StringValue()];
        }
        if (array_key_exists('rate', $data)) {
            $rules['rate'] = [new Regex('/^\\d{1,2}(\\.\\d{1,2})?$/')];
        }
        if (array_key_exists('status', $data)) {
            $rules['status'] = [new In(StaffPositionStatus::values())];
        }
        if (array_key_exists('departmentId', $data) && $data['departmentId'] !== null) {
            $rules['departmentId'] = [new Integer(min: 1)];
        }
        foreach (['salaryMinKopecks', 'salaryMaxKopecks', 'sortOrder'] as $field) {
            if (array_key_exists($field, $data)) {
                $rules[$field] = [new Integer(min: 0)];
            }
        }
        if ($rules === []) {
            return $this->responseFactory->fail('No fields to update.', httpCode: Status::UNPROCESSABLE_ENTITY);
        }
        $result = $this->validator->validate($data, $rules);
        if (!$result->isValid()) {
            return $this->responseFactory->failValidation($result);
        }
        try {
            $position = $this->service->updatePosition($id, $data, $this->currentUser->get());
        } catch (StaffPositionNotFoundException $e) {
            return $this->responseFactory->notFound($e->getMessage());
        } catch (StaffPositionConflictException $e) {
            return $this->responseFactory->fail($e->getMessage(), httpCode: Status::CONFLICT);
        } catch (InvalidArgumentException $e) {
            return $this->responseFactory->fail($e->getMessage(), httpCode: Status::UNPROCESSABLE_ENTITY);
        }

        return $this->responseFactory->success($position);
    }

    #[OA\Delete(path: '/staff-positions/{id}', summary: 'Удалить неиспользуемую должность', tags: ['Staffing'], responses: [
        new OA\Response(response: 200, description: 'Удалена'),
        new OA\Response(response: 401, description: 'Не авторизован'),
        new OA\Response(response: 403, description: 'Нет доступа'),
        new OA\Response(response: 404, description: 'Не найдено'),
        new OA\Response(response: 409, description: 'Должность используется (usageCount)'),
    ])]
    public function delete(#[RouteArgument] int $id): ResponseInterface
    {
        try {
            $this->service->deletePosition($id, $this->currentUser->get());
        } catch (StaffPositionNotFoundException $e) {
            return $this->responseFactory->notFound($e->getMessage());
        } catch (StaffPositionInUseException $e) {
            return $this->responseFactory->fail($e->getMessage(), ['usageCount' => $e->getUsageCount()], httpCode: Status::CONFLICT);
        }

        return $this->responseFactory->success(['deleted' => true]);
    }

    /** @return array<string, mixed> */
    private function body(ServerRequestInterface $request): array
    {
        $body = $request->getParsedBody();

        return is_array($body) ? $body : [];
    }

    /** @param array<string, mixed> $data @return array<string, list<object>> */
    private function optionalRules(array $data): array
    {
        $rules = [];
        if (array_key_exists('departmentId', $data) && $data['departmentId'] !== null) {
            $rules['departmentId'] = [new Integer(min: 1)];
        }
        foreach (['salaryMinKopecks', 'salaryMaxKopecks', 'sortOrder'] as $field) {
            if (array_key_exists($field, $data)) {
                $rules[$field] = [new Integer(min: 0)];
            }
        }
        if (array_key_exists('status', $data)) {
            $rules['status'] = [new In(StaffPositionStatus::values())];
        }

        return $rules;
    }
}

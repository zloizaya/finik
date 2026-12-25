<?php

declare(strict_types=1);

namespace App\Module\Employee\Api\Controller;

use App\Api\Shared\ResponseFactory;
use App\Module\Employee\Domain\Entity\EmploymentContract;
use App\Module\Employee\Domain\Enum\EmploymentContractStatus;
use App\Module\Employee\Domain\Enum\EmploymentContractType;
use App\Module\Employee\Domain\Exception\EmploymentContractConflictException;
use App\Module\Employee\Domain\Exception\EmploymentContractNotFoundException;
use App\Module\Employee\Domain\Exception\EmploymentContractAmendmentNotFoundException;
use App\Module\Employee\Domain\Exception\HrOrderConflictException;
use App\Module\Employee\Domain\Exception\HrOrderNotFoundException;
use App\Module\Employee\Domain\Service\EmploymentContractServiceInterface;
use App\Module\Payroll\Domain\Exception\EmployeeNotFoundException;
use App\Shared\CurrentUser\CurrentUserIdHolder;
use InvalidArgumentException;
use OpenApi\Attributes as OA;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Yiisoft\Http\Status;
use Yiisoft\Router\HydratorAttribute\RouteArgument;
use Yiisoft\Validator\Rule\Date\Date;
use Yiisoft\Validator\Rule\In;
use Yiisoft\Validator\Rule\Integer;
use Yiisoft\Validator\Rule\Required;
use Yiisoft\Validator\Rule\StringValue;
use Yiisoft\Validator\ValidatorInterface;

use function array_key_exists;
use function array_values;
use function is_array;
use function is_string;

final readonly class EmploymentContractController
{
    public function __construct(
        private EmploymentContractServiceInterface $service,
        private CurrentUserIdHolder $currentUser,
        private ValidatorInterface $validator,
        private ResponseFactory $responseFactory,
    ) {
    }

    #[OA\Get(path: '/employees/{id}/contracts', summary: 'Договоры сотрудника', tags: ['Employee Contracts'], responses: [
        new OA\Response(response: 200, description: 'Список договоров'),
        new OA\Response(response: 401, description: 'Не авторизован'),
        new OA\Response(response: 403, description: 'Нет доступа'),
        new OA\Response(response: 404, description: 'Сотрудник не найден'),
    ])]
    public function index(#[RouteArgument] int $id): ResponseInterface
    {
        try {
            return $this->responseFactory->success($this->service->findContracts($id));
        } catch (EmployeeNotFoundException $e) {
            return $this->responseFactory->notFound($e->getMessage());
        }
    }

    #[OA\Get(path: '/employees/{id}/contracts/{contractId}', summary: 'Договор сотрудника', tags: ['Employee Contracts'], responses: [
        new OA\Response(response: 200, description: 'Договор'),
        new OA\Response(response: 401, description: 'Не авторизован'),
        new OA\Response(response: 403, description: 'Нет доступа'),
        new OA\Response(response: 404, description: 'Не найдено'),
    ])]
    public function view(#[RouteArgument] int $id, #[RouteArgument] int $contractId): ResponseInterface
    {
        try {
            return $this->responseFactory->success($this->service->findContract($id, $contractId));
        } catch (EmployeeNotFoundException | EmploymentContractNotFoundException $e) {
            return $this->responseFactory->notFound($e->getMessage());
        }
    }

    #[OA\Post(path: '/employees/{id}/contracts', summary: 'Создать договор', tags: ['Employee Contracts'], responses: [
        new OA\Response(response: 201, description: 'Создан'),
        new OA\Response(response: 401, description: 'Не авторизован'),
        new OA\Response(response: 403, description: 'Нет доступа'),
        new OA\Response(response: 404, description: 'Сотрудник или приказ не найдены'),
        new OA\Response(response: 409, description: 'Уже есть активный основной договор'),
        new OA\Response(response: 422, description: 'Ошибка валидации'),
    ])]
    public function create(ServerRequestInterface $request, #[RouteArgument] int $id): ResponseInterface
    {
        $data = $this->body($request);
        $rules = [
            'number' => [new Required(), new StringValue()],
            'type' => [new Required(), new In(EmploymentContractType::values())],
            'startDate' => [new Required(), new Date(format: 'php:Y-m-d')],
            'position' => [new Required(), new StringValue()],
            'salaryKopecks' => [new Required(), new Integer(min: 0)],
        ];
        foreach (['signedAt', 'endDate'] as $field) {
            if (array_key_exists($field, $data) && $data[$field] !== null && $data[$field] !== '') {
                $rules[$field] = [new Date(format: 'php:Y-m-d')];
            }
            if (array_key_exists($field, $data) && $data[$field] === '') {
                $data[$field] = null;
            }
        }
        if (array_key_exists('probationMonths', $data)) {
            $rules['probationMonths'] = [new Integer(min: 0, max: 120)];
        }
        if (array_key_exists('status', $data)) {
            $rules['status'] = [new In(EmploymentContractStatus::values())];
        }
        if (array_key_exists('orderId', $data) && $data['orderId'] !== null) {
            $rules['orderId'] = [new Integer(min: 1)];
        }
        $result = $this->validator->validate($data, $rules);
        if (!$result->isValid()) {
            return $this->responseFactory->failValidation($result);
        }
        try {
            $contract = $this->service->createContract($id, $data, $this->currentUser->get());
        } catch (EmployeeNotFoundException | HrOrderNotFoundException $e) {
            return $this->responseFactory->notFound($e->getMessage());
        } catch (EmploymentContractConflictException $e) {
            return $this->responseFactory->fail($e->getMessage(), httpCode: Status::CONFLICT);
        } catch (InvalidArgumentException $e) {
            return $this->responseFactory->fail($e->getMessage(), httpCode: Status::UNPROCESSABLE_ENTITY);
        }

        return $this->responseFactory->success($contract)->withStatus(Status::CREATED);
    }

    #[OA\Patch(path: '/employees/{id}/contracts/{contractId}', summary: 'Изменить договор', tags: ['Employee Contracts'], responses: [
        new OA\Response(response: 200, description: 'Изменён'),
        new OA\Response(response: 401, description: 'Не авторизован'),
        new OA\Response(response: 403, description: 'Нет доступа'),
        new OA\Response(response: 404, description: 'Не найдено'),
        new OA\Response(response: 409, description: 'Договор расторгнут или конфликт'),
        new OA\Response(response: 422, description: 'Ошибка валидации'),
    ])]
    public function update(ServerRequestInterface $request, #[RouteArgument] int $id, #[RouteArgument] int $contractId): ResponseInterface
    {
        $data = $this->body($request);
        $rules = $this->updateRules($data);
        if ($rules === []) {
            return $this->responseFactory->fail('No fields to update.', httpCode: Status::UNPROCESSABLE_ENTITY);
        }
        $this->normalizeOptionalDates($data, ['signedAt', 'endDate']);
        $result = $this->validator->validate($data, $rules);
        if (!$result->isValid()) {
            return $this->responseFactory->failValidation($result);
        }
        try {
            $contract = $this->service->updateContract($id, $contractId, $data, $this->currentUser->get());
        } catch (EmployeeNotFoundException | EmploymentContractNotFoundException | HrOrderNotFoundException $e) {
            return $this->responseFactory->notFound($e->getMessage());
        } catch (EmploymentContractConflictException $e) {
            return $this->responseFactory->fail($e->getMessage(), httpCode: Status::CONFLICT);
        } catch (InvalidArgumentException $e) {
            return $this->responseFactory->fail($e->getMessage(), httpCode: Status::UNPROCESSABLE_ENTITY);
        }

        return $this->responseFactory->success($contract);
    }

    #[OA\Delete(path: '/employees/{id}/contracts/{contractId}', summary: 'Удалить черновик договора', tags: ['Employee Contracts'], responses: [
        new OA\Response(response: 200, description: 'Удалён'),
        new OA\Response(response: 401, description: 'Не авторизован'),
        new OA\Response(response: 403, description: 'Нет доступа'),
        new OA\Response(response: 404, description: 'Не найдено'),
        new OA\Response(response: 409, description: 'Активный/расторгнутый договор нельзя удалить'),
    ])]
    public function delete(#[RouteArgument] int $id, #[RouteArgument] int $contractId): ResponseInterface
    {
        try {
            $this->service->deleteContract($id, $contractId, $this->currentUser->get());
        } catch (EmployeeNotFoundException | EmploymentContractNotFoundException $e) {
            return $this->responseFactory->notFound($e->getMessage());
        } catch (EmploymentContractConflictException $e) {
            return $this->responseFactory->fail($e->getMessage(), httpCode: Status::CONFLICT);
        }

        return $this->responseFactory->success(['deleted' => true]);
    }

    #[OA\Post(path: '/employees/{id}/contracts/{contractId}/activate', summary: 'Активировать договор', tags: ['Employee Contracts'], responses: [
        new OA\Response(response: 200, description: 'Активирован'),
        new OA\Response(response: 401, description: 'Не авторизован'),
        new OA\Response(response: 403, description: 'Нет доступа'),
        new OA\Response(response: 404, description: 'Не найдено'),
        new OA\Response(response: 409, description: 'Уже есть активный основной договор'),
    ])]
    public function activate(#[RouteArgument] int $id, #[RouteArgument] int $contractId): ResponseInterface
    {
        try {
            return $this->responseFactory->success($this->service->activateContract($id, $contractId, $this->currentUser->get()));
        } catch (EmployeeNotFoundException | EmploymentContractNotFoundException $e) {
            return $this->responseFactory->notFound($e->getMessage());
        } catch (EmploymentContractConflictException $e) {
            return $this->responseFactory->fail($e->getMessage(), httpCode: Status::CONFLICT);
        }
    }

    #[OA\Post(path: '/employees/{id}/contracts/{contractId}/terminate', summary: 'Расторгнуть договор по приказу', tags: ['Employee Contracts'], responses: [
        new OA\Response(response: 200, description: 'Расторгнут'),
        new OA\Response(response: 401, description: 'Не авторизован'),
        new OA\Response(response: 403, description: 'Нет доступа'),
        new OA\Response(response: 404, description: 'Не найдено'),
        new OA\Response(response: 409, description: 'Договор не активен или неверный приказ'),
        new OA\Response(response: 422, description: 'Ошибка валидации'),
    ])]
    public function terminate(ServerRequestInterface $request, #[RouteArgument] int $id, #[RouteArgument] int $contractId): ResponseInterface
    {
        $data = $this->body($request);
        $result = $this->validator->validate($data, [
            'terminationDate' => [new Required(), new Date(format: 'php:Y-m-d')],
            'terminationReason' => [new Required(), new StringValue()],
            'orderId' => [new Required(), new Integer(min: 1)],
        ]);
        if (!$result->isValid()) {
            return $this->responseFactory->failValidation($result);
        }
        try {
            return $this->responseFactory->success($this->service->terminateContract($id, $contractId, $data, $this->currentUser->get()));
        } catch (EmployeeNotFoundException | EmploymentContractNotFoundException $e) {
            return $this->responseFactory->notFound($e->getMessage());
        } catch (EmploymentContractConflictException | HrOrderConflictException $e) {
            return $this->responseFactory->fail($e->getMessage(), httpCode: Status::CONFLICT);
        } catch (InvalidArgumentException $e) {
            return $this->responseFactory->fail($e->getMessage(), httpCode: Status::UNPROCESSABLE_ENTITY);
        }
    }

    #[OA\Get(path: '/employees/{id}/contracts/{contractId}/amendments', summary: 'Допсоглашения к договору', tags: ['Employee Contracts'], responses: [
        new OA\Response(response: 200, description: 'Список'),
        new OA\Response(response: 401, description: 'Не авторизован'),
        new OA\Response(response: 403, description: 'Нет доступа'),
        new OA\Response(response: 404, description: 'Не найдено'),
    ])]
    public function amendments(#[RouteArgument] int $id, #[RouteArgument] int $contractId): ResponseInterface
    {
        try {
            return $this->responseFactory->success($this->service->findAmendments($id, $contractId));
        } catch (EmployeeNotFoundException | EmploymentContractNotFoundException $e) {
            return $this->responseFactory->notFound($e->getMessage());
        }
    }

    #[OA\Post(path: '/employees/{id}/contracts/{contractId}/amendments', summary: 'Создать допсоглашение', tags: ['Employee Contracts'], responses: [
        new OA\Response(response: 201, description: 'Создано'),
        new OA\Response(response: 401, description: 'Не авторизован'),
        new OA\Response(response: 403, description: 'Нет доступа'),
        new OA\Response(response: 404, description: 'Не найдено'),
        new OA\Response(response: 409, description: 'Договор расторгнут'),
        new OA\Response(response: 422, description: 'Ошибка валидации'),
    ])]
    public function createAmendment(ServerRequestInterface $request, #[RouteArgument] int $id, #[RouteArgument] int $contractId): ResponseInterface
    {
        $data = $this->body($request);
        $result = $this->validator->validate($data, [
            'number' => [new Required(), new StringValue()],
            'date' => [new Required(), new Date(format: 'php:Y-m-d')],
            'reason' => [new StringValue()],
        ]);
        if (!$result->isValid()) {
            return $this->responseFactory->failValidation($result);
        }
        try {
            $amendment = $this->service->createAmendment($id, $contractId, $data, $this->currentUser->get());
        } catch (EmployeeNotFoundException | EmploymentContractNotFoundException | HrOrderNotFoundException $e) {
            return $this->responseFactory->notFound($e->getMessage());
        } catch (EmploymentContractConflictException $e) {
            return $this->responseFactory->fail($e->getMessage(), httpCode: Status::CONFLICT);
        } catch (InvalidArgumentException $e) {
            return $this->responseFactory->fail($e->getMessage(), httpCode: Status::UNPROCESSABLE_ENTITY);
        }

        return $this->responseFactory->success($amendment)->withStatus(Status::CREATED);
    }

    #[OA\Patch(path: '/employees/{id}/contracts/{contractId}/amendments/{amendmentId}', summary: 'Изменить допсоглашение', tags: ['Employee Contracts'], responses: [
        new OA\Response(response: 200, description: 'Изменено'),
        new OA\Response(response: 401, description: 'Не авторизован'),
        new OA\Response(response: 403, description: 'Нет доступа'),
        new OA\Response(response: 404, description: 'Не найдено'),
        new OA\Response(response: 409, description: 'Договор расторгнут'),
        new OA\Response(response: 422, description: 'Ошибка валидации'),
    ])]
    public function updateAmendment(ServerRequestInterface $request, #[RouteArgument] int $id, #[RouteArgument] int $contractId, #[RouteArgument] int $amendmentId): ResponseInterface
    {
        $data = $this->body($request);
        $rules = [];
        if (array_key_exists('number', $data)) {
            $rules['number'] = [new StringValue()];
        }
        if (array_key_exists('date', $data)) {
            $rules['date'] = [new Date(format: 'php:Y-m-d')];
        }
        if (array_key_exists('reason', $data)) {
            $rules['reason'] = [new StringValue()];
        }
        if ($rules === []) {
            $rules['changes'] = [new Required()];
        }
        $result = $this->validator->validate($data, $rules);
        if (!$result->isValid()) {
            return $this->responseFactory->failValidation($result);
        }
        try {
            $amendment = $this->service->updateAmendment($id, $contractId, $amendmentId, $data, $this->currentUser->get());
        } catch (EmployeeNotFoundException | EmploymentContractNotFoundException | EmploymentContractAmendmentNotFoundException | HrOrderNotFoundException $e) {
            return $this->responseFactory->notFound($e->getMessage());
        } catch (EmploymentContractConflictException $e) {
            return $this->responseFactory->fail($e->getMessage(), httpCode: Status::CONFLICT);
        } catch (InvalidArgumentException $e) {
            return $this->responseFactory->fail($e->getMessage(), httpCode: Status::UNPROCESSABLE_ENTITY);
        }

        return $this->responseFactory->success($amendment);
    }

    #[OA\Delete(path: '/employees/{id}/contracts/{contractId}/amendments/{amendmentId}', summary: 'Удалить допсоглашение', tags: ['Employee Contracts'], responses: [
        new OA\Response(response: 200, description: 'Удалено'),
        new OA\Response(response: 401, description: 'Не авторизован'),
        new OA\Response(response: 403, description: 'Нет доступа'),
        new OA\Response(response: 404, description: 'Не найдено'),
    ])]
    public function deleteAmendment(#[RouteArgument] int $id, #[RouteArgument] int $contractId, #[RouteArgument] int $amendmentId): ResponseInterface
    {
        try {
            $this->service->deleteAmendment($id, $contractId, $amendmentId, $this->currentUser->get());
        } catch (EmployeeNotFoundException | EmploymentContractNotFoundException | EmploymentContractAmendmentNotFoundException $e) {
            return $this->responseFactory->notFound($e->getMessage());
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
    private function updateRules(array $data): array
    {
        $rules = [];
        foreach (['number', 'position'] as $field) {
            if (array_key_exists($field, $data)) {
                $rules[$field] = [new StringValue()];
            }
        }
        if (array_key_exists('type', $data)) {
            $rules['type'] = [new In(EmploymentContractType::values())];
        }
        foreach (['startDate', 'signedAt', 'endDate'] as $field) {
            if (array_key_exists($field, $data) && $data[$field] !== null && $data[$field] !== '') {
                $rules[$field] = [new Date(format: 'php:Y-m-d')];
            }
        }
        if (array_key_exists('salaryKopecks', $data)) {
            $rules['salaryKopecks'] = [new Integer(min: 0)];
        }
        if (array_key_exists('probationMonths', $data)) {
            $rules['probationMonths'] = [new Integer(min: 0, max: 120)];
        }
        if (array_key_exists('orderId', $data) && $data['orderId'] !== null) {
            $rules['orderId'] = [new Integer(min: 1)];
        }

        return $rules;
    }

    /** @param array<string, mixed> $data @param list<string> $fields */
    private function normalizeOptionalDates(array &$data, array $fields): void
    {
        foreach ($fields as $field) {
            if (array_key_exists($field, $data) && $data[$field] === '') {
                $data[$field] = null;
            }
        }
    }
}

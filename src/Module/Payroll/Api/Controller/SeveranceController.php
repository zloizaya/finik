<?php

declare(strict_types=1);

namespace App\Module\Payroll\Api\Controller;

use App\Api\Shared\Presenter\AsIsPresenter;
use App\Api\Shared\ResponseFactory;
use App\Module\Category\Domain\Exception\CategoryNotFoundException;
use App\Module\Payroll\Api\Presenter\SeverancePresenter;
use App\Module\Payroll\Domain\Enum\AccrualStatus;
use App\Module\Payroll\Domain\Exception\EmployeeNotFoundException;
use App\Module\Payroll\Domain\Exception\PayrollCurrencyMismatchException;
use App\Module\Payroll\Domain\Exception\PayrollPolicyMissingException;
use App\Module\Payroll\Domain\Exception\ProductionCalendarMissingException;
use App\Module\Payroll\Domain\Exception\SeveranceCalculationNotFoundException;
use App\Module\Payroll\Domain\Exception\SeveranceStatusConflictException;
use App\Module\Payroll\Domain\Service\SeveranceServiceInterface;
use App\Module\Wallet\Domain\Exception\WalletNotFoundException;
use App\Shared\Api\Pagination\PaginationParams;
use App\Shared\CurrentUser\CurrentUserIdHolder;
use DateTimeImmutable;
use DateTimeZone;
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
use Yiisoft\Validator\ValidatorInterface;

use function array_key_exists;
use App\Module\Payroll\Domain\Repository\PayrollPayoutRepositoryInterface;

final readonly class SeveranceController
{
    public function __construct(
        private SeveranceServiceInterface $service,
        private ValidatorInterface $validator,
        private ResponseFactory $responseFactory,
        private CurrentUserIdHolder $currentUser,
        private PayrollPayoutRepositoryInterface $payoutRepository,
    ) {
    }

    #[OA\Get(
        path: '/payroll/severance',
        summary: 'Список расчётов при увольнении',
        tags: ['Payroll'],
        parameters: [
            new OA\Parameter(name: 'employeeId', in: 'query', required: false, schema: new OA\Schema(type: 'integer')),
            new OA\Parameter(name: 'status', in: 'query', required: false, schema: new OA\Schema(type: 'string', enum: ['draft', 'approved', 'paid', 'cancelled'])),
            new OA\Parameter(name: 'from', in: 'query', required: false, schema: new OA\Schema(type: 'string', format: 'date')),
            new OA\Parameter(name: 'to', in: 'query', required: false, schema: new OA\Schema(type: 'string', format: 'date')),
            new OA\Parameter(name: 'page', in: 'query', required: false, schema: new OA\Schema(type: 'integer', minimum: 1)),
            new OA\Parameter(name: 'perPage', in: 'query', required: false, schema: new OA\Schema(type: 'integer', minimum: 1, maximum: 200)),
        ],
        responses: [
            new OA\Response(response: 200, description: 'Страница расчётов при увольнении'),
            new OA\Response(response: 401, description: 'Не авторизован', content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
            new OA\Response(response: 403, description: 'Доступ запрещён', content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
            new OA\Response(response: 422, description: 'Ошибки валидации', content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
        ],
    )]
    public function index(ServerRequestInterface $request): ResponseInterface
    {
        $query = $request->getQueryParams();
        $result = $this->validator->validate($query, [
            ...PaginationParams::rules(),
            'employeeId' => [new Integer(min: 1, skipOnEmpty: true)],
            'status' => [new In(AccrualStatus::values(), skipOnEmpty: true)],
            'from' => [new Date(format: 'php:Y-m-d', skipOnEmpty: true)],
            'to' => [new Date(format: 'php:Y-m-d', skipOnEmpty: true)],
        ]);
        if (!$result->isValid()) {
            return $this->responseFactory->failValidation($result);
        }
        $page = $this->service->findPage(
            PaginationParams::fromQuery($query),
            isset($query['employeeId']) && $query['employeeId'] !== '' ? (int) $query['employeeId'] : null,
            self::strOrNull($query, 'status'),
            self::dateOrNull($query, 'from'),
            self::dateOrNull($query, 'to'),
        );

        return $this->responseFactory->paginated($page, new SeverancePresenter($this->payoutRepository));
    }

    #[OA\Post(
        path: '/payroll/severance/calculate',
        summary: 'Предварительный расчёт при увольнении',
        tags: ['Payroll'],
        requestBody: new OA\RequestBody(required: true, content: new OA\JsonContent(properties: [
            new OA\Property(property: 'employeeId', type: 'integer'),
            new OA\Property(property: 'terminationDate', type: 'string', format: 'date', nullable: true),
            new OA\Property(property: 'terminationHrOrderId', type: 'integer', nullable: true),
            new OA\Property(property: 'contractId', type: 'integer', nullable: true),
            new OA\Property(property: 'severanceDays', type: 'integer', minimum: 1, nullable: true),
            new OA\Property(property: 'severanceMultiplierBps', type: 'integer', minimum: 1, nullable: true),
            new OA\Property(property: 'unusedVacationDays', type: 'integer', minimum: 0, nullable: true),
        ])),
        responses: [
            new OA\Response(response: 200, description: 'Предварительный расчёт'),
            new OA\Response(response: 401, description: 'Не авторизован', content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
            new OA\Response(response: 403, description: 'Доступ запрещён', content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
            new OA\Response(response: 404, description: 'Сотрудник не найден', content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
            new OA\Response(response: 422, description: 'Ошибки валидации или нет политики/календаря', content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
        ],
    )]
    public function calculate(ServerRequestInterface $request): ResponseInterface
    {
        $data = $this->body($request);
        $result = $this->validator->validate($data, $this->newRules());
        if (!$result->isValid()) {
            return $this->responseFactory->failValidation($result);
        }
        try {
            $preview = $this->service->preview($data);
        } catch (EmployeeNotFoundException $e) {
            return $this->responseFactory->notFound($e->getMessage());
        } catch (PayrollPolicyMissingException | ProductionCalendarMissingException $e) {
            return $this->responseFactory->fail($e->getMessage(), $e->toErrorData(), httpCode: Status::UNPROCESSABLE_ENTITY);
        } catch (InvalidArgumentException $e) {
            return $this->responseFactory->fail($e->getMessage(), httpCode: Status::UNPROCESSABLE_ENTITY);
        }

        return $this->responseFactory->success($preview, new AsIsPresenter());
    }

    #[OA\Get(
        path: '/payroll/severance/{id}',
        summary: 'Расчёт при увольнении по id',
        tags: ['Payroll'],
        parameters: [new OA\Parameter(name: 'id', in: 'path', required: true, schema: new OA\Schema(type: 'integer'))],
        responses: [
            new OA\Response(response: 200, description: 'Расчёт при увольнении'),
            new OA\Response(response: 401, description: 'Не авторизован', content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
            new OA\Response(response: 403, description: 'Доступ запрещён', content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
            new OA\Response(response: 404, description: 'Не найдено', content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
        ],
    )]
    public function view(#[RouteArgument] int $id): ResponseInterface
    {
        try {
            $calculation = $this->service->findById($id);
        } catch (SeveranceCalculationNotFoundException $e) {
            return $this->responseFactory->notFound($e->getMessage());
        }

        return $this->responseFactory->success($calculation, new SeverancePresenter($this->payoutRepository));
    }

    #[OA\Post(
        path: '/payroll/severance',
        summary: 'Создать черновик расчёта при увольнении',
        tags: ['Payroll'],
        requestBody: new OA\RequestBody(required: true, content: new OA\JsonContent(properties: [
            new OA\Property(property: 'employeeId', type: 'integer'),
            new OA\Property(property: 'terminationDate', type: 'string', format: 'date', nullable: true),
            new OA\Property(property: 'terminationHrOrderId', type: 'integer', nullable: true),
            new OA\Property(property: 'contractId', type: 'integer', nullable: true),
            new OA\Property(property: 'severanceDays', type: 'integer', nullable: true),
            new OA\Property(property: 'severanceMultiplierBps', type: 'integer', nullable: true),
            new OA\Property(property: 'unusedVacationDays', type: 'integer', nullable: true),
        ])),
        responses: [
            new OA\Response(response: 201, description: 'Черновик создан'),
            new OA\Response(response: 401, description: 'Не авторизован', content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
            new OA\Response(response: 403, description: 'Доступ запрещён', content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
            new OA\Response(response: 404, description: 'Сотрудник не найден', content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
            new OA\Response(response: 422, description: 'Ошибки валидации', content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
        ],
    )]
    public function create(ServerRequestInterface $request): ResponseInterface
    {
        $data = $this->body($request);
        $result = $this->validator->validate($data, $this->newRules());
        if (!$result->isValid()) {
            return $this->responseFactory->failValidation($result);
        }
        try {
            $calculation = $this->service->create($data, $this->currentUser->get());
        } catch (EmployeeNotFoundException $e) {
            return $this->responseFactory->notFound($e->getMessage());
        } catch (PayrollPolicyMissingException | ProductionCalendarMissingException $e) {
            return $this->responseFactory->fail($e->getMessage(), $e->toErrorData(), httpCode: Status::UNPROCESSABLE_ENTITY);
        } catch (InvalidArgumentException $e) {
            return $this->responseFactory->fail($e->getMessage(), httpCode: Status::UNPROCESSABLE_ENTITY);
        }

        return $this->responseFactory->success($calculation, new SeverancePresenter($this->payoutRepository))->withStatus(Status::CREATED);
    }

    #[OA\Patch(
        path: '/payroll/severance/{id}',
        summary: 'Изменить черновик расчёта при увольнении',
        tags: ['Payroll'],
        parameters: [new OA\Parameter(name: 'id', in: 'path', required: true, schema: new OA\Schema(type: 'integer'))],
        requestBody: new OA\RequestBody(required: true, content: new OA\JsonContent(properties: [
            new OA\Property(property: 'employeeId', type: 'integer'),
            new OA\Property(property: 'terminationDate', type: 'string', format: 'date', nullable: true),
            new OA\Property(property: 'terminationHrOrderId', type: 'integer', nullable: true),
            new OA\Property(property: 'contractId', type: 'integer', nullable: true),
            new OA\Property(property: 'severanceDays', type: 'integer', nullable: true),
            new OA\Property(property: 'severanceMultiplierBps', type: 'integer', nullable: true),
            new OA\Property(property: 'unusedVacationDays', type: 'integer', nullable: true),
        ])),
        responses: [
            new OA\Response(response: 200, description: 'Черновик изменён'),
            new OA\Response(response: 401, description: 'Не авторизован', content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
            new OA\Response(response: 403, description: 'Доступ запрещён', content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
            new OA\Response(response: 404, description: 'Не найдено', content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
            new OA\Response(response: 409, description: 'Не черновик', content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
            new OA\Response(response: 422, description: 'Ошибки валидации', content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
        ],
    )]
    public function update(ServerRequestInterface $request, #[RouteArgument] int $id): ResponseInterface
    {
        $data = $this->body($request);
        if ($data === []) {
            return $this->responseFactory->fail('No fields to update.', httpCode: Status::UNPROCESSABLE_ENTITY);
        }
        $result = $this->validator->validate($data, $this->patchRules($data));
        if (!$result->isValid()) {
            return $this->responseFactory->failValidation($result);
        }
        try {
            $calculation = $this->service->update($id, $data);
        } catch (SeveranceCalculationNotFoundException | EmployeeNotFoundException $e) {
            return $this->responseFactory->notFound($e->getMessage());
        } catch (SeveranceStatusConflictException $e) {
            return $this->responseFactory->fail($e->getMessage(), httpCode: Status::CONFLICT);
        } catch (PayrollPolicyMissingException | ProductionCalendarMissingException $e) {
            return $this->responseFactory->fail($e->getMessage(), $e->toErrorData(), httpCode: Status::UNPROCESSABLE_ENTITY);
        } catch (InvalidArgumentException $e) {
            return $this->responseFactory->fail($e->getMessage(), httpCode: Status::UNPROCESSABLE_ENTITY);
        }

        return $this->responseFactory->success($calculation, new SeverancePresenter($this->payoutRepository));
    }

    #[OA\Post(
        path: '/payroll/severance/{id}/approve',
        summary: 'Утвердить расчёт при увольнении',
        tags: ['Payroll'],
        parameters: [new OA\Parameter(name: 'id', in: 'path', required: true, schema: new OA\Schema(type: 'integer'))],
        responses: [
            new OA\Response(response: 200, description: 'Расчёт утверждён'),
            new OA\Response(response: 401, description: 'Не авторизован', content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
            new OA\Response(response: 403, description: 'Доступ запрещён', content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
            new OA\Response(response: 404, description: 'Не найдено', content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
            new OA\Response(response: 409, description: 'Не черновик', content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
            new OA\Response(response: 422, description: 'Ошибка расчёта', content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
        ],
    )]
    public function approve(#[RouteArgument] int $id): ResponseInterface
    {
        try {
            $calculation = $this->service->approve($id, $this->currentUser->get());
        } catch (SeveranceCalculationNotFoundException $e) {
            return $this->responseFactory->notFound($e->getMessage());
        } catch (SeveranceStatusConflictException $e) {
            return $this->responseFactory->fail($e->getMessage(), httpCode: Status::CONFLICT);
        } catch (PayrollPolicyMissingException | ProductionCalendarMissingException $e) {
            return $this->responseFactory->fail($e->getMessage(), $e->toErrorData(), httpCode: Status::UNPROCESSABLE_ENTITY);
        } catch (InvalidArgumentException $e) {
            return $this->responseFactory->fail($e->getMessage(), httpCode: Status::UNPROCESSABLE_ENTITY);
        }

        return $this->responseFactory->success($calculation, new SeverancePresenter($this->payoutRepository));
    }

    #[OA\Post(
        path: '/payroll/severance/{id}/pay',
        summary: 'Выплатить расчёт при увольнении',
        tags: ['Payroll'],
        parameters: [new OA\Parameter(name: 'id', in: 'path', required: true, schema: new OA\Schema(type: 'integer'))],
        requestBody: new OA\RequestBody(required: true, content: new OA\JsonContent(properties: [
            new OA\Property(property: 'walletId', type: 'integer'),
            new OA\Property(property: 'date', type: 'string', format: 'date', nullable: true),
            new OA\Property(property: 'categoryId', type: 'integer', nullable: true),
        ])),
        responses: [
            new OA\Response(response: 200, description: 'Расчёт выплачен'),
            new OA\Response(response: 401, description: 'Не авторизован', content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
            new OA\Response(response: 403, description: 'Доступ запрещён', content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
            new OA\Response(response: 404, description: 'Не найдено', content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
            new OA\Response(response: 409, description: 'Неверный статус', content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
            new OA\Response(response: 422, description: 'Ошибки валидации', content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
        ],
    )]
    public function pay(ServerRequestInterface $request, #[RouteArgument] int $id): ResponseInterface
    {
        $data = $this->body($request);
        $result = $this->validator->validate($data, [
            'walletId' => [new Required(), new Integer(min: 1)],
            'date' => [new Date(format: 'php:Y-m-d', skipOnEmpty: true)],
            'categoryId' => [new Integer(min: 1, skipOnEmpty: true)],
            'amount' => [new Integer(min: 1, skipOnEmpty: true)],
        ]);
        if (!$result->isValid()) {
            return $this->responseFactory->failValidation($result);
        }
        try {
            $calculation = $this->service->pay(
                $id,
                (int) $data['walletId'],
                isset($data['date']) && $data['date'] !== '' ? new DateTimeImmutable((string) $data['date'], new DateTimeZone('UTC')) : null,
                isset($data['categoryId']) && $data['categoryId'] !== '' ? (int) $data['categoryId'] : null,
                $this->currentUser->get(),
                    isset($data['amount']) && $data['amount'] !== '' ? (int) $data['amount'] : null,
            );
        } catch (SeveranceCalculationNotFoundException | WalletNotFoundException | CategoryNotFoundException $e) {
            return $this->responseFactory->notFound($e->getMessage());
        } catch (SeveranceStatusConflictException $e) {
            return $this->responseFactory->fail($e->getMessage(), httpCode: Status::CONFLICT);
        } catch (PayrollCurrencyMismatchException | InvalidArgumentException $e) {
            return $this->responseFactory->fail($e->getMessage(), httpCode: Status::UNPROCESSABLE_ENTITY);
        }

        return $this->responseFactory->success($calculation, new SeverancePresenter($this->payoutRepository));
    }

    #[OA\Post(
        path: '/payroll/severance/{id}/cancel',
        summary: 'Отменить расчёт при увольнении',
        tags: ['Payroll'],
        parameters: [new OA\Parameter(name: 'id', in: 'path', required: true, schema: new OA\Schema(type: 'integer'))],
        responses: [
            new OA\Response(response: 200, description: 'Расчёт отменён'),
            new OA\Response(response: 401, description: 'Не авторизован', content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
            new OA\Response(response: 403, description: 'Доступ запрещён', content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
            new OA\Response(response: 404, description: 'Не найдено', content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
            new OA\Response(response: 409, description: 'Нельзя отменить', content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
        ],
    )]
    public function cancel(#[RouteArgument] int $id): ResponseInterface
    {
        try {
            $calculation = $this->service->cancel($id, $this->currentUser->get());
        } catch (SeveranceCalculationNotFoundException $e) {
            return $this->responseFactory->notFound($e->getMessage());
        } catch (SeveranceStatusConflictException $e) {
            return $this->responseFactory->fail($e->getMessage(), httpCode: Status::CONFLICT);
        }

        return $this->responseFactory->success($calculation, new SeverancePresenter($this->payoutRepository));
    }

    #[OA\Delete(
        path: '/payroll/severance/{id}',
        summary: 'Удалить черновик расчёта при увольнении',
        tags: ['Payroll'],
        parameters: [new OA\Parameter(name: 'id', in: 'path', required: true, schema: new OA\Schema(type: 'integer'))],
        responses: [
            new OA\Response(response: 200, description: 'Черновик удалён'),
            new OA\Response(response: 401, description: 'Не авторизован', content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
            new OA\Response(response: 403, description: 'Доступ запрещён', content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
            new OA\Response(response: 404, description: 'Не найдено', content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
            new OA\Response(response: 409, description: 'Не черновик', content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
        ],
    )]
    public function delete(#[RouteArgument] int $id): ResponseInterface
    {
        try {
            $this->service->delete($id, $this->currentUser->get());
        } catch (SeveranceCalculationNotFoundException $e) {
            return $this->responseFactory->notFound($e->getMessage());
        } catch (SeveranceStatusConflictException $e) {
            return $this->responseFactory->fail($e->getMessage(), httpCode: Status::CONFLICT);
        }

        return $this->responseFactory->success(['deleted' => true]);
    }

    /**
     * @return array<string, list<object>>
     */
    private function newRules(): array
    {
        return [
            'employeeId' => [new Required(), new Integer(min: 1)],
            'terminationDate' => [new Date(format: 'php:Y-m-d', skipOnEmpty: true)],
            'terminationHrOrderId' => [new Integer(min: 1, skipOnEmpty: true)],
            'contractId' => [new Integer(min: 1, skipOnEmpty: true)],
            'severanceDays' => [new Integer(min: 1, skipOnEmpty: true)],
            'severanceMultiplierBps' => [new Integer(min: 1, max: 100000, skipOnEmpty: true)],
            'unusedVacationDays' => [new Integer(min: 0, skipOnEmpty: true)],
        ];
    }

    /**
     * @param array<array-key, mixed> $data
     * @return array<string, list<object>>
     */
    private function patchRules(array $data): array
    {
        $rules = [];
        if (array_key_exists('employeeId', $data)) {
            $rules['employeeId'] = [new Integer(min: 1)];
        }
        if (array_key_exists('terminationDate', $data) && $data['terminationDate'] !== null) {
            $rules['terminationDate'] = [new Date(format: 'php:Y-m-d')];
        }
        foreach (['terminationHrOrderId', 'contractId', 'severanceDays'] as $key) {
            if (array_key_exists($key, $data) && $data[$key] !== null) {
                $rules[$key] = [new Integer(min: 1)];
            }
        }
        if (array_key_exists('severanceMultiplierBps', $data) && $data['severanceMultiplierBps'] !== null) {
            $rules['severanceMultiplierBps'] = [new Integer(min: 1, max: 100000)];
        }
        if (array_key_exists('unusedVacationDays', $data) && $data['unusedVacationDays'] !== null) {
            $rules['unusedVacationDays'] = [new Integer(min: 0)];
        }

        return $rules;
    }

    /**
     * @return array<array-key, mixed>
     */
    private function body(ServerRequestInterface $request): array
    {
        $data = $request->getParsedBody();

        return is_array($data) ? $data : [];
    }

    private static function strOrNull(array $query, string $key): ?string
    {
        return isset($query[$key]) && $query[$key] !== '' ? (string) $query[$key] : null;
    }

    private static function dateOrNull(array $query, string $key): ?DateTimeImmutable
    {
        return isset($query[$key]) && $query[$key] !== ''
            ? new DateTimeImmutable((string) $query[$key], new DateTimeZone('UTC'))
            : null;
    }
}

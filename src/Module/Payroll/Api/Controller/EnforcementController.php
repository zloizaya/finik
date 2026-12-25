<?php

declare(strict_types=1);

namespace App\Module\Payroll\Api\Controller;

use App\Api\Shared\ResponseFactory;
use App\Module\Payroll\Api\Presenter\EnforcementDocumentPresenter;
use App\Module\Payroll\Api\Presenter\EnforcementWithholdingPresenter;
use App\Module\Payroll\Domain\Enum\EnforcementDocumentKind;
use App\Module\Payroll\Domain\Enum\EnforcementDocumentStatus;
use App\Module\Payroll\Domain\Enum\EnforcementWithholdingStatus;
use App\Module\Payroll\Domain\Exception\EmployeeNotFoundException;
use App\Module\Payroll\Domain\Exception\EnforcementDocumentNotFoundException;
use App\Module\Payroll\Domain\Exception\EnforcementWithholdingNotFoundException;
use App\Module\Payroll\Domain\Exception\EnforcementWithholdingStatusConflictException;
use App\Module\Payroll\Domain\Service\EnforcementServiceInterface;
use App\Shared\Api\Pagination\PaginationParams;
use App\Shared\CurrentUser\CurrentUserIdHolder;
use DateTimeImmutable;
use DateTimeZone;
use InvalidArgumentException;
use OpenApi\Attributes as OA;
use Psr\Http\Message\ResponseFactoryInterface;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Yiisoft\Http\Status;
use Yiisoft\Router\HydratorAttribute\RouteArgument;
use Yiisoft\Validator\Rule\Date\Date;
use Yiisoft\Validator\Rule\In;
use Yiisoft\Validator\Rule\Integer;
use Yiisoft\Validator\Rule\Length;
use Yiisoft\Validator\Rule\Required;
use Yiisoft\Validator\Rule\StringValue;
use Yiisoft\Validator\ValidatorInterface;

use function array_key_exists;

final readonly class EnforcementController
{
    public function __construct(
        private EnforcementServiceInterface $service,
        private ValidatorInterface $validator,
        private ResponseFactory $responseFactory,
        private ResponseFactoryInterface $psrResponseFactory,
        private CurrentUserIdHolder $currentUser,
    ) {
    }

    #[OA\Get(
        path: '/payroll/enforcement-documents',
        summary: 'Список исполнительных документов',
        tags: ['Payroll'],
        parameters: [
            new OA\Parameter(name: 'employeeId', in: 'query', required: false, schema: new OA\Schema(type: 'integer')),
            new OA\Parameter(name: 'status', in: 'query', required: false, schema: new OA\Schema(type: 'string', enum: ['active', 'suspended', 'closed', 'cancelled'])),
            new OA\Parameter(name: 'kind', in: 'query', required: false, schema: new OA\Schema(type: 'string', enum: ['alimony', 'writ', 'other'])),
            new OA\Parameter(name: 'page', in: 'query', required: false, schema: new OA\Schema(type: 'integer', minimum: 1)),
            new OA\Parameter(name: 'perPage', in: 'query', required: false, schema: new OA\Schema(type: 'integer', minimum: 1, maximum: 200)),
        ],
        responses: [
            new OA\Response(response: 200, description: 'Страница исполнительных документов'),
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
            'status' => [new In(EnforcementDocumentStatus::values(), skipOnEmpty: true)],
            'kind' => [new In(EnforcementDocumentKind::values(), skipOnEmpty: true)],
        ]);
        if (!$result->isValid()) {
            return $this->responseFactory->failValidation($result);
        }
        $page = $this->service->findDocumentPage(
            PaginationParams::fromQuery($query),
            isset($query['employeeId']) && $query['employeeId'] !== '' ? (int) $query['employeeId'] : null,
            self::strOrNull($query, 'status'),
            self::strOrNull($query, 'kind'),
        );

        return $this->responseFactory->paginated($page, new EnforcementDocumentPresenter());
    }

    #[OA\Get(
        path: '/payroll/enforcement-documents/{id}',
        summary: 'Исполнительный документ по id',
        tags: ['Payroll'],
        parameters: [new OA\Parameter(name: 'id', in: 'path', required: true, schema: new OA\Schema(type: 'integer'))],
        responses: [
            new OA\Response(response: 200, description: 'Исполнительный документ'),
            new OA\Response(response: 401, description: 'Не авторизован', content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
            new OA\Response(response: 403, description: 'Доступ запрещён', content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
            new OA\Response(response: 404, description: 'Не найден', content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
        ],
    )]
    public function view(#[RouteArgument] int $id): ResponseInterface
    {
        try {
            $document = $this->service->findDocumentById($id);
        } catch (EnforcementDocumentNotFoundException $e) {
            return $this->responseFactory->notFound($e->getMessage());
        }

        return $this->responseFactory->success($document, new EnforcementDocumentPresenter());
    }

    #[OA\Post(
        path: '/payroll/enforcement-documents',
        summary: 'Создать исполнительный документ',
        tags: ['Payroll'],
        requestBody: new OA\RequestBody(required: true, content: new OA\JsonContent(properties: [
            new OA\Property(property: 'employeeId', type: 'integer'),
            new OA\Property(property: 'kind', type: 'string', enum: ['alimony', 'writ', 'other']),
            new OA\Property(property: 'recipient', type: 'string'),
            new OA\Property(property: 'basisDocument', type: 'string'),
            new OA\Property(property: 'percentBps', type: 'integer', nullable: true),
            new OA\Property(property: 'fixedAmountKopecks', type: 'integer', nullable: true),
            new OA\Property(property: 'periodStart', type: 'string', format: 'date'),
            new OA\Property(property: 'periodEnd', type: 'string', format: 'date', nullable: true),
            new OA\Property(property: 'maxWithholdingBps', type: 'integer', nullable: true),
            new OA\Property(property: 'priority', type: 'integer', minimum: 1),
            new OA\Property(property: 'scanAttachmentId', type: 'integer', nullable: true),
            new OA\Property(property: 'status', type: 'string', enum: ['active', 'suspended', 'closed', 'cancelled']),
        ])),
        responses: [
            new OA\Response(response: 201, description: 'Документ создан'),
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
            $document = $this->service->createDocument($data, $this->currentUser->get());
        } catch (EmployeeNotFoundException $e) {
            return $this->responseFactory->notFound($e->getMessage());
        } catch (InvalidArgumentException $e) {
            return $this->responseFactory->fail($e->getMessage(), httpCode: Status::UNPROCESSABLE_ENTITY);
        }

        return $this->responseFactory->success($document, new EnforcementDocumentPresenter())->withStatus(Status::CREATED);
    }

    #[OA\Patch(
        path: '/payroll/enforcement-documents/{id}',
        summary: 'Изменить исполнительный документ',
        tags: ['Payroll'],
        parameters: [new OA\Parameter(name: 'id', in: 'path', required: true, schema: new OA\Schema(type: 'integer'))],
        requestBody: new OA\RequestBody(required: true, content: new OA\JsonContent(properties: [
            new OA\Property(property: 'employeeId', type: 'integer'),
            new OA\Property(property: 'kind', type: 'string'),
            new OA\Property(property: 'recipient', type: 'string'),
            new OA\Property(property: 'basisDocument', type: 'string'),
            new OA\Property(property: 'percentBps', type: 'integer', nullable: true),
            new OA\Property(property: 'fixedAmountKopecks', type: 'integer', nullable: true),
            new OA\Property(property: 'periodStart', type: 'string', format: 'date'),
            new OA\Property(property: 'periodEnd', type: 'string', format: 'date', nullable: true),
            new OA\Property(property: 'maxWithholdingBps', type: 'integer', nullable: true),
            new OA\Property(property: 'priority', type: 'integer'),
            new OA\Property(property: 'scanAttachmentId', type: 'integer', nullable: true),
            new OA\Property(property: 'status', type: 'string'),
        ])),
        responses: [
            new OA\Response(response: 200, description: 'Документ изменён'),
            new OA\Response(response: 401, description: 'Не авторизован', content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
            new OA\Response(response: 403, description: 'Доступ запрещён', content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
            new OA\Response(response: 404, description: 'Не найдено', content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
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
            $document = $this->service->updateDocument($id, $data, $this->currentUser->get());
        } catch (EnforcementDocumentNotFoundException | EmployeeNotFoundException $e) {
            return $this->responseFactory->notFound($e->getMessage());
        } catch (InvalidArgumentException $e) {
            return $this->responseFactory->fail($e->getMessage(), httpCode: Status::UNPROCESSABLE_ENTITY);
        }

        return $this->responseFactory->success($document, new EnforcementDocumentPresenter());
    }

    #[OA\Delete(
        path: '/payroll/enforcement-documents/{id}',
        summary: 'Удалить исполнительный документ',
        tags: ['Payroll'],
        parameters: [new OA\Parameter(name: 'id', in: 'path', required: true, schema: new OA\Schema(type: 'integer'))],
        responses: [
            new OA\Response(response: 200, description: 'Документ удалён'),
            new OA\Response(response: 401, description: 'Не авторизован', content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
            new OA\Response(response: 403, description: 'Доступ запрещён', content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
            new OA\Response(response: 404, description: 'Не найдено', content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
        ],
    )]
    public function delete(#[RouteArgument] int $id): ResponseInterface
    {
        try {
            $this->service->deleteDocument($id, $this->currentUser->get());
        } catch (EnforcementDocumentNotFoundException $e) {
            return $this->responseFactory->notFound($e->getMessage());
        }

        return $this->responseFactory->success(['deleted' => true]);
    }

    #[OA\Get(
        path: '/payroll/enforcement/withholdings',
        summary: 'Журнал удержаний по исполнительным документам',
        tags: ['Payroll'],
        parameters: [
            new OA\Parameter(name: 'employeeId', in: 'query', required: false, schema: new OA\Schema(type: 'integer')),
            new OA\Parameter(name: 'documentId', in: 'query', required: false, schema: new OA\Schema(type: 'integer')),
            new OA\Parameter(name: 'status', in: 'query', required: false, schema: new OA\Schema(type: 'string', enum: ['withheld', 'transferred', 'cancelled'])),
            new OA\Parameter(name: 'sourceType', in: 'query', required: false, schema: new OA\Schema(type: 'string', enum: ['payroll', 'vacation', 'severance', 'benefit'])),
            new OA\Parameter(name: 'from', in: 'query', required: false, schema: new OA\Schema(type: 'string', format: 'date')),
            new OA\Parameter(name: 'to', in: 'query', required: false, schema: new OA\Schema(type: 'string', format: 'date')),
            new OA\Parameter(name: 'page', in: 'query', required: false, schema: new OA\Schema(type: 'integer', minimum: 1)),
            new OA\Parameter(name: 'perPage', in: 'query', required: false, schema: new OA\Schema(type: 'integer', minimum: 1, maximum: 200)),
        ],
        responses: [
            new OA\Response(response: 200, description: 'Страница журнала удержаний'),
            new OA\Response(response: 401, description: 'Не авторизован', content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
            new OA\Response(response: 403, description: 'Доступ запрещён', content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
            new OA\Response(response: 422, description: 'Ошибки валидации', content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
        ],
    )]
    public function withholdings(ServerRequestInterface $request): ResponseInterface
    {
        $query = $request->getQueryParams();
        $result = $this->validator->validate($query, [
            ...PaginationParams::rules(),
            'employeeId' => [new Integer(min: 1, skipOnEmpty: true)],
            'documentId' => [new Integer(min: 1, skipOnEmpty: true)],
            'status' => [new In(EnforcementWithholdingStatus::values(), skipOnEmpty: true)],
            'sourceType' => [new In(['payroll', 'vacation', 'severance', 'benefit'], skipOnEmpty: true)],
            'from' => [new Date(format: 'php:Y-m-d', skipOnEmpty: true)],
            'to' => [new Date(format: 'php:Y-m-d', skipOnEmpty: true)],
        ]);
        if (!$result->isValid()) {
            return $this->responseFactory->failValidation($result);
        }
        $page = $this->service->findWithholdingPage(
            PaginationParams::fromQuery($query),
            isset($query['employeeId']) && $query['employeeId'] !== '' ? (int) $query['employeeId'] : null,
            isset($query['documentId']) && $query['documentId'] !== '' ? (int) $query['documentId'] : null,
            self::strOrNull($query, 'status'),
            self::strOrNull($query, 'sourceType'),
            self::dateOrNull($query, 'from'),
            self::dateOrNull($query, 'to'),
        );

        return $this->responseFactory->paginated($page, new EnforcementWithholdingPresenter());
    }

    #[OA\Post(
        path: '/payroll/enforcement/withholdings/{id}/transfer',
        summary: 'Отметить удержание перечисленным',
        tags: ['Payroll'],
        parameters: [new OA\Parameter(name: 'id', in: 'path', required: true, schema: new OA\Schema(type: 'integer'))],
        responses: [
            new OA\Response(response: 200, description: 'Удержание отмечено перечисленным'),
            new OA\Response(response: 401, description: 'Не авторизован', content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
            new OA\Response(response: 403, description: 'Доступ запрещён', content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
            new OA\Response(response: 404, description: 'Не найдено', content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
            new OA\Response(response: 409, description: 'Неверный статус', content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
        ],
    )]
    public function transfer(#[RouteArgument] int $id): ResponseInterface
    {
        try {
            $withholding = $this->service->markTransferred($id, $this->currentUser->get());
        } catch (EnforcementWithholdingNotFoundException $e) {
            return $this->responseFactory->notFound($e->getMessage());
        } catch (EnforcementWithholdingStatusConflictException $e) {
            return $this->responseFactory->fail($e->getMessage(), httpCode: Status::CONFLICT);
        }

        return $this->responseFactory->success($withholding, new EnforcementWithholdingPresenter());
    }

    #[OA\Post(
        path: '/payroll/enforcement/withholdings/{id}/mark-transferred',
        summary: 'Отметить удержание перечисленным (алиас)',
        tags: ['Payroll'],
        parameters: [new OA\Parameter(name: 'id', in: 'path', required: true, schema: new OA\Schema(type: 'integer'))],
        responses: [
            new OA\Response(response: 200, description: 'Удержание отмечено перечисленным'),
            new OA\Response(response: 401, description: 'Не авторизован', content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
            new OA\Response(response: 403, description: 'Доступ запрещён', content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
            new OA\Response(response: 404, description: 'Не найдено', content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
            new OA\Response(response: 409, description: 'Неверный статус', content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
        ],
    )]
    public function markTransferred(#[RouteArgument] int $id): ResponseInterface
    {
        return $this->transfer($id);
    }

    #[OA\Get(
        path: '/payroll/enforcement/register',
        summary: 'Реестр удержаний за период (CSV/JSON, локальная выгрузка)',
        tags: ['Payroll'],
        parameters: [
            new OA\Parameter(name: 'from', in: 'query', required: true, schema: new OA\Schema(type: 'string', format: 'date')),
            new OA\Parameter(name: 'to', in: 'query', required: true, schema: new OA\Schema(type: 'string', format: 'date')),
            new OA\Parameter(name: 'format', in: 'query', required: false, schema: new OA\Schema(type: 'string', enum: ['csv', 'json'], default: 'csv')),
        ],
        responses: [
            new OA\Response(response: 200, description: 'Файл реестра'),
            new OA\Response(response: 401, description: 'Не авторизован', content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
            new OA\Response(response: 403, description: 'Доступ запрещён', content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
            new OA\Response(response: 422, description: 'Ошибки валидации', content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
        ],
    )]
    public function register(ServerRequestInterface $request): ResponseInterface
    {
        $query = $request->getQueryParams();
        $result = $this->validator->validate($query, [
            'from' => [new Required(), new Date(format: 'php:Y-m-d')],
            'to' => [new Required(), new Date(format: 'php:Y-m-d')],
            'format' => [new In(['csv', 'json'], skipOnEmpty: true)],
        ]);
        if (!$result->isValid()) {
            return $this->responseFactory->failValidation($result);
        }
        $from = new DateTimeImmutable((string) $query['from'], new DateTimeZone('UTC'));
        $to = new DateTimeImmutable((string) $query['to'], new DateTimeZone('UTC'));
        if ($from > $to) {
            return $this->responseFactory->fail('"from" must not be after "to".', httpCode: Status::UNPROCESSABLE_ENTITY);
        }
        $format = isset($query['format']) && $query['format'] === 'json' ? 'json' : 'csv';
        $content = $this->service->buildRegister($from, $to, $format);
        $response = $this->psrResponseFactory->createResponse(Status::OK);
        $response->getBody()->write($content);

        return $response
            ->withHeader('Content-Type', $format === 'json' ? 'application/json; charset=utf-8' : 'text/csv; charset=utf-8')
            ->withHeader('Content-Disposition', 'attachment; filename="enforcement_register_' . $from->format('Ymd') . '_' . $to->format('Ymd') . '.' . $format . '"');
    }

    /**
     * @return array<string, list<object>>
     */
    private function newRules(): array
    {
        return [
            'employeeId' => [new Required(), new Integer(min: 1)],
            'kind' => [new Required(), new In(EnforcementDocumentKind::values())],
            'recipient' => [new Required(), new StringValue(), new Length(min: 1, max: 255)],
            'basisDocument' => [new Required(), new StringValue(), new Length(min: 1, max: 255)],
            'percentBps' => [new Integer(min: 1, max: 10000, skipOnEmpty: true)],
            'fixedAmountKopecks' => [new Integer(min: 1, skipOnEmpty: true)],
            'periodStart' => [new Required(), new Date(format: 'php:Y-m-d')],
            'periodEnd' => [new Date(format: 'php:Y-m-d', skipOnEmpty: true)],
            'maxWithholdingBps' => [new Integer(min: 1, max: 10000, skipOnEmpty: true)],
            'priority' => [new Integer(min: 1, skipOnEmpty: true)],
            'scanAttachmentId' => [new Integer(min: 1, skipOnEmpty: true)],
            'status' => [new In(EnforcementDocumentStatus::values(), skipOnEmpty: true)],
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
        if (array_key_exists('kind', $data)) {
            $rules['kind'] = [new In(EnforcementDocumentKind::values())];
        }
        foreach (['recipient', 'basisDocument'] as $key) {
            if (array_key_exists($key, $data)) {
                $rules[$key] = [new StringValue(), new Length(min: 1, max: 255)];
            }
        }
        foreach (['percentBps', 'fixedAmountKopecks', 'maxWithholdingBps', 'priority', 'scanAttachmentId'] as $key) {
            if (array_key_exists($key, $data) && $data[$key] !== null) {
                $rules[$key] = [new Integer(min: $key === 'percentBps' || $key === 'maxWithholdingBps' ? 1 : 1)];
            }
        }
        if (array_key_exists('periodStart', $data)) {
            $rules['periodStart'] = [new Date(format: 'php:Y-m-d')];
        }
        if (array_key_exists('periodEnd', $data) && $data['periodEnd'] !== null) {
            $rules['periodEnd'] = [new Date(format: 'php:Y-m-d')];
        }
        if (array_key_exists('status', $data)) {
            $rules['status'] = [new In(EnforcementDocumentStatus::values())];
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

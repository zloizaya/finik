<?php

declare(strict_types=1);

namespace App\Module\Accounting\Api\Controller;

use App\Api\Shared\Presenter\CollectionPresenter;
use App\Api\Shared\ResponseFactory;
use App\Module\Accounting\Api\AccountingApiExceptionMapper;
use App\Module\Accounting\Api\Presenter\AccountPresenter;
use App\Module\Accounting\Domain\Enum\AccountType;
use App\Module\Accounting\Domain\Service\AccountServiceInterface;
use App\Shared\CurrentUser\CurrentUserIdHolder;
use OpenApi\Attributes as OA;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Yiisoft\Http\Status;
use Yiisoft\Router\HydratorAttribute\RouteArgument;
use Yiisoft\Validator\Rule\BooleanValue;
use Yiisoft\Validator\Rule\In;
use Yiisoft\Validator\Rule\Integer;
use Yiisoft\Validator\Rule\Length;
use Yiisoft\Validator\Rule\Required;
use Yiisoft\Validator\Rule\StringValue;
use Yiisoft\Validator\ValidatorInterface;

use function array_key_exists;
use function filter_var;
use function is_array;

/**
 * План счетов управленческого учёта.
 */
final readonly class AccountController
{
    public function __construct(
        private AccountServiceInterface $service,
        private CurrentUserIdHolder $currentUser,
        private ValidatorInterface $validator,
        private ResponseFactory $responseFactory,
        private AccountPresenter $presenter,
        private AccountingApiExceptionMapper $errors,
    ) {}

    #[OA\Get(
        path: '/accounting/accounts',
        summary: 'Список счетов плана счетов',
        tags: ['Accounting'],
        parameters: [
            new OA\Parameter(name: 'active', in: 'query', required: false, schema: new OA\Schema(type: 'boolean'), description: 'Только активные счета'),
        ],
        responses: [
            new OA\Response(response: 200, description: 'План счетов', content: new OA\JsonContent(ref: '#/components/schemas/SuccessResponse')),
            new OA\Response(response: 401, description: 'Требуется аутентификация', content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
            new OA\Response(response: 403, description: 'Доступ запрещён', content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
        ],
        security: [['bearerAuth' => []]],
    )]
    public function index(ServerRequestInterface $request): ResponseInterface
    {
        $query = $request->getQueryParams();
        $result = $this->validator->validate($query, [
            'active' => [new In(['true', 'false', '1', '0'], skipOnEmpty: true)],
        ]);
        if (!$result->isValid()) {
            return $this->responseFactory->failValidation($result);
        }

        $onlyActive = array_key_exists('active', $query)
            && filter_var($query['active'], FILTER_VALIDATE_BOOLEAN);

        return $this->responseFactory->success(
            $this->service->findAll($onlyActive),
            new CollectionPresenter($this->presenter),
        );
    }

    #[OA\Post(
        path: '/accounting/accounts',
        summary: 'Создать счёт плана счетов',
        tags: ['Accounting'],
        requestBody: new OA\RequestBody(
            required: true,
            content: new OA\JsonContent(
                properties: [
                    new OA\Property(property: 'code', type: 'string', example: '50'),
                    new OA\Property(property: 'name', type: 'string', example: 'Касса'),
                    new OA\Property(property: 'accountType', type: 'string', enum: ['asset', 'liability', 'equity', 'income', 'expense']),
                    new OA\Property(property: 'parentId', type: 'integer', nullable: true),
                    new OA\Property(property: 'isActive', type: 'boolean'),
                ],
                required: ['code', 'name', 'accountType'],
            ),
        ),
        responses: [
            new OA\Response(response: 201, description: 'Счёт создан', content: new OA\JsonContent(ref: '#/components/schemas/SuccessResponse')),
            new OA\Response(response: 409, description: 'Дубликат кода', content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
            new OA\Response(response: 422, description: 'Ошибка валидации', content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
        ],
        security: [['bearerAuth' => []]],
    )]
    public function create(ServerRequestInterface $request): ResponseInterface
    {
        /** @var array<string, mixed> $data */
        $data = is_array($request->getParsedBody()) ? $request->getParsedBody() : [];

        $result = $this->validator->validate($data, [
            'code' => [new Required(), new StringValue(), new Length(min: 1, max: 16)],
            'name' => [new Required(), new StringValue(), new Length(min: 1, max: 255)],
            'accountType' => [new Required(), new In(AccountType::values())],
            'parentId' => [new Integer(min: 1, skipOnEmpty: true)],
            'isActive' => [new BooleanValue(skipOnEmpty: true)],
        ]);
        if (!$result->isValid()) {
            return $this->responseFactory->failValidation($result);
        }

        $payload = [
            'code' => (string) $data['code'],
            'name' => (string) $data['name'],
            'accountType' => (string) $data['accountType'],
        ];
        if (array_key_exists('parentId', $data) && $data['parentId'] !== null && $data['parentId'] !== '') {
            $payload['parentId'] = (int) $data['parentId'];
        }
        if (array_key_exists('isActive', $data)) {
            $payload['isActive'] = (bool) $data['isActive'];
        }

        try {
            $account = $this->service->create($payload, $this->currentUser->get());
        } catch (\Throwable $exception) {
            return $this->errors->toResponse($exception);
        }

        return $this->responseFactory
            ->success($account, $this->presenter)
            ->withStatus(Status::CREATED);
    }

    #[OA\Patch(
        path: '/accounting/accounts/{id}',
        summary: 'Обновить счёт плана счетов',
        tags: ['Accounting'],
        parameters: [
            new OA\Parameter(name: 'id', in: 'path', required: true, schema: new OA\Schema(type: 'integer')),
        ],
        responses: [
            new OA\Response(response: 200, description: 'Счёт обновлён', content: new OA\JsonContent(ref: '#/components/schemas/SuccessResponse')),
            new OA\Response(response: 404, description: 'Счёт не найден', content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
            new OA\Response(response: 409, description: 'Дубликат кода', content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
            new OA\Response(response: 422, description: 'Ошибка валидации', content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
        ],
        security: [['bearerAuth' => []]],
    )]
    public function update(#[RouteArgument] int $id, ServerRequestInterface $request): ResponseInterface
    {
        /** @var array<string, mixed> $data */
        $data = is_array($request->getParsedBody()) ? $request->getParsedBody() : [];

        if ($data === []) {
            return $this->responseFactory->fail(
                'Request body must contain at least one field.',
                httpCode: Status::UNPROCESSABLE_ENTITY,
            );
        }

        $rules = [];
        if (array_key_exists('code', $data)) {
            $rules['code'] = [new StringValue(), new Length(min: 1, max: 16)];
        }
        if (array_key_exists('name', $data)) {
            $rules['name'] = [new StringValue(), new Length(min: 1, max: 255)];
        }
        if (array_key_exists('accountType', $data)) {
            $rules['accountType'] = [new In(AccountType::values())];
        }
        if (array_key_exists('parentId', $data)) {
            $rules['parentId'] = [new Integer(min: 1, skipOnEmpty: true)];
        }
        if (array_key_exists('isActive', $data)) {
            $rules['isActive'] = [new BooleanValue()];
        }

        $result = $this->validator->validate($data, $rules);
        if (!$result->isValid()) {
            return $this->responseFactory->failValidation($result);
        }

        $payload = [];
        foreach (['code', 'name', 'accountType'] as $field) {
            if (array_key_exists($field, $data)) {
                $payload[$field] = (string) $data[$field];
            }
        }
        if (array_key_exists('parentId', $data)) {
            $payload['parentId'] = $data['parentId'] === null || $data['parentId'] === ''
                ? null
                : (int) $data['parentId'];
        }
        if (array_key_exists('isActive', $data)) {
            $payload['isActive'] = (bool) $data['isActive'];
        }

        try {
            $account = $this->service->update($id, $payload, $this->currentUser->get());
        } catch (\Throwable $exception) {
            return $this->errors->toResponse($exception);
        }

        return $this->responseFactory->success($account, $this->presenter);
    }

    #[OA\Delete(
        path: '/accounting/accounts/{id}',
        summary: 'Удалить счёт плана счетов',
        description: '409, если счёт используется в проводках или правилах.',
        tags: ['Accounting'],
        parameters: [
            new OA\Parameter(name: 'id', in: 'path', required: true, schema: new OA\Schema(type: 'integer')),
        ],
        responses: [
            new OA\Response(response: 200, description: 'Счёт удалён', content: new OA\JsonContent(ref: '#/components/schemas/SuccessResponse')),
            new OA\Response(response: 404, description: 'Счёт не найден', content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
            new OA\Response(response: 409, description: 'Счёт используется', content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
        ],
        security: [['bearerAuth' => []]],
    )]
    public function delete(#[RouteArgument] int $id): ResponseInterface
    {
        try {
            $this->service->delete($id, $this->currentUser->get());
        } catch (\Throwable $exception) {
            return $this->errors->toResponse($exception);
        }

        return $this->responseFactory->success();
    }
}

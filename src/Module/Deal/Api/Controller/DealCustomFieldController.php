<?php

declare(strict_types=1);

namespace App\Module\Deal\Api\Controller;

use App\Api\Shared\Presenter\CollectionPresenter;
use App\Api\Shared\ResponseFactory;
use App\Module\Deal\Api\DealApiExceptionMapper;
use App\Module\Deal\Api\Request\DealInput;
use App\Module\Deal\Domain\Service\DealCustomFieldServiceInterface;
use App\Module\Rbac\Domain\Service\RbacServiceInterface;
use App\Shared\CurrentUser\CurrentUserIdHolder;
use App\Shared\CustomField\Api\Presenter\CustomFieldDefinitionPresenter;
use App\Shared\CustomField\Domain\Enum\CustomFieldType;
use OpenApi\Attributes as OA;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Yiisoft\Http\Status;
use Yiisoft\Router\HydratorAttribute\RouteArgument;
use Yiisoft\Validator\Rule\BooleanValue;
use Yiisoft\Validator\Rule\Count;
use Yiisoft\Validator\Rule\Each;
use Yiisoft\Validator\Rule\In;
use Yiisoft\Validator\Rule\Integer;
use Yiisoft\Validator\Rule\Length;
use Yiisoft\Validator\Rule\Regex;
use Yiisoft\Validator\Rule\Required;
use Yiisoft\Validator\Rule\StringValue;
use Yiisoft\Validator\ValidatorInterface;

use function array_key_exists;
use function array_map;
use function is_array;

final readonly class DealCustomFieldController
{
    /** @var list<string> */
    private const CREATE_FIELDS = [
        'code',
        'name',
        'type',
        'description',
        'options',
        'defaultValue',
        'isRequired',
        'isActive',
        'showInCard',
        'showInForm',
        'sortOrder',
    ];

    /** @var list<string> */
    private const UPDATE_FIELDS = [
        'code',
        'name',
        'type',
        'description',
        'options',
        'defaultValue',
        'isRequired',
        'isActive',
        'showInCard',
        'showInForm',
        'sortOrder',
    ];

    public function __construct(
        private DealCustomFieldServiceInterface $service,
        private CurrentUserIdHolder $currentUser,
        private ValidatorInterface $validator,
        private ResponseFactory $responseFactory,
        private CustomFieldDefinitionPresenter $presenter,
        private RbacServiceInterface $rbacService,
        private DealApiExceptionMapper $errors,
    ) {
    }

    #[OA\Get(
        path: '/deal-custom-fields',
        summary: 'Пользовательские поля сделок',
        description: 'Определения полей в порядка sortOrder. includeArchived доступен только admin.',
        tags: ['Deal'],
        parameters: [
            new OA\Parameter(
                name: 'includeArchived',
                in: 'query',
                required: false,
                schema: new OA\Schema(type: 'boolean'),
            ),
        ],
        responses: [
            new OA\Response(response: 200, description: 'Список полей с usageCount'),
        ],
        security: [['bearerAuth' => []]],
    )]
    public function index(ServerRequestInterface $request): ResponseInterface
    {
        $query = $request->getQueryParams();
        $includeArchived = DealInput::bool($query['includeArchived'] ?? null);

        if ($includeArchived && !$this->actorIsAdmin()) {
            $includeArchived = false;
        }

        return $this->responseFactory->success(
            $this->service->definitions($includeArchived),
            new CollectionPresenter($this->presenter),
        );
    }

    #[OA\Post(
        path: '/deal-custom-fields',
        summary: 'Создать пользовательское поле сделки',
        description: 'Код неизменяем. Дубликаты code/name — 409. Admin only.',
        tags: ['Deal'],
        requestBody: new OA\RequestBody(
            required: true,
            content: new OA\JsonContent(type: 'object', additionalProperties: true),
        ),
        responses: [
            new OA\Response(response: 201, description: 'Поле создано'),
            new OA\Response(response: 409, description: 'Дубликат кода или имени'),
            new OA\Response(response: 422, description: 'Ошибка валидации'),
        ],
        security: [['bearerAuth' => []]],
    )]
    public function create(ServerRequestInterface $request): ResponseInterface
    {
        $body = $request->getParsedBody();
        $data = is_array($body) ? DealInput::normalize($body) : [];

        $result = $this->validator->validate($data, [
            'code' => [new Required(), new StringValue(), new Length(max: 64), new Regex('/^[a-z][a-z0-9_]*$/')],
            'name' => [new Required(), new StringValue(), new Length(min: 1, max: 255)],
            'type' => [new Required(), new In(CustomFieldType::values())],
            'description' => [new StringValue(skipOnEmpty: true)],
            'isRequired' => [new BooleanValue(skipOnEmpty: true)],
            'isActive' => [new BooleanValue(skipOnEmpty: true)],
            'showInCard' => [new BooleanValue(skipOnEmpty: true)],
            'showInForm' => [new BooleanValue(skipOnEmpty: true)],
            'sortOrder' => [new Integer(min: 0, skipOnEmpty: true)],
        ]);

        if (!$result->isValid()) {
            return $this->responseFactory->failValidation($result);
        }

        /** @var array<string, mixed> $payload */
        $payload = DealInput::only($data, self::CREATE_FIELDS);

        try {
            $field = $this->service->create($payload, $this->currentUser->get());
        } catch (\Throwable $exception) {
            return $this->errors->toResponse($exception);
        }

        return $this->responseFactory
            ->success($field, $this->presenter)
            ->withStatus(Status::CREATED);
    }

    #[OA\Patch(
        path: '/deal-custom-fields/{id}',
        summary: 'Обновить пользовательское поле сделки',
        description: 'code неизменяем; type нельзя менять при наличии значений (409). Admin only.',
        tags: ['Deal'],
        parameters: [
            new OA\Parameter(name: 'id', in: 'path', required: true, schema: new OA\Schema(type: 'integer')),
        ],
        requestBody: new OA\RequestBody(
            required: true,
            content: new OA\JsonContent(type: 'object', additionalProperties: true),
        ),
        responses: [
            new OA\Response(response: 200, description: 'Поле обновлено'),
            new OA\Response(response: 404, description: 'Поле не найдено'),
            new OA\Response(response: 409, description: 'Дубликат или смена типа используемого поля'),
            new OA\Response(response: 422, description: 'Ошибка валидации'),
        ],
        security: [['bearerAuth' => []]],
    )]
    public function update(ServerRequestInterface $request, #[RouteArgument] int $id): ResponseInterface
    {
        $body = $request->getParsedBody();
        $data = is_array($body) ? DealInput::normalize($body) : [];

        if ($data === []) {
            return $this->responseFactory->fail(
                'Request body must contain at least one field.',
                httpCode: Status::UNPROCESSABLE_ENTITY,
            );
        }

        $rules = [];
        if (array_key_exists('code', $data)) {
            $rules['code'] = [new StringValue(), new Length(max: 64), new Regex('/^[a-z][a-z0-9_]*$/')];
        }
        if (array_key_exists('name', $data)) {
            $rules['name'] = [new Required(), new StringValue(), new Length(min: 1, max: 255)];
        }
        if (array_key_exists('type', $data)) {
            $rules['type'] = [new In(CustomFieldType::values())];
        }
        if (array_key_exists('description', $data)) {
            $rules['description'] = [new StringValue(skipOnEmpty: true)];
        }
        if (array_key_exists('isRequired', $data)) {
            $rules['isRequired'] = [new BooleanValue()];
        }
        if (array_key_exists('isActive', $data)) {
            $rules['isActive'] = [new BooleanValue()];
        }
        if (array_key_exists('showInCard', $data)) {
            $rules['showInCard'] = [new BooleanValue()];
        }
        if (array_key_exists('showInForm', $data)) {
            $rules['showInForm'] = [new BooleanValue()];
        }
        if (array_key_exists('sortOrder', $data)) {
            $rules['sortOrder'] = [new Integer(min: 0)];
        }

        $result = $this->validator->validate($data, $rules);
        if (!$result->isValid()) {
            return $this->responseFactory->failValidation($result);
        }

        /** @var array<string, mixed> $payload */
        $payload = DealInput::only($data, self::UPDATE_FIELDS);

        try {
            $field = $this->service->update($id, $payload, $this->currentUser->get());
        } catch (\Throwable $exception) {
            return $this->errors->toResponse($exception);
        }

        return $this->responseFactory->success($field, $this->presenter);
    }

    #[OA\Delete(
        path: '/deal-custom-fields/{id}',
        summary: 'Удалить или архивировать пользовательское поле',
        description: 'Поле со значениями архивируется (isActive=false), значения сохраняются. Admin only.',
        tags: ['Deal'],
        parameters: [
            new OA\Parameter(name: 'id', in: 'path', required: true, schema: new OA\Schema(type: 'integer')),
        ],
        responses: [
            new OA\Response(response: 200, description: '{archived, usageCount}'),
            new OA\Response(response: 404, description: 'Поле не найдено'),
        ],
        security: [['bearerAuth' => []]],
    )]
    public function delete(#[RouteArgument] int $id): ResponseInterface
    {
        try {
            $result = $this->service->delete($id, $this->currentUser->get());
        } catch (\Throwable $exception) {
            return $this->errors->toResponse($exception);
        }

        return $this->responseFactory->success($result);
    }

    #[OA\Post(
        path: '/deal-custom-fields/reorder',
        summary: 'Изменить порядок пользовательских полей',
        description: 'Принимает полный упорядоченный список id в fieldIds (или ids). Admin only.',
        tags: ['Deal'],
        requestBody: new OA\RequestBody(
            required: true,
            content: new OA\JsonContent(
                required: ['fieldIds'],
                properties: [
                    new OA\Property(
                        property: 'fieldIds',
                        type: 'array',
                        items: new OA\Items(type: 'integer', minimum: 1),
                    ),
                ],
                type: 'object',
            ),
        ),
        responses: [
            new OA\Response(response: 200, description: 'Поля переупорядочены'),
            new OA\Response(response: 422, description: 'Некорректный список'),
        ],
        security: [['bearerAuth' => []]],
    )]
    public function reorder(ServerRequestInterface $request): ResponseInterface
    {
        $body = $request->getParsedBody();
        $data = is_array($body) ? DealInput::normalize($body) : [];

        if (!array_key_exists('fieldIds', $data) && array_key_exists('ids', $data)) {
            $data['fieldIds'] = $data['ids'];
        }

        $result = $this->validator->validate($data, [
            'fieldIds' => [new Required(), new Each(new Integer(min: 1)), new Count(min: 1)],
        ]);
        if (!$result->isValid()) {
            return $this->responseFactory->failValidation($result);
        }

        /** @var list<int> $fieldIds */
        $fieldIds = array_map(
            static fn(mixed $id): int => (int) $id,
            (array) $data['fieldIds'],
        );

        try {
            $fields = $this->service->reorder($fieldIds, $this->currentUser->get());
        } catch (\Throwable $exception) {
            return $this->errors->toResponse($exception);
        }

        return $this->responseFactory->success(
            $fields,
            new CollectionPresenter($this->presenter),
        );
    }

    private function actorIsAdmin(): bool
    {
        $userId = $this->currentUser->get();

        return $userId !== null && $this->rbacService->userHasAnyRole((string) $userId, ['admin']);
    }
}

<?php

declare(strict_types=1);

namespace App\Shared\CustomField\Api;

use App\Api\Shared\Presenter\CollectionPresenter;
use App\Api\Shared\ResponseFactory;
use App\Module\Rbac\Domain\Service\RbacServiceInterface;
use App\Shared\CurrentUser\CurrentUserIdHolder;
use App\Shared\CustomField\Api\Presenter\CustomFieldDefinitionPresenter;
use App\Shared\CustomField\Api\Request\CustomFieldInput;
use App\Shared\CustomField\Domain\Enum\CustomFieldEntityType;
use App\Shared\CustomField\Domain\Enum\CustomFieldType;
use App\Shared\CustomField\Domain\Service\CustomFieldServiceInterface;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Yiisoft\Http\Status;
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

/**
 * Общая обработка CRUD/reorder определений пользовательских полей.
 */
final readonly class CustomFieldDefinitionEndpoint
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
        private CustomFieldServiceInterface $service,
        private CurrentUserIdHolder $currentUser,
        private ValidatorInterface $validator,
        private ResponseFactory $responseFactory,
        private CustomFieldDefinitionPresenter $presenter,
        private RbacServiceInterface $rbacService,
        private CustomFieldApiExceptionMapper $errors,
    ) {
    }

    public function index(CustomFieldEntityType $entityType, ServerRequestInterface $request): ResponseInterface
    {
        $query = $request->getQueryParams();
        $includeArchived = CustomFieldInput::bool($query['includeArchived'] ?? null);

        if ($includeArchived && !$this->actorIsAdmin()) {
            $includeArchived = false;
        }

        return $this->responseFactory->success(
            $this->service->definitions($entityType, $includeArchived),
            new CollectionPresenter($this->presenter),
        );
    }

    public function create(CustomFieldEntityType $entityType, ServerRequestInterface $request): ResponseInterface
    {
        $body = $request->getParsedBody();
        $data = is_array($body) ? CustomFieldInput::normalize($body) : [];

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
        $payload = CustomFieldInput::only($data, self::CREATE_FIELDS);

        try {
            $field = $this->service->create($entityType, $payload, $this->currentUser->get());
        } catch (\Throwable $exception) {
            return $this->errors->toResponse($exception);
        }

        return $this->responseFactory
            ->success($field, $this->presenter)
            ->withStatus(Status::CREATED);
    }

    public function update(
        CustomFieldEntityType $entityType,
        ServerRequestInterface $request,
        int $id,
    ): ResponseInterface {
        $body = $request->getParsedBody();
        $data = is_array($body) ? CustomFieldInput::normalize($body) : [];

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
        $payload = CustomFieldInput::only($data, self::UPDATE_FIELDS);

        try {
            $field = $this->service->update($entityType, $id, $payload, $this->currentUser->get());
        } catch (\Throwable $exception) {
            return $this->errors->toResponse($exception);
        }

        return $this->responseFactory->success($field, $this->presenter);
    }

    public function delete(CustomFieldEntityType $entityType, int $id): ResponseInterface
    {
        try {
            $result = $this->service->delete($entityType, $id, $this->currentUser->get());
        } catch (\Throwable $exception) {
            return $this->errors->toResponse($exception);
        }

        return $this->responseFactory->success($result);
    }

    public function reorder(CustomFieldEntityType $entityType, ServerRequestInterface $request): ResponseInterface
    {
        $body = $request->getParsedBody();
        $data = is_array($body) ? CustomFieldInput::normalize($body) : [];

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
            $fields = $this->service->reorder($entityType, $fieldIds, $this->currentUser->get());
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

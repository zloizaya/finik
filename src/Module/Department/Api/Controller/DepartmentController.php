<?php

declare(strict_types=1);

namespace App\Module\Department\Api\Controller;

use App\Api\Shared\ResponseFactory;
use App\Module\Department\Api\Presenter\DepartmentPresenter;
use App\Module\Department\Domain\Entity\Department;
use App\Module\Department\Domain\Exception\DepartmentCannotBeOwnParentException;
use App\Module\Department\Domain\Exception\DepartmentCodeAlreadyExistsException;
use App\Module\Department\Domain\Exception\DepartmentCycleException;
use App\Module\Department\Domain\Exception\DepartmentNameAlreadyExistsException;
use App\Module\Department\Domain\Exception\DepartmentNotFoundException;
use App\Module\Department\Domain\Exception\DepartmentValidationException;
use App\Module\Department\Domain\Service\DepartmentServiceInterface;
use App\Shared\Api\Pagination\PaginationParams;
use OpenApi\Attributes as OA;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Yiisoft\Http\Status;
use Yiisoft\Router\HydratorAttribute\RouteArgument;
use Yiisoft\Validator\Rule\BooleanValue;
use Yiisoft\Validator\Rule\Integer;
use Yiisoft\Validator\Rule\Length;
use Yiisoft\Validator\Rule\Required;
use Yiisoft\Validator\Rule\StringValue;
use Yiisoft\Validator\RuleInterface;
use Yiisoft\Validator\ValidatorInterface;

use function is_array;
use function is_bool;
use function is_int;
use function is_string;

final readonly class DepartmentController
{
    public function __construct(
        private DepartmentServiceInterface $service,
        private DepartmentPresenter $presenter,
        private ValidatorInterface $validator,
        private ResponseFactory $responseFactory,
    ) {
    }

    #[OA\Get(
        path: '/departments',
        summary: 'Список подразделений',
        tags: ['Department'],
        parameters: [
            new OA\Parameter(name: 'page', in: 'query', schema: new OA\Schema(type: 'integer', minimum: 1)),
            new OA\Parameter(name: 'perPage', in: 'query', schema: new OA\Schema(type: 'integer', minimum: 1, maximum: 200)),
            new OA\Parameter(name: 'legalEntityId', in: 'query', schema: new OA\Schema(type: 'integer')),
            new OA\Parameter(name: 'isActive', in: 'query', schema: new OA\Schema(type: 'boolean')),
            new OA\Parameter(name: 'search', in: 'query', schema: new OA\Schema(type: 'string')),
        ],
        responses: [
            new OA\Response(response: 200, description: 'OK', content: new OA\JsonContent(ref: '#/components/schemas/PaginatedResponse')),
            new OA\Response(response: 401, description: 'Unauthorized', content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
            new OA\Response(response: 403, description: 'Forbidden', content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
        ],
    )]
    public function index(ServerRequestInterface $request): ResponseInterface
    {
        /** @var array<string, mixed> $query */
        $query = $request->getQueryParams();
        $result = $this->validator->validate($query, [
            ...PaginationParams::rules(),
            'legalEntityId' => [new Integer(min: 1, skipOnEmpty: true)],
            'isActive' => [new BooleanValue(skipOnEmpty: true)],
            'search' => [new StringValue(skipOnEmpty: true), new Length(max: 150, skipOnEmpty: true)],
        ]);
        if (!$result->isValid()) {
            return $this->responseFactory->failValidation($result);
        }

        $legalEntityId = isset($query['legalEntityId']) ? (int) $query['legalEntityId'] : null;
        $search = isset($query['search']) && is_string($query['search']) ? $query['search'] : null;

        return $this->responseFactory->paginated(
            $this->service->findPage(
                PaginationParams::fromQuery($query),
                $legalEntityId,
                $this->boolOrNull($query['isActive'] ?? null),
                $search,
            ),
            $this->presenter,
        );
    }

    #[OA\Get(
        path: '/departments/tree',
        summary: 'Плоское дерево подразделений',
        tags: ['Department'],
        parameters: [
            new OA\Parameter(name: 'legalEntityId', in: 'query', schema: new OA\Schema(type: 'integer')),
        ],
        responses: [
            new OA\Response(response: 200, description: 'OK', content: new OA\JsonContent(ref: '#/components/schemas/SuccessResponse')),
            new OA\Response(response: 401, description: 'Unauthorized', content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
            new OA\Response(response: 403, description: 'Forbidden', content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
        ],
    )]
    public function tree(ServerRequestInterface $request): ResponseInterface
    {
        /** @var array<string, mixed> $query */
        $query = $request->getQueryParams();
        $result = $this->validator->validate($query, [
            'legalEntityId' => [new Integer(min: 1, skipOnEmpty: true)],
        ]);
        if (!$result->isValid()) {
            return $this->responseFactory->failValidation($result);
        }

        $legalEntityId = isset($query['legalEntityId']) ? (int) $query['legalEntityId'] : null;
        $items = [];
        foreach ($this->service->listTree($legalEntityId) as $department) {
            $items[] = $this->presenter->present($department);
        }

        return $this->responseFactory->success($items);
    }

    #[OA\Post(
        path: '/departments',
        summary: 'Создать подразделение',
        tags: ['Department'],
        requestBody: new OA\RequestBody(
            required: true,
            content: new OA\JsonContent(
                required: ['name'],
                properties: [
                    new OA\Property(property: 'name', type: 'string', maxLength: 150),
                    new OA\Property(property: 'code', type: 'string', maxLength: 32, nullable: true),
                    new OA\Property(property: 'legalEntityId', type: 'integer', nullable: true),
                    new OA\Property(property: 'parentId', type: 'integer', nullable: true),
                    new OA\Property(property: 'responsibleUserId', type: 'integer', nullable: true),
                    new OA\Property(property: 'isActive', type: 'boolean', default: true),
                    new OA\Property(property: 'description', type: 'string', nullable: true),
                ],
            ),
        ),
        responses: [
            new OA\Response(response: 201, description: 'Created', content: new OA\JsonContent(ref: '#/components/schemas/SuccessResponse')),
            new OA\Response(response: 409, description: 'Имя или код уже используется', content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
            new OA\Response(response: 422, description: 'Ошибка валидации, родителя или цикла', content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
        ],
    )]
    public function create(ServerRequestInterface $request): ResponseInterface
    {
        $data = $this->body($request);
        $result = $this->validator->validate($data, $this->rules(requireName: true));
        if (!$result->isValid()) {
            return $this->responseFactory->failValidation($result);
        }

        try {
            return $this->responseFactory
                ->success($this->presenter->present($this->service->create($data)))
                ->withStatus(Status::CREATED);
        } catch (DepartmentNameAlreadyExistsException | DepartmentCodeAlreadyExistsException $e) {
            return $this->responseFactory->fail($e->getMessage(), httpCode: Status::CONFLICT);
        } catch (DepartmentValidationException | DepartmentCannotBeOwnParentException | DepartmentCycleException $e) {
            return $this->responseFactory->fail($e->getMessage(), httpCode: Status::UNPROCESSABLE_ENTITY);
        }
    }

    #[OA\Get(
        path: '/departments/{id}',
        summary: 'Подразделение по id',
        tags: ['Department'],
        parameters: [new OA\Parameter(name: 'id', in: 'path', required: true, schema: new OA\Schema(type: 'integer'))],
        responses: [
            new OA\Response(response: 200, description: 'OK', content: new OA\JsonContent(ref: '#/components/schemas/SuccessResponse')),
            new OA\Response(response: 404, description: 'Not found', content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
        ],
    )]
    public function view(#[RouteArgument] int $id): ResponseInterface
    {
        try {
            return $this->responseFactory->success($this->presenter->present($this->service->findById($id)));
        } catch (DepartmentNotFoundException $e) {
            return $this->responseFactory->notFound($e->getMessage());
        }
    }

    #[OA\Patch(
        path: '/departments/{id}',
        summary: 'Обновить подразделение',
        tags: ['Department'],
        parameters: [new OA\Parameter(name: 'id', in: 'path', required: true, schema: new OA\Schema(type: 'integer'))],
        requestBody: new OA\RequestBody(
            required: true,
            content: new OA\JsonContent(
                properties: [
                    new OA\Property(property: 'name', type: 'string', maxLength: 150),
                    new OA\Property(property: 'code', type: 'string', maxLength: 32, nullable: true),
                    new OA\Property(property: 'legalEntityId', type: 'integer', nullable: true),
                    new OA\Property(property: 'parentId', type: 'integer', nullable: true),
                    new OA\Property(property: 'responsibleUserId', type: 'integer', nullable: true),
                    new OA\Property(property: 'isActive', type: 'boolean'),
                    new OA\Property(property: 'description', type: 'string', nullable: true),
                ],
            ),
        ),
        responses: [
            new OA\Response(response: 200, description: 'OK', content: new OA\JsonContent(ref: '#/components/schemas/SuccessResponse')),
            new OA\Response(response: 404, description: 'Not found', content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
            new OA\Response(response: 409, description: 'Имя или код уже используется', content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
            new OA\Response(response: 422, description: 'Ошибка валидации, родителя или цикла', content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
        ],
    )]
    public function update(#[RouteArgument] int $id, ServerRequestInterface $request): ResponseInterface
    {
        $data = $this->body($request);
        $result = $this->validator->validate($data, $this->rules());
        if (!$result->isValid()) {
            return $this->responseFactory->failValidation($result);
        }

        try {
            return $this->responseFactory->success(
                $this->presenter->present($this->service->update($id, $data)),
            );
        } catch (DepartmentNotFoundException $e) {
            return $this->responseFactory->notFound($e->getMessage());
        } catch (DepartmentNameAlreadyExistsException | DepartmentCodeAlreadyExistsException $e) {
            return $this->responseFactory->fail($e->getMessage(), httpCode: Status::CONFLICT);
        } catch (DepartmentValidationException | DepartmentCannotBeOwnParentException | DepartmentCycleException $e) {
            return $this->responseFactory->fail($e->getMessage(), httpCode: Status::UNPROCESSABLE_ENTITY);
        }
    }

    #[OA\Delete(
        path: '/departments/{id}',
        summary: 'Удалить подразделение',
        tags: ['Department'],
        parameters: [new OA\Parameter(name: 'id', in: 'path', required: true, schema: new OA\Schema(type: 'integer'))],
        responses: [
            new OA\Response(response: 200, description: 'OK', content: new OA\JsonContent(ref: '#/components/schemas/SuccessResponse')),
            new OA\Response(response: 404, description: 'Not found', content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
        ],
    )]
    public function delete(#[RouteArgument] int $id): ResponseInterface
    {
        try {
            $this->service->delete($id);

            return $this->responseFactory->success(['deleted' => true]);
        } catch (DepartmentNotFoundException $e) {
            return $this->responseFactory->notFound($e->getMessage());
        }
    }

    #[OA\Post(
        path: '/departments/{id}/restore',
        summary: 'Восстановить подразделение',
        tags: ['Department'],
        parameters: [new OA\Parameter(name: 'id', in: 'path', required: true, schema: new OA\Schema(type: 'integer'))],
        responses: [
            new OA\Response(response: 200, description: 'OK', content: new OA\JsonContent(ref: '#/components/schemas/SuccessResponse')),
            new OA\Response(response: 404, description: 'Not found', content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
        ],
    )]
    public function restore(#[RouteArgument] int $id): ResponseInterface
    {
        try {
            return $this->responseFactory->success($this->presenter->present($this->service->restore($id)));
        } catch (DepartmentNotFoundException $e) {
            return $this->responseFactory->notFound($e->getMessage());
        }
    }

    /**
     * @return array<string, list<RuleInterface>>
     */
    private function rules(bool $requireName = false): array
    {
        return [
            'name' => [
                ...($requireName ? [new Required()] : []),
                new StringValue(skipOnEmpty: !$requireName),
                new Length(max: 150, skipOnEmpty: !$requireName),
            ],
            'code' => [new StringValue(skipOnEmpty: true), new Length(max: 32, skipOnEmpty: true)],
            'legalEntityId' => [new Integer(min: 1, skipOnEmpty: true)],
            'parentId' => [new Integer(min: 1, skipOnEmpty: true)],
            'responsibleUserId' => [new Integer(min: 1, skipOnEmpty: true)],
            'isActive' => [new BooleanValue(skipOnEmpty: true)],
            'description' => [new StringValue(skipOnEmpty: true)],
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function body(ServerRequestInterface $request): array
    {
        $body = $request->getParsedBody();
        if (!is_array($body)) {
            return [];
        }

        /** @var array<string, mixed> $body */
        return $body;
    }

    private function boolOrNull(mixed $value): ?bool
    {
        if (is_bool($value)) {
            return $value;
        }
        if (is_string($value)) {
            return match ($value) {
                '1', 'true' => true,
                '0', 'false' => false,
                default => null,
            };
        }
        if (is_int($value)) {
            return $value === 1 ? true : ($value === 0 ? false : null);
        }

        return null;
    }
}

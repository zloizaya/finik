<?php

declare(strict_types=1);

namespace App\Module\Article\Api\Controller;

use App\Api\Shared\ResponseFactory;
use App\Module\Article\Api\Presenter\ArticlePresenter;
use App\Module\Article\Domain\Entity\Article;
use App\Module\Article\Domain\Exception\ArticleNameAlreadyExistsException;
use App\Module\Article\Domain\Exception\ArticleNotFoundException;
use App\Module\Article\Domain\Exception\ArticleValidationException;
use App\Module\Article\Domain\Service\ArticleServiceInterface;
use App\Module\Category\Domain\Exception\CategoryNotFoundException;
use App\Shared\Api\Pagination\PaginationParams;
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
use Yiisoft\Validator\RuleInterface;
use Yiisoft\Validator\ValidatorInterface;

use function array_key_exists;
use function is_array;
use function is_bool;
use function is_string;

final readonly class ArticleController
{
    public function __construct(
        private ArticleServiceInterface $service,
        private ArticlePresenter $presenter,
        private ValidatorInterface $validator,
        private ResponseFactory $responseFactory,
    ) {
    }

    #[OA\Get(
        path: '/articles',
        summary: 'Список статей',
        tags: ['Article'],
        parameters: [
            new OA\Parameter(name: 'page', in: 'query', schema: new OA\Schema(type: 'integer', minimum: 1)),
            new OA\Parameter(name: 'perPage', in: 'query', schema: new OA\Schema(type: 'integer', minimum: 1, maximum: 200)),
            new OA\Parameter(name: 'type', in: 'query', schema: new OA\Schema(type: 'string', enum: ['income', 'expense'])),
            new OA\Parameter(name: 'categoryId', in: 'query', schema: new OA\Schema(type: 'integer')),
            new OA\Parameter(name: 'search', in: 'query', schema: new OA\Schema(type: 'string')),
            new OA\Parameter(name: 'isActive', in: 'query', schema: new OA\Schema(type: 'boolean')),
        ],
        responses: [
            new OA\Response(response: 200, description: 'OK', content: new OA\JsonContent(ref: '#/components/schemas/SuccessResponse')),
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
            'type' => [new In(Article::TYPES, skipOnEmpty: true)],
            'categoryId' => [new Integer(min: 1, skipOnEmpty: true)],
            'search' => [new StringValue(skipOnEmpty: true), new Length(max: 255, skipOnEmpty: true)],
        ]);
        if (!$result->isValid()) {
            return $this->responseFactory->failValidation($result);
        }

        $type = isset($query['type']) && is_string($query['type']) ? $query['type'] : null;
        $search = isset($query['search']) && is_string($query['search']) ? $query['search'] : null;
        $categoryId = isset($query['categoryId']) ? (int) $query['categoryId'] : null;

        return $this->responseFactory->paginated(
            $this->service->findPage(
                PaginationParams::fromQuery($query),
                $type,
                $categoryId,
                $search,
                $this->boolOrNull($query['isActive'] ?? null),
            ),
            $this->presenter,
        );
    }

    #[OA\Post(
        path: '/articles',
        summary: 'Создать статью',
        tags: ['Article'],
        requestBody: new OA\RequestBody(
            required: true,
            content: new OA\JsonContent(
                required: ['name', 'type'],
                properties: [
                    new OA\Property(property: 'name', type: 'string', maxLength: 255),
                    new OA\Property(property: 'type', type: 'string', enum: ['income', 'expense']),
                    new OA\Property(property: 'categoryId', type: 'integer', nullable: true),
                    new OA\Property(property: 'isActive', type: 'boolean', default: true),
                    new OA\Property(property: 'description', type: 'string', nullable: true),
                ],
            ),
        ),
        responses: [
            new OA\Response(response: 201, description: 'Created', content: new OA\JsonContent(ref: '#/components/schemas/SuccessResponse')),
            new OA\Response(response: 409, description: 'Имя уже используется', content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
            new OA\Response(response: 422, description: 'Ошибка валидации или несоответствие категории', content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
        ],
    )]
    public function create(ServerRequestInterface $request): ResponseInterface
    {
        $data = $this->body($request);
        $result = $this->validator->validate($data, $this->rules(requireName: true, requireType: true));
        if (!$result->isValid()) {
            return $this->responseFactory->failValidation($result);
        }

        try {
            return $this->responseFactory
                ->success($this->presenter->present($this->service->create($data)))
                ->withStatus(Status::CREATED);
        } catch (ArticleNameAlreadyExistsException $e) {
            return $this->responseFactory->fail($e->getMessage(), httpCode: Status::CONFLICT);
        } catch (CategoryNotFoundException $e) {
            return $this->responseFactory->notFound($e->getMessage());
        } catch (ArticleValidationException $e) {
            return $this->responseFactory->fail($e->getMessage(), httpCode: Status::UNPROCESSABLE_ENTITY);
        }
    }

    #[OA\Get(
        path: '/articles/{id}',
        summary: 'Статья по id',
        tags: ['Article'],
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
        } catch (ArticleNotFoundException $e) {
            return $this->responseFactory->notFound($e->getMessage());
        }
    }

    #[OA\Patch(
        path: '/articles/{id}',
        summary: 'Обновить статью',
        tags: ['Article'],
        parameters: [new OA\Parameter(name: 'id', in: 'path', required: true, schema: new OA\Schema(type: 'integer'))],
        requestBody: new OA\RequestBody(
            required: true,
            content: new OA\JsonContent(
                properties: [
                    new OA\Property(property: 'name', type: 'string', maxLength: 255),
                    new OA\Property(property: 'type', type: 'string', enum: ['income', 'expense']),
                    new OA\Property(property: 'categoryId', type: 'integer', nullable: true),
                    new OA\Property(property: 'isActive', type: 'boolean'),
                    new OA\Property(property: 'description', type: 'string', nullable: true),
                ],
            ),
        ),
        responses: [
            new OA\Response(response: 200, description: 'OK', content: new OA\JsonContent(ref: '#/components/schemas/SuccessResponse')),
            new OA\Response(response: 404, description: 'Not found', content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
            new OA\Response(response: 409, description: 'Имя уже используется', content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
            new OA\Response(response: 422, description: 'Ошибка валидации', content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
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
        } catch (ArticleNotFoundException $e) {
            return $this->responseFactory->notFound($e->getMessage());
        } catch (ArticleNameAlreadyExistsException $e) {
            return $this->responseFactory->fail($e->getMessage(), httpCode: Status::CONFLICT);
        } catch (CategoryNotFoundException $e) {
            return $this->responseFactory->notFound($e->getMessage());
        } catch (ArticleValidationException $e) {
            return $this->responseFactory->fail($e->getMessage(), httpCode: Status::UNPROCESSABLE_ENTITY);
        }
    }

    #[OA\Delete(
        path: '/articles/{id}',
        summary: 'Удалить статью',
        tags: ['Article'],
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
        } catch (ArticleNotFoundException $e) {
            return $this->responseFactory->notFound($e->getMessage());
        }
    }

    #[OA\Post(
        path: '/articles/{id}/restore',
        summary: 'Восстановить статью',
        tags: ['Article'],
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
        } catch (ArticleNotFoundException $e) {
            return $this->responseFactory->notFound($e->getMessage());
        }
    }

    /**
     * @return array<string, list<RuleInterface>>
     */
    private function rules(bool $requireName = false, bool $requireType = false): array
    {
        return [
            'name' => [
                ...($requireName ? [new Required()] : []),
                new StringValue(skipOnEmpty: !$requireName),
                new Length(max: 255, skipOnEmpty: !$requireName),
            ],
            'type' => [
                ...($requireType ? [new Required()] : []),
                new In(Article::TYPES, skipOnEmpty: !$requireType),
            ],
            'categoryId' => [new Integer(min: 1, skipOnEmpty: true)],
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

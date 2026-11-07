<?php

declare(strict_types=1);

namespace App\Module\Fund\Api\Controller;

use App\Api\Shared\Presenter\AsIsPresenter;
use App\Api\Shared\ResponseFactory;
use App\Module\Fund\Api\Presenter\FundAllocationPresenter;
use App\Module\Fund\Api\Presenter\FundPresenter;
use App\Module\Fund\Domain\Exception\FundAllocationNotFoundException;
use App\Module\Fund\Domain\Exception\FundNameAlreadyExistsException;
use App\Module\Fund\Domain\Exception\FundNotFoundException;
use App\Module\Fund\Domain\Exception\FundValidationException;
use App\Module\Fund\Domain\Service\FundServiceInterface;
use App\Shared\Api\Pagination\PaginationParams;
use DateTimeImmutable;
use OpenApi\Attributes as OA;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Yiisoft\Http\Status;
use Yiisoft\Router\HydratorAttribute\RouteArgument;
use Yiisoft\Validator\Rule\BooleanValue;
use Yiisoft\Validator\Rule\Date\Date;
use Yiisoft\Validator\Rule\Integer;
use Yiisoft\Validator\Rule\Length;
use Yiisoft\Validator\Rule\Required;
use Yiisoft\Validator\Rule\StringValue;
use Yiisoft\Validator\RuleInterface;
use Yiisoft\Validator\ValidatorInterface;

use function array_map;
use function ctype_digit;
use function is_array;
use function is_bool;
use function is_int;
use function is_scalar;
use function is_string;

final readonly class FundController
{
    public function __construct(
        private FundServiceInterface $service,
        private FundPresenter $presenter,
        private FundAllocationPresenter $allocationPresenter,
        private ValidatorInterface $validator,
        private ResponseFactory $responseFactory,
    ) {}

    #[OA\Get(
        path: '/funds',
        summary: 'Список фондов',
        tags: ['Fund'],
        parameters: [
            new OA\Parameter(name: 'page', in: 'query', schema: new OA\Schema(type: 'integer', minimum: 1)),
            new OA\Parameter(name: 'perPage', in: 'query', schema: new OA\Schema(type: 'integer', minimum: 1, maximum: 200)),
            new OA\Parameter(name: 'isActive', in: 'query', schema: new OA\Schema(type: 'boolean')),
            new OA\Parameter(name: 'legalEntityId', in: 'query', schema: new OA\Schema(type: 'integer')),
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
            'isActive' => [new BooleanValue(skipOnEmpty: true)],
            'legalEntityId' => [new Integer(min: 1, skipOnEmpty: true)],
        ]);
        if (!$result->isValid()) {
            return $this->responseFactory->failValidation($result);
        }

        $legalEntityId = isset($query['legalEntityId']) ? (int) $query['legalEntityId'] : null;
        $legalEntityFilter = $legalEntityId !== null ? [$legalEntityId] : null;

        return $this->responseFactory->paginated(
            $this->presenter->presentPage(
                $this->service->findPage(
                    PaginationParams::fromQuery($query),
                    $this->boolOrNull($query['isActive'] ?? null),
                    $legalEntityFilter,
                ),
                $legalEntityFilter,
            ),
            new AsIsPresenter(),
        );
    }

    #[OA\Get(
        path: '/funds/balances',
        summary: 'Остатки по фондам на дату',
        tags: ['Fund'],
        parameters: [
            new OA\Parameter(name: 'asOf', in: 'query', schema: new OA\Schema(type: 'string', format: 'date')),
            new OA\Parameter(name: 'baseCurrency', in: 'query', schema: new OA\Schema(type: 'string', minLength: 3, maxLength: 3)),
            new OA\Parameter(name: 'legalEntityId', in: 'query', schema: new OA\Schema(type: 'integer')),
        ],
        responses: [
            new OA\Response(response: 200, description: 'OK', content: new OA\JsonContent(ref: '#/components/schemas/SuccessResponse')),
            new OA\Response(response: 422, description: 'Ошибка валидации', content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
        ],
    )]
    public function balances(ServerRequestInterface $request): ResponseInterface
    {
        /** @var array<string, mixed> $query */
        $query = $request->getQueryParams();
        $result = $this->validator->validate($query, [
            'asOf' => [new Date(format: 'php:Y-m-d', skipOnEmpty: true)],
            'baseCurrency' => [new StringValue(skipOnEmpty: true), new Length(exactly: 3, skipOnEmpty: true)],
            'legalEntityId' => [new Integer(min: 1, skipOnEmpty: true)],
        ]);
        if (!$result->isValid()) {
            return $this->responseFactory->failValidation($result);
        }

        $asOf = isset($query['asOf']) && is_string($query['asOf'])
            ? new DateTimeImmutable($query['asOf'])
            : new DateTimeImmutable();
        $baseCurrency = isset($query['baseCurrency']) && is_string($query['baseCurrency'])
            ? $query['baseCurrency']
            : null;
        $legalEntityId = isset($query['legalEntityId']) ? (int) $query['legalEntityId'] : null;

        return $this->responseFactory->success(
            $this->service->getBalances(
                $asOf,
                $baseCurrency,
                $legalEntityId !== null ? [$legalEntityId] : null,
            ),
        );
    }

    #[OA\Get(
        path: '/funds/free-cash',
        summary: 'Свободные деньги с учётом фондов',
        tags: ['Fund'],
        parameters: [
            new OA\Parameter(name: 'asOf', in: 'query', schema: new OA\Schema(type: 'string', format: 'date')),
            new OA\Parameter(name: 'baseCurrency', in: 'query', schema: new OA\Schema(type: 'string', minLength: 3, maxLength: 3)),
        ],
        responses: [
            new OA\Response(response: 200, description: 'OK', content: new OA\JsonContent(ref: '#/components/schemas/SuccessResponse')),
            new OA\Response(response: 422, description: 'Ошибка валидации', content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
        ],
    )]
    public function freeCash(ServerRequestInterface $request): ResponseInterface
    {
        /** @var array<string, mixed> $query */
        $query = $request->getQueryParams();
        $result = $this->validator->validate($query, [
            'asOf' => [new Date(format: 'php:Y-m-d', skipOnEmpty: true)],
            'baseCurrency' => [new StringValue(skipOnEmpty: true), new Length(exactly: 3, skipOnEmpty: true)],
        ]);
        if (!$result->isValid()) {
            return $this->responseFactory->failValidation($result);
        }

        $asOf = isset($query['asOf']) && is_string($query['asOf'])
            ? new DateTimeImmutable($query['asOf'])
            : new DateTimeImmutable();
        $baseCurrency = isset($query['baseCurrency']) && is_string($query['baseCurrency'])
            ? $query['baseCurrency']
            : null;

        return $this->responseFactory->success($this->service->getFreeCash($asOf, $baseCurrency));
    }

    #[OA\Post(
        path: '/funds',
        summary: 'Создать фонд',
        tags: ['Fund'],
        requestBody: new OA\RequestBody(
            required: true,
            content: new OA\JsonContent(
                required: ['name'],
                properties: [
                    new OA\Property(property: 'name', type: 'string', maxLength: 150),
                    new OA\Property(property: 'description', type: 'string', nullable: true),
                    new OA\Property(property: 'targetAmount', type: 'integer', minimum: 0, nullable: true),
                    new OA\Property(property: 'walletId', type: 'integer', nullable: true),
                    new OA\Property(property: 'legalEntityId', type: 'integer', nullable: true),
                    new OA\Property(property: 'isActive', type: 'boolean', default: true),
                    new OA\Property(property: 'sortOrder', type: 'integer', default: 0),
                ],
            ),
        ),
        responses: [
            new OA\Response(response: 201, description: 'Created', content: new OA\JsonContent(ref: '#/components/schemas/SuccessResponse')),
            new OA\Response(response: 409, description: 'Имя уже используется', content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
            new OA\Response(response: 422, description: 'Ошибка валидации', content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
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
                ->success($this->presenter->present($this->service->createFund($data)))
                ->withStatus(Status::CREATED);
        } catch (FundNameAlreadyExistsException $e) {
            return $this->responseFactory->fail($e->getMessage(), httpCode: Status::CONFLICT);
        } catch (FundValidationException $e) {
            return $this->responseFactory->fail($e->getMessage(), httpCode: Status::UNPROCESSABLE_ENTITY);
        }
    }

    #[OA\Get(
        path: '/funds/{id}',
        summary: 'Фонд по id',
        tags: ['Fund'],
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
        } catch (FundNotFoundException $e) {
            return $this->responseFactory->notFound($e->getMessage());
        }
    }

    #[OA\Patch(
        path: '/funds/{id}',
        summary: 'Обновить фонд',
        tags: ['Fund'],
        parameters: [new OA\Parameter(name: 'id', in: 'path', required: true, schema: new OA\Schema(type: 'integer'))],
        requestBody: new OA\RequestBody(
            required: true,
            content: new OA\JsonContent(
                properties: [
                    new OA\Property(property: 'name', type: 'string', maxLength: 150),
                    new OA\Property(property: 'description', type: 'string', nullable: true),
                    new OA\Property(property: 'targetAmount', type: 'integer', minimum: 0, nullable: true),
                    new OA\Property(property: 'walletId', type: 'integer', nullable: true),
                    new OA\Property(property: 'legalEntityId', type: 'integer', nullable: true),
                    new OA\Property(property: 'isActive', type: 'boolean'),
                    new OA\Property(property: 'sortOrder', type: 'integer'),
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
                $this->presenter->present($this->service->updateFund($id, $data)),
            );
        } catch (FundNotFoundException $e) {
            return $this->responseFactory->notFound($e->getMessage());
        } catch (FundNameAlreadyExistsException $e) {
            return $this->responseFactory->fail($e->getMessage(), httpCode: Status::CONFLICT);
        } catch (FundValidationException $e) {
            return $this->responseFactory->fail($e->getMessage(), httpCode: Status::UNPROCESSABLE_ENTITY);
        }
    }

    #[OA\Delete(
        path: '/funds/{id}',
        summary: 'Удалить фонд (сделать неактивным)',
        tags: ['Fund'],
        parameters: [new OA\Parameter(name: 'id', in: 'path', required: true, schema: new OA\Schema(type: 'integer'))],
        responses: [
            new OA\Response(response: 200, description: 'OK', content: new OA\JsonContent(ref: '#/components/schemas/SuccessResponse')),
            new OA\Response(response: 404, description: 'Not found', content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
        ],
    )]
    public function delete(#[RouteArgument] int $id): ResponseInterface
    {
        try {
            $this->service->deleteFund($id);

            return $this->responseFactory->success(['deleted' => true]);
        } catch (FundNotFoundException $e) {
            return $this->responseFactory->notFound($e->getMessage());
        }
    }

    #[OA\Get(
        path: '/funds/{id}/allocations',
        summary: 'Распределения фонда',
        tags: ['Fund'],
        parameters: [
            new OA\Parameter(name: 'id', in: 'path', required: true, schema: new OA\Schema(type: 'integer')),
            new OA\Parameter(name: 'from', in: 'query', schema: new OA\Schema(type: 'string', format: 'date')),
            new OA\Parameter(name: 'to', in: 'query', schema: new OA\Schema(type: 'string', format: 'date')),
        ],
        responses: [
            new OA\Response(response: 200, description: 'OK', content: new OA\JsonContent(ref: '#/components/schemas/SuccessResponse')),
            new OA\Response(response: 404, description: 'Not found', content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
        ],
    )]
    public function allocations(#[RouteArgument] int $id, ServerRequestInterface $request): ResponseInterface
    {
        /** @var array<string, mixed> $query */
        $query = $request->getQueryParams();
        $result = $this->validator->validate($query, [
            'from' => [new Date(format: 'php:Y-m-d', skipOnEmpty: true)],
            'to' => [new Date(format: 'php:Y-m-d', skipOnEmpty: true)],
        ]);
        if (!$result->isValid()) {
            return $this->responseFactory->failValidation($result);
        }

        $from = isset($query['from']) && is_string($query['from']) ? new DateTimeImmutable($query['from']) : null;
        $to = isset($query['to']) && is_string($query['to']) ? new DateTimeImmutable($query['to']) : null;

        try {
            $items = array_map(
                $this->allocationPresenter->present(...),
                $this->service->listAllocations($id, $from, $to),
            );

            return $this->responseFactory->success($items);
        } catch (FundNotFoundException $e) {
            return $this->responseFactory->notFound($e->getMessage());
        }
    }

    #[OA\Post(
        path: '/funds/{id}/allocations',
        summary: 'Пополнить или изъять средства фонда',
        tags: ['Fund'],
        parameters: [new OA\Parameter(name: 'id', in: 'path', required: true, schema: new OA\Schema(type: 'integer'))],
        requestBody: new OA\RequestBody(
            required: true,
            content: new OA\JsonContent(
                required: ['amount', 'date'],
                properties: [
                    new OA\Property(property: 'amount', type: 'integer', description: 'Копейки; отрицательное значение — изъятие'),
                    new OA\Property(property: 'date', type: 'string', format: 'date'),
                    new OA\Property(property: 'description', type: 'string', nullable: true),
                ],
            ),
        ),
        responses: [
            new OA\Response(response: 201, description: 'Created', content: new OA\JsonContent(ref: '#/components/schemas/SuccessResponse')),
            new OA\Response(response: 404, description: 'Not found', content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
            new OA\Response(response: 422, description: 'Ошибка валидации или недостаток средств', content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
        ],
    )]
    public function allocate(#[RouteArgument] int $id, ServerRequestInterface $request): ResponseInterface
    {
        $data = $this->body($request);
        $result = $this->validator->validate($data, [
            'amount' => [new Required(), new Integer()],
            'date' => [new Required(), new Date(format: 'php:Y-m-d')],
            'description' => [new StringValue(skipOnEmpty: true)],
        ]);
        if (!$result->isValid()) {
            return $this->responseFactory->failValidation($result);
        }

        try {
            $allocation = $this->service->allocate(
                $id,
                (int) $data['amount'],
                new DateTimeImmutable((string) $data['date']),
                isset($data['description']) && is_string($data['description']) ? $data['description'] : null,
                $this->currentUserId($request),
            );

            return $this->responseFactory
                ->success($this->allocationPresenter->present($allocation))
                ->withStatus(Status::CREATED);
        } catch (FundNotFoundException $e) {
            return $this->responseFactory->notFound($e->getMessage());
        } catch (FundValidationException $e) {
            return $this->responseFactory->fail($e->getMessage(), httpCode: Status::UNPROCESSABLE_ENTITY);
        }
    }

    #[OA\Delete(
        path: '/funds/{id}/allocations/{allocationId}',
        summary: 'Удалить распределение фонда',
        tags: ['Fund'],
        parameters: [
            new OA\Parameter(name: 'id', in: 'path', required: true, schema: new OA\Schema(type: 'integer')),
            new OA\Parameter(name: 'allocationId', in: 'path', required: true, schema: new OA\Schema(type: 'integer')),
        ],
        responses: [
            new OA\Response(response: 200, description: 'OK', content: new OA\JsonContent(ref: '#/components/schemas/SuccessResponse')),
            new OA\Response(response: 404, description: 'Not found', content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
        ],
    )]
    public function deleteAllocation(#[RouteArgument] int $id, #[RouteArgument] int $allocationId): ResponseInterface
    {
        try {
            $this->service->deleteAllocation($id, $allocationId);

            return $this->responseFactory->success(['deleted' => true]);
        } catch (FundNotFoundException | FundAllocationNotFoundException $e) {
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
            'description' => [new StringValue(skipOnEmpty: true)],
            'targetAmount' => [new Integer(min: 0, skipOnEmpty: true)],
            'walletId' => [new Integer(min: 1, skipOnEmpty: true)],
            'legalEntityId' => [new Integer(min: 1, skipOnEmpty: true)],
            'isActive' => [new BooleanValue(skipOnEmpty: true)],
            'sortOrder' => [new Integer(skipOnEmpty: true)],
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

    private function currentUserId(ServerRequestInterface $request): int
    {
        $userId = $request->getAttribute('userId');

        return is_scalar($userId) && ctype_digit((string) $userId) ? (int) $userId : 0;
    }
}

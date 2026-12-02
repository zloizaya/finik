<?php

declare(strict_types=1);

namespace App\Module\Task\Api\Controller;

use App\Api\Shared\Presenter\CollectionPresenter;
use App\Api\Shared\ResponseFactory;
use App\Module\Task\Api\Presenter\TaskTypePresenter;
use App\Module\Task\Domain\Exception\TaskTypeConflictException;
use App\Module\Task\Domain\Exception\TaskTypeNotFoundException;
use App\Module\Task\Domain\Exception\TaskTypeValidationException;
use App\Module\Task\Domain\Service\TaskTypeServiceInterface;
use App\Shared\CurrentUser\CurrentUserIdHolder;
use OpenApi\Attributes as OA;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Yiisoft\Http\Status;
use Yiisoft\Router\HydratorAttribute\RouteArgument;
use Yiisoft\Validator\Rule\BooleanValue;
use Yiisoft\Validator\Rule\Integer;
use Yiisoft\Validator\Rule\Length;
use Yiisoft\Validator\Rule\Regex;
use Yiisoft\Validator\Rule\Required;
use Yiisoft\Validator\Rule\StringValue;
use Yiisoft\Validator\ValidatorInterface;

use function array_key_exists;
use function is_array;

final readonly class TaskTypeController
{
    public function __construct(
        private TaskTypeServiceInterface $service,
        private CurrentUserIdHolder $currentUser,
        private ValidatorInterface $validator,
        private ResponseFactory $responseFactory,
        private TaskTypePresenter $presenter,
    ) {}

    #[OA\Get(
        path: '/task-types',
        summary: 'Список типов задач',
        description: '`active=true` — только активные. Для каждого типа возвращается usageCount.',
        tags: ['Task'],
        parameters: [
            new OA\Parameter(
                name: 'active',
                in: 'query',
                required: false,
                schema: new OA\Schema(type: 'boolean'),
            ),
        ],
        responses: [new OA\Response(response: 200, description: 'Типы задач с usageCount')],
    )]
    public function index(ServerRequestInterface $request): ResponseInterface
    {
        $active = $request->getQueryParams()['active'] ?? null;
        $onlyActive = $active === true || $active === '1' || $active === 'true';

        return $this->responseFactory->success(
            $this->service->findAll($onlyActive),
            new CollectionPresenter($this->presenter),
        );
    }

    #[OA\Post(
        path: '/task-types',
        summary: 'Создать тип задачи',
        tags: ['Task'],
        responses: [
            new OA\Response(response: 201, description: 'Тип создан'),
            new OA\Response(response: 409, description: 'Дубликат имени'),
            new OA\Response(response: 422, description: 'Ошибка валидации'),
        ],
    )]
    public function create(ServerRequestInterface $request): ResponseInterface
    {
        $body = $request->getParsedBody();
        $data = is_array($body) ? $body : [];

        $result = $this->validator->validate($data, [
            'name' => [new Required(), new StringValue(), new Length(min: 1, max: 128)],
            'color' => [new Regex('/^#[0-9A-Fa-f]{6}$/', skipOnEmpty: true)],
            'sortOrder' => [new Integer(min: 0, skipOnEmpty: true)],
            'isActive' => [new BooleanValue(skipOnEmpty: true)],
        ]);

        if (!$result->isValid()) {
            return $this->responseFactory->failValidation($result);
        }

        /** @var array{name: string, color?: string|null, sortOrder?: int, isActive?: bool} $payload */
        $payload = $this->typedPayload($data);

        try {
            $type = $this->service->create($payload, $this->currentUser->get());
        } catch (TaskTypeConflictException $exception) {
            return $this->conflict($exception);
        } catch (TaskTypeValidationException $exception) {
            return $this->responseFactory->fail($exception->getMessage(), httpCode: Status::UNPROCESSABLE_ENTITY);
        }

        return $this->responseFactory
            ->success($type, $this->presenter)
            ->withStatus(Status::CREATED);
    }

    #[OA\Patch(
        path: '/task-types/{id}',
        summary: 'Обновить тип задачи',
        tags: ['Task'],
        parameters: [
            new OA\Parameter(name: 'id', in: 'path', required: true, schema: new OA\Schema(type: 'integer')),
        ],
        responses: [
            new OA\Response(response: 200, description: 'Тип обновлён'),
            new OA\Response(response: 404, description: 'Тип не найден'),
            new OA\Response(response: 409, description: 'Дубликат имени'),
            new OA\Response(response: 422, description: 'Ошибка валидации'),
        ],
    )]
    public function update(ServerRequestInterface $request, #[RouteArgument] int $id): ResponseInterface
    {
        $body = $request->getParsedBody();
        $data = is_array($body) ? $body : [];

        if ($data === []) {
            return $this->responseFactory->fail(
                'Request body must contain at least one field.',
                httpCode: Status::UNPROCESSABLE_ENTITY,
            );
        }

        $rules = [];
        if (array_key_exists('name', $data)) {
            $rules['name'] = [new StringValue(), new Length(min: 1, max: 128)];
        }
        if (array_key_exists('color', $data)) {
            $rules['color'] = [new Regex('/^#[0-9A-Fa-f]{6}$/', skipOnEmpty: true)];
        }
        if (array_key_exists('sortOrder', $data)) {
            $rules['sortOrder'] = [new Integer(min: 0)];
        }
        if (array_key_exists('isActive', $data)) {
            $rules['isActive'] = [new BooleanValue()];
        }

        $result = $this->validator->validate($data, $rules);
        if (!$result->isValid()) {
            return $this->responseFactory->failValidation($result);
        }

        /** @var array{name?: string, color?: string|null, sortOrder?: int, isActive?: bool} $payload */
        $payload = $this->typedPayload($data);

        try {
            $type = $this->service->update($id, $payload, $this->currentUser->get());
        } catch (TaskTypeNotFoundException $exception) {
            return $this->responseFactory->notFound($exception->getMessage());
        } catch (TaskTypeConflictException $exception) {
            return $this->conflict($exception);
        } catch (TaskTypeValidationException $exception) {
            return $this->responseFactory->fail($exception->getMessage(), httpCode: Status::UNPROCESSABLE_ENTITY);
        }

        return $this->responseFactory->success($type, $this->presenter);
    }

    #[OA\Delete(
        path: '/task-types/{id}',
        summary: 'Удалить тип задачи',
        description: '409, если тип используется задачами. В ответе — usageCount.',
        tags: ['Task'],
        parameters: [
            new OA\Parameter(name: 'id', in: 'path', required: true, schema: new OA\Schema(type: 'integer')),
        ],
        responses: [
            new OA\Response(response: 200, description: 'Тип удалён'),
            new OA\Response(response: 404, description: 'Тип не найден'),
            new OA\Response(response: 409, description: 'Тип используется'),
        ],
    )]
    public function delete(#[RouteArgument] int $id): ResponseInterface
    {
        try {
            $this->service->delete($id, $this->currentUser->get());
        } catch (TaskTypeNotFoundException $exception) {
            return $this->responseFactory->notFound($exception->getMessage());
        } catch (TaskTypeConflictException $exception) {
            return $this->conflict($exception);
        }

        return $this->responseFactory->success();
    }

    private function conflict(TaskTypeConflictException $exception): ResponseInterface
    {
        return $this->responseFactory->fail(
            $exception->getMessage(),
            ['usageCount' => $exception->getUsageCount()],
            httpCode: Status::CONFLICT,
        );
    }

    /**
     * @param array<array-key, mixed> $data
     *
     * @return array<string, mixed>
     */
    private function typedPayload(array $data): array
    {
        $result = [];

        if (array_key_exists('name', $data)) {
            $result['name'] = (string) $data['name'];
        }
        if (array_key_exists('color', $data)) {
            $result['color'] = $data['color'] === '' ? null : $data['color'];
        }
        if (array_key_exists('sortOrder', $data) && $data['sortOrder'] !== null) {
            $result['sortOrder'] = (int) $data['sortOrder'];
        }
        if (array_key_exists('isActive', $data) && $data['isActive'] !== null) {
            $result['isActive'] = (bool) $data['isActive'];
        }

        return $result;
    }
}

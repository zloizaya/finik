<?php

declare(strict_types=1);

namespace App\Module\Task\Api\Controller;

use App\Api\Shared\Presenter\CollectionPresenter;
use App\Api\Shared\ResponseFactory;
use App\Module\Task\Api\Presenter\TaskStagePresenter;
use App\Module\Task\Domain\Exception\TaskStageConflictException;
use App\Module\Task\Domain\Exception\TaskStageNotFoundException;
use App\Module\Task\Domain\Exception\TaskStageValidationException;
use App\Module\Task\Domain\Exception\TaskWorkspaceNotFoundException;
use App\Module\Task\Domain\Service\TaskStageServiceInterface;
use App\Shared\CurrentUser\CurrentUserIdHolder;
use OpenApi\Attributes as OA;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Yiisoft\Http\Status;
use Yiisoft\Router\HydratorAttribute\RouteArgument;
use Yiisoft\Validator\Rule\Count;
use Yiisoft\Validator\Rule\Each;
use Yiisoft\Validator\Rule\Integer;
use Yiisoft\Validator\Rule\Length;
use Yiisoft\Validator\Rule\Regex;
use Yiisoft\Validator\Rule\Required;
use Yiisoft\Validator\Rule\StringValue;
use Yiisoft\Validator\ValidatorInterface;

use function array_key_exists;
use function array_map;
use function array_values;
use function is_array;

final readonly class TaskStageController
{
    public function __construct(
        private TaskStageServiceInterface $service,
        private CurrentUserIdHolder $currentUser,
        private ValidatorInterface $validator,
        private ResponseFactory $responseFactory,
        private TaskStagePresenter $presenter,
    ) {}

    #[OA\Get(
        path: '/task-stages',
        summary: 'Стадии рабочего пространства задач',
        tags: ['Task'],
        responses: [new OA\Response(response: 200, description: 'Стадии с tasksCount')],
    )]
    public function index(ServerRequestInterface $request): ResponseInterface
    {
        $workspaceId = (int) ($request->getQueryParams()['workspaceId'] ?? 0);
        if ($workspaceId < 1) {
            return $this->responseFactory->fail('workspaceId: Workspace id is required.');
        }
        try {
            $stages = $this->service->findAllByWorkspace($workspaceId);
        } catch (TaskWorkspaceNotFoundException $exception) {
            return $this->responseFactory->notFound($exception->getMessage());
        }

        return $this->responseFactory->success($stages, new CollectionPresenter($this->presenter));
    }

    #[OA\Post(
        path: '/task-stages',
        summary: 'Создать стадию задач',
        tags: ['Task'],
        responses: [
            new OA\Response(response: 201, description: 'Стадия создана'),
            new OA\Response(response: 409, description: 'Дубликат имени'),
            new OA\Response(response: 422, description: 'Ошибка валидации'),
        ],
    )]
    public function create(ServerRequestInterface $request): ResponseInterface
    {
        $body = $request->getParsedBody();
        $data = is_array($body) ? $body : [];

        $result = $this->validator->validate($data, [
            'workspaceId' => [new Required(), new Integer(min: 1)],
            'name' => [new Required(), new StringValue(), new Length(min: 1, max: 128)],
            'color' => [new Regex('/^#[0-9A-Fa-f]{6}$/', skipOnEmpty: true)],
            'sortOrder' => [new Integer(min: 0, skipOnEmpty: true)],
        ]);
        if (!$result->isValid()) {
            return $this->responseFactory->failValidation($result);
        }

        /** @var array{workspaceId: int, name: string, color?: string|null, sortOrder?: int} $payload */
        $payload = $this->typedPayload($data);
        try {
            $stage = $this->service->create($payload, $this->currentUser->get());
        } catch (TaskStageConflictException $exception) {
            return $this->conflict($exception);
        } catch (TaskStageValidationException|TaskWorkspaceNotFoundException $exception) {
            return $this->responseFactory->fail($exception->getMessage(), httpCode: Status::UNPROCESSABLE_ENTITY);
        }

        return $this->responseFactory
            ->success($stage, $this->presenter)
            ->withStatus(Status::CREATED);
    }

    #[OA\Patch(
        path: '/task-stages/{id}',
        summary: 'Обновить стадию задач',
        tags: ['Task'],
        parameters: [
            new OA\Parameter(name: 'id', in: 'path', required: true, schema: new OA\Schema(type: 'integer')),
        ],
        responses: [
            new OA\Response(response: 200, description: 'Стадия обновлена'),
            new OA\Response(response: 404, description: 'Стадия не найдена'),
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
        $result = $this->validator->validate($data, $rules);
        if (!$result->isValid()) {
            return $this->responseFactory->failValidation($result);
        }

        /** @var array{name?: string, color?: string|null, sortOrder?: int} $payload */
        $payload = $this->typedPayload($data);
        try {
            $stage = $this->service->update($id, $payload, $this->currentUser->get());
        } catch (TaskStageNotFoundException $exception) {
            return $this->responseFactory->notFound($exception->getMessage());
        } catch (TaskStageConflictException $exception) {
            return $this->conflict($exception);
        } catch (TaskStageValidationException $exception) {
            return $this->responseFactory->fail($exception->getMessage(), httpCode: Status::UNPROCESSABLE_ENTITY);
        }

        return $this->responseFactory->success($stage, $this->presenter);
    }

    #[OA\Delete(
        path: '/task-stages/{id}',
        summary: 'Удалить стадию задач',
        description: '409, если стадия используется задачами или последняя в пространстве.',
        tags: ['Task'],
        parameters: [
            new OA\Parameter(name: 'id', in: 'path', required: true, schema: new OA\Schema(type: 'integer')),
        ],
        responses: [
            new OA\Response(response: 200, description: 'Стадия удалена'),
            new OA\Response(response: 404, description: 'Стадия не найдена'),
            new OA\Response(response: 409, description: 'Стадия используется/последняя'),
        ],
    )]
    public function delete(#[RouteArgument] int $id): ResponseInterface
    {
        try {
            $this->service->delete($id, $this->currentUser->get());
        } catch (TaskStageNotFoundException $exception) {
            return $this->responseFactory->notFound($exception->getMessage());
        } catch (TaskStageConflictException $exception) {
            return $this->conflict($exception);
        }

        return $this->responseFactory->success();
    }

    #[OA\Post(
        path: '/task-stages/reorder',
        summary: 'Изменить порядок стадий задач',
        tags: ['Task'],
        responses: [
            new OA\Response(response: 200, description: 'Порядок сохранён'),
            new OA\Response(response: 404, description: 'Пространство не найдено'),
            new OA\Response(response: 422, description: 'Некорректный список стадий'),
        ],
    )]
    public function reorder(ServerRequestInterface $request): ResponseInterface
    {
        $body = $request->getParsedBody();
        $data = is_array($body) ? $body : [];
        if (!array_key_exists('stageIds', $data) && array_key_exists('ids', $data)) {
            $data['stageIds'] = $data['ids'];
        }

        $result = $this->validator->validate($data, [
            'workspaceId' => [new Required(), new Integer(min: 1)],
            'stageIds' => [new Required(), new Each(new Integer(min: 1)), new Count(min: 1)],
        ]);
        if (!$result->isValid()) {
            return $this->responseFactory->failValidation($result);
        }

        /** @var list<int> $stageIds */
        $stageIds = array_values(array_map(
            static fn(mixed $id): int => (int) $id,
            (array) $data['stageIds'],
        ));
        try {
            $stages = $this->service->reorder((int) $data['workspaceId'], $stageIds, $this->currentUser->get());
        } catch (TaskWorkspaceNotFoundException $exception) {
            return $this->responseFactory->notFound($exception->getMessage());
        } catch (TaskStageValidationException $exception) {
            return $this->responseFactory->fail($exception->getMessage(), httpCode: Status::UNPROCESSABLE_ENTITY);
        }

        return $this->responseFactory->success($stages, new CollectionPresenter($this->presenter));
    }

    private function conflict(TaskStageConflictException $exception): ResponseInterface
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
        if (array_key_exists('workspaceId', $data)) {
            $result['workspaceId'] = (int) $data['workspaceId'];
        }
        if (array_key_exists('name', $data)) {
            $result['name'] = trim((string) $data['name']);
        }
        if (array_key_exists('color', $data)) {
            $result['color'] = $data['color'] === '' ? null : $data['color'];
        }
        if (array_key_exists('sortOrder', $data) && $data['sortOrder'] !== null) {
            $result['sortOrder'] = (int) $data['sortOrder'];
        }

        return $result;
    }
}

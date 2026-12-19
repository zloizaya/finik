<?php

declare(strict_types=1);

namespace App\Module\Task\Api\Controller;

use App\Api\Shared\Presenter\CollectionPresenter;
use App\Api\Shared\ResponseFactory;
use App\Module\Task\Api\Presenter\TaskWorkspacePresenter;
use App\Module\Task\Domain\Exception\TaskWorkspaceConflictException;
use App\Module\Task\Domain\Exception\TaskWorkspaceNotFoundException;
use App\Module\Task\Domain\Exception\TaskWorkspaceValidationException;
use App\Module\Task\Domain\Service\TaskWorkspaceServiceInterface;
use App\Shared\CurrentUser\CurrentUserIdHolder;
use OpenApi\Attributes as OA;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Yiisoft\Http\Status;
use Yiisoft\Router\HydratorAttribute\RouteArgument;
use Yiisoft\Validator\Rule\Integer;
use Yiisoft\Validator\Rule\Length;
use Yiisoft\Validator\Rule\Regex;
use Yiisoft\Validator\Rule\Required;
use Yiisoft\Validator\Rule\StringValue;
use Yiisoft\Validator\ValidatorInterface;

use function array_key_exists;
use function is_array;

final readonly class TaskWorkspaceController
{
    public function __construct(
        private TaskWorkspaceServiceInterface $service,
        private CurrentUserIdHolder $currentUser,
        private ValidatorInterface $validator,
        private ResponseFactory $responseFactory,
        private TaskWorkspacePresenter $presenter,
    ) {}

    #[OA\Get(
        path: '/task-workspaces',
        summary: 'Список рабочих пространств задач',
        description: 'Пространства общие для компании. Для каждого возвращается tasksCount.',
        tags: ['Task'],
        responses: [new OA\Response(response: 200, description: 'Пространства задач с tasksCount')],
    )]
    public function index(): ResponseInterface
    {
        return $this->responseFactory->success(
            $this->service->findAll(),
            new CollectionPresenter($this->presenter),
        );
    }

    #[OA\Post(
        path: '/task-workspaces',
        summary: 'Создать рабочее пространство задач',
        tags: ['Task'],
        responses: [
            new OA\Response(response: 201, description: 'Пространство создано'),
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
            'description' => [new StringValue(skipOnEmpty: true), new Length(max: 500, skipOnEmpty: true)],
            'color' => [new Regex('/^#[0-9A-Fa-f]{6}$/', skipOnEmpty: true)],
            'sortOrder' => [new Integer(min: 0, skipOnEmpty: true)],
        ]);

        if (!$result->isValid()) {
            return $this->responseFactory->failValidation($result);
        }

        /** @var array{name: string, description?: string|null, color?: string|null, sortOrder?: int} $payload */
        $payload = $this->typedPayload($data);

        try {
            $workspace = $this->service->create($payload, $this->currentUser->get());
        } catch (TaskWorkspaceConflictException $exception) {
            return $this->conflict($exception);
        } catch (TaskWorkspaceValidationException $exception) {
            return $this->responseFactory->fail($exception->getMessage(), httpCode: Status::UNPROCESSABLE_ENTITY);
        }

        return $this->responseFactory
            ->success($workspace, $this->presenter)
            ->withStatus(Status::CREATED);
    }

    #[OA\Patch(
        path: '/task-workspaces/{id}',
        summary: 'Обновить рабочее пространство задач',
        tags: ['Task'],
        parameters: [
            new OA\Parameter(name: 'id', in: 'path', required: true, schema: new OA\Schema(type: 'integer')),
        ],
        responses: [
            new OA\Response(response: 200, description: 'Пространство обновлено'),
            new OA\Response(response: 404, description: 'Пространство не найдено'),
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
        if (array_key_exists('description', $data)) {
            $rules['description'] = [new StringValue(skipOnEmpty: true), new Length(max: 500, skipOnEmpty: true)];
        }
        if (array_key_exists('color', $data)) {
            $rules['color'] = [new Regex('/^#[0-9A-Fa-f]{6}$/', skipOnEmpty: true)];
        }
        if (array_key_exists('sortOrder', $data)) {
            $rules['sortOrder'] = [new Integer(min: 0)];
        }
        if (array_key_exists('doneStageId', $data)) {
            $rules['doneStageId'] = [new Integer(min: 1, skipOnEmpty: true)];
        }
        if (array_key_exists('cancelledStageId', $data)) {
            $rules['cancelledStageId'] = [new Integer(min: 1, skipOnEmpty: true)];
        }

        $result = $this->validator->validate($data, $rules);
        if (!$result->isValid()) {
            return $this->responseFactory->failValidation($result);
        }

        /** @var array{name?: string, description?: string|null, color?: string|null, sortOrder?: int, doneStageId?: int|null, cancelledStageId?: int|null} $payload */
        $payload = $this->typedPayload($data);

        try {
            $workspace = $this->service->update($id, $payload, $this->currentUser->get());
        } catch (TaskWorkspaceNotFoundException $exception) {
            return $this->responseFactory->notFound($exception->getMessage());
        } catch (TaskWorkspaceConflictException $exception) {
            return $this->conflict($exception);
        } catch (TaskWorkspaceValidationException $exception) {
            return $this->responseFactory->fail($exception->getMessage(), httpCode: Status::UNPROCESSABLE_ENTITY);
        }

        return $this->responseFactory->success($workspace, $this->presenter);
    }

    #[OA\Delete(
        path: '/task-workspaces/{id}',
        summary: 'Удалить рабочее пространство задач',
        description: '409, если пространство дефолтное или используется задачами. В ответе — usageCount.',
        tags: ['Task'],
        parameters: [
            new OA\Parameter(name: 'id', in: 'path', required: true, schema: new OA\Schema(type: 'integer')),
        ],
        responses: [
            new OA\Response(response: 200, description: 'Пространство удалено'),
            new OA\Response(response: 404, description: 'Пространство не найдено'),
            new OA\Response(response: 409, description: 'Пространство дефолтное или используется'),
        ],
    )]
    public function delete(#[RouteArgument] int $id): ResponseInterface
    {
        try {
            $this->service->delete($id, $this->currentUser->get());
        } catch (TaskWorkspaceNotFoundException $exception) {
            return $this->responseFactory->notFound($exception->getMessage());
        } catch (TaskWorkspaceConflictException $exception) {
            return $this->conflict($exception);
        }

        return $this->responseFactory->success();
    }

    private function conflict(TaskWorkspaceConflictException $exception): ResponseInterface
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
        if (array_key_exists('description', $data)) {
            $result['description'] = $data['description'] === '' ? null : $data['description'];
        }
        if (array_key_exists('color', $data)) {
            $result['color'] = $data['color'] === '' ? null : $data['color'];
        }
        if (array_key_exists('sortOrder', $data) && $data['sortOrder'] !== null) {
            $result['sortOrder'] = (int) $data['sortOrder'];
        }
        if (array_key_exists('doneStageId', $data)) {
            $result['doneStageId'] = $data['doneStageId'] === null || $data['doneStageId'] === ''
                ? null
                : (int) $data['doneStageId'];
        }
        if (array_key_exists('cancelledStageId', $data)) {
            $result['cancelledStageId'] = $data['cancelledStageId'] === null || $data['cancelledStageId'] === ''
                ? null
                : (int) $data['cancelledStageId'];
        }

        return $result;
    }
}

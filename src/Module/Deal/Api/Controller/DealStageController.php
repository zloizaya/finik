<?php

declare(strict_types=1);

namespace App\Module\Deal\Api\Controller;

use App\Api\Shared\Presenter\CollectionPresenter;
use App\Api\Shared\ResponseFactory;
use App\Module\Deal\Api\DealApiExceptionMapper;
use App\Module\Deal\Api\Presenter\DealStagePresenter;
use App\Module\Deal\Api\Request\DealInput;
use App\Module\Deal\Domain\Enum\DealStageGroup;
use App\Module\Deal\Domain\Service\DealStageServiceInterface;
use App\Shared\CurrentUser\CurrentUserIdHolder;
use OpenApi\Attributes as OA;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Yiisoft\Http\Status;
use Yiisoft\Router\HydratorAttribute\RouteArgument;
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

final readonly class DealStageController
{
    public function __construct(
        private DealStageServiceInterface $service,
        private CurrentUserIdHolder $currentUser,
        private ValidatorInterface $validator,
        private ResponseFactory $responseFactory,
        private DealStagePresenter $presenter,
        private DealApiExceptionMapper $errors,
    ) {}

    #[OA\Post(
        path: '/deal-stages',
        summary: 'Создать стадию воронки',
        tags: ['Deal'],
        responses: [
            new OA\Response(response: 201, description: 'Стадия создана'),
            new OA\Response(response: 409, description: 'Дубликат имени стадии'),
            new OA\Response(response: 422, description: 'Ошибка валидации или неизвестная воронка'),
        ],
    )]
    public function create(ServerRequestInterface $request): ResponseInterface
    {
        $body = $request->getParsedBody();
        /** @var array<string, mixed> $data */
        $data = is_array($body) ? DealInput::normalize($body) : [];

        $result = $this->validator->validate($data, [
            'pipelineId' => [new Required(), new Integer(min: 1)],
            'name' => [new Required(), new StringValue(), new Length(min: 1, max: 128)],
            'sortOrder' => [new Integer(min: 0, skipOnEmpty: true)],
            'color' => [new Regex('/^#[0-9A-Fa-f]{6}$/', skipOnEmpty: true)],
            'group' => [new In(DealStageGroup::values(), skipOnEmpty: true)],
        ]);

        if (!$result->isValid()) {
            return $this->responseFactory->failValidation($result);
        }

        $payload = $this->typedPayload($data);
        unset($payload['pipelineId']);

        /** @var array{
         *     pipelineId: int,
         *     name: string,
         *     sortOrder?: int,
         *     color?: string,
         *     group?: string
         * } $createData
         */
        $createData = ['pipelineId' => (int) $data['pipelineId']] + $payload;

        try {
            $stage = $this->service->create(
                $createData,
                $this->currentUser->get(),
            );
        } catch (\Throwable $exception) {
            return $this->errors->toResponse($exception);
        }

        return $this->responseFactory
            ->success($stage, $this->presenter)
            ->withStatus(Status::CREATED);
    }

    #[OA\Patch(
        path: '/deal-stages/{id}',
        summary: 'Обновить стадию',
        description: 'Смена group пересчитывает status/closed_at всех сделок стадии.',
        tags: ['Deal'],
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
        $data = is_array($body) ? DealInput::normalize($body) : [];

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
        if (array_key_exists('sortOrder', $data)) {
            $rules['sortOrder'] = [new Integer(min: 0)];
        }
        if (array_key_exists('color', $data)) {
            $rules['color'] = [new Regex('/^#[0-9A-Fa-f]{6}$/')];
        }
        if (array_key_exists('group', $data)) {
            $rules['group'] = [new In(DealStageGroup::values())];
        }

        $result = $this->validator->validate($data, $rules);
        if (!$result->isValid()) {
            return $this->responseFactory->failValidation($result);
        }

        /** @var array{name?: string, sortOrder?: int, color?: string, group?: string} $payload */
        $payload = $this->typedPayload(DealInput::only($data, ['name', 'sortOrder', 'color', 'group']));

        try {
            $stage = $this->service->update($id, $payload, $this->currentUser->get());
        } catch (\Throwable $exception) {
            return $this->errors->toResponse($exception);
        }

        return $this->responseFactory->success($stage, $this->presenter);
    }

    #[OA\Delete(
        path: '/deal-stages/{id}',
        summary: 'Удалить стадию',
        tags: ['Deal'],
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
        } catch (\Throwable $exception) {
            return $this->errors->toResponse($exception);
        }

        return $this->responseFactory->success();
    }

    #[OA\Post(
        path: '/deal-stages/reorder',
        summary: 'Изменить порядок стадий',
        description: 'Принимает полный список id стадий воронки в новом порядке.',
        tags: ['Deal'],
        responses: [
            new OA\Response(response: 200, description: 'Стадии переупорядочены'),
            new OA\Response(response: 404, description: 'Воронка не найдена'),
            new OA\Response(response: 422, description: 'Неполный/некорректный список'),
        ],
    )]
    public function reorder(ServerRequestInterface $request): ResponseInterface
    {
        $body = $request->getParsedBody();
        $data = is_array($body) ? DealInput::normalize($body) : [];

        if (!array_key_exists('stageIds', $data) && array_key_exists('ids', $data)) {
            $data['stageIds'] = $data['ids'];
        }

        $result = $this->validator->validate($data, [
            'pipelineId' => [new Required(), new Integer(min: 1)],
            'stageIds' => [new Required(), new Each(new Integer(min: 1)), new Count(min: 1)],
        ]);

        if (!$result->isValid()) {
            return $this->responseFactory->failValidation($result);
        }

        /** @var list<int> $stageIds */
        $stageIds = array_map(static fn(mixed $id): int => (int) $id, (array) $data['stageIds']);

        try {
            $stages = $this->service->reorder(
                (int) $data['pipelineId'],
                $stageIds,
                $this->currentUser->get(),
            );
        } catch (\Throwable $exception) {
            return $this->errors->toResponse($exception);
        }

        return $this->responseFactory->success(
            $stages,
            new CollectionPresenter($this->presenter),
        );
    }

    /**
     * @param array<string, mixed> $data
     *
     * @return array<string, mixed>
     */
    private function typedPayload(array $data): array
    {
        if (array_key_exists('sortOrder', $data) && $data['sortOrder'] !== null) {
            $data['sortOrder'] = (int) $data['sortOrder'];
        }
        if (array_key_exists('name', $data)) {
            $data['name'] = (string) $data['name'];
        }

        return $data;
    }
}

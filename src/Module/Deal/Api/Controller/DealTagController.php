<?php

declare(strict_types=1);

namespace App\Module\Deal\Api\Controller;

use App\Api\Shared\Presenter\CollectionPresenter;
use App\Api\Shared\ResponseFactory;
use App\Module\Deal\Api\DealApiExceptionMapper;
use App\Module\Deal\Api\Presenter\DealTagPresenter;
use App\Module\Deal\Api\Request\DealInput;
use App\Module\Deal\Domain\Service\DealTagServiceInterface;
use App\Shared\CurrentUser\CurrentUserIdHolder;
use OpenApi\Attributes as OA;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Yiisoft\Http\Status;
use Yiisoft\Router\HydratorAttribute\RouteArgument;
use Yiisoft\Validator\Rule\BooleanValue;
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
use function is_array;

final readonly class DealTagController
{
    public function __construct(
        private DealTagServiceInterface $service,
        private CurrentUserIdHolder $currentUser,
        private ValidatorInterface $validator,
        private ResponseFactory $responseFactory,
        private DealTagPresenter $presenter,
        private DealApiExceptionMapper $errors,
    ) {}

    #[OA\Get(
        path: '/deal-tags',
        summary: 'Список тегов сделок',
        tags: ['Deal'],
        responses: [new OA\Response(response: 200, description: 'Теги с usageCount')],
    )]
    public function index(): ResponseInterface
    {
        return $this->responseFactory->success(
            $this->service->findAll(),
            new CollectionPresenter($this->presenter),
        );
    }

    #[OA\Post(
        path: '/deal-tags',
        summary: 'Создать тег',
        tags: ['Deal'],
        responses: [
            new OA\Response(response: 201, description: 'Тег создан'),
            new OA\Response(response: 409, description: 'Дубликат имени'),
            new OA\Response(response: 422, description: 'Ошибка валидации'),
        ],
    )]
    public function create(ServerRequestInterface $request): ResponseInterface
    {
        $body = $request->getParsedBody();
        $data = is_array($body) ? DealInput::normalize($body) : [];

        $result = $this->validator->validate($data, [
            'name' => [new Required(), new StringValue(), new Length(min: 1, max: 64)],
            'color' => [new Regex('/^#[0-9A-Fa-f]{6}$/', skipOnEmpty: true)],
            'sortOrder' => [new Integer(min: 0, skipOnEmpty: true)],
            'isActive' => [new BooleanValue(skipOnEmpty: true)],
        ]);

        if (!$result->isValid()) {
            return $this->responseFactory->failValidation($result);
        }

        /** @var array{name: string, color?: string|null, sortOrder?: int, isActive?: bool} $payload */
        $payload = $this->typedPayload(DealInput::only($data, ['name', 'color', 'sortOrder', 'isActive']));

        try {
            $tag = $this->service->create($payload, $this->currentUser->get());
        } catch (\Throwable $exception) {
            return $this->errors->toResponse($exception);
        }

        return $this->responseFactory
            ->success($tag, $this->presenter)
            ->withStatus(Status::CREATED);
    }

    #[OA\Patch(
        path: '/deal-tags/{id}',
        summary: 'Обновить тег',
        tags: ['Deal'],
        parameters: [
            new OA\Parameter(name: 'id', in: 'path', required: true, schema: new OA\Schema(type: 'integer')),
        ],
        responses: [
            new OA\Response(response: 200, description: 'Тег обновлён'),
            new OA\Response(response: 404, description: 'Тег не найден'),
            new OA\Response(response: 409, description: 'Дубликат имени'),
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
            $rules['name'] = [new StringValue(), new Length(min: 1, max: 64)];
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
        $payload = $this->typedPayload(DealInput::only($data, ['name', 'color', 'sortOrder', 'isActive']));

        try {
            $tag = $this->service->update($id, $payload, $this->currentUser->get());
        } catch (\Throwable $exception) {
            return $this->errors->toResponse($exception);
        }

        return $this->responseFactory->success($tag, $this->presenter);
    }

    #[OA\Delete(
        path: '/deal-tags/{id}',
        summary: 'Удалить тег',
        description: '409, если тег используется сделками.',
        tags: ['Deal'],
        parameters: [
            new OA\Parameter(name: 'id', in: 'path', required: true, schema: new OA\Schema(type: 'integer')),
        ],
        responses: [
            new OA\Response(response: 200, description: 'Тег удалён'),
            new OA\Response(response: 404, description: 'Тег не найден'),
            new OA\Response(response: 409, description: 'Тег используется'),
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
        path: '/deal-tags/reorder',
        summary: 'Изменить порядок тегов',
        description: 'Принимает полный список id тегов в новом порядке.',
        tags: ['Deal'],
        responses: [
            new OA\Response(response: 200, description: 'Теги переупорядочены'),
            new OA\Response(response: 422, description: 'Неполный/некорректный список'),
        ],
    )]
    public function reorder(ServerRequestInterface $request): ResponseInterface
    {
        $body = $request->getParsedBody();
        $data = is_array($body) ? DealInput::normalize($body) : [];

        if (!array_key_exists('tagIds', $data) && array_key_exists('ids', $data)) {
            $data['tagIds'] = $data['ids'];
        }

        $result = $this->validator->validate($data, [
            'tagIds' => [new Required(), new Each(new Integer(min: 1)), new Count(min: 1)],
        ]);

        if (!$result->isValid()) {
            return $this->responseFactory->failValidation($result);
        }

        /** @var list<int> $tagIds */
        $tagIds = array_map(static fn(mixed $id): int => (int) $id, (array) $data['tagIds']);

        try {
            $tags = $this->service->reorder($tagIds, $this->currentUser->get());
        } catch (\Throwable $exception) {
            return $this->errors->toResponse($exception);
        }

        return $this->responseFactory->success(
            $tags,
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
        if (array_key_exists('isActive', $data)) {
            $data['isActive'] = (bool) $data['isActive'];
        }
        if (array_key_exists('color', $data) && $data['color'] === '') {
            $data['color'] = null;
        }

        return $data;
    }
}

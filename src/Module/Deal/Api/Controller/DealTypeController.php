<?php

declare(strict_types=1);

namespace App\Module\Deal\Api\Controller;

use App\Api\Shared\Presenter\CollectionPresenter;
use App\Api\Shared\ResponseFactory;
use App\Module\Deal\Api\DealApiExceptionMapper;
use App\Module\Deal\Api\Presenter\DealTypePresenter;
use App\Module\Deal\Api\Request\DealInput;
use App\Module\Deal\Domain\Service\DealTypeServiceInterface;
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

final readonly class DealTypeController
{
    public function __construct(
        private DealTypeServiceInterface $service,
        private CurrentUserIdHolder $currentUser,
        private ValidatorInterface $validator,
        private ResponseFactory $responseFactory,
        private DealTypePresenter $presenter,
        private DealApiExceptionMapper $errors,
    ) {}

    #[OA\Get(
        path: '/deal-types',
        summary: 'Список типов сделок',
        tags: ['Deal'],
        responses: [new OA\Response(response: 200, description: 'Типы сделок с usageCount')],
    )]
    public function index(): ResponseInterface
    {
        return $this->responseFactory->success(
            $this->service->findAll(),
            new CollectionPresenter($this->presenter),
        );
    }

    #[OA\Post(
        path: '/deal-types',
        summary: 'Создать тип сделки',
        tags: ['Deal'],
        responses: [
            new OA\Response(response: 201, description: 'Тип создан'),
            new OA\Response(response: 409, description: 'Дубликат имени'),
            new OA\Response(response: 422, description: 'Ошибка валидации'),
        ],
    )]
    public function create(ServerRequestInterface $request): ResponseInterface
    {
        $body = $request->getParsedBody();
        $data = is_array($body) ? DealInput::normalize($body) : [];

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
        $payload = $this->typedPayload(DealInput::only($data, ['name', 'color', 'sortOrder', 'isActive']));

        try {
            $type = $this->service->create($payload, $this->currentUser->get());
        } catch (\Throwable $exception) {
            return $this->errors->toResponse($exception);
        }

        return $this->responseFactory
            ->success($type, $this->presenter)
            ->withStatus(Status::CREATED);
    }

    #[OA\Patch(
        path: '/deal-types/{id}',
        summary: 'Обновить тип сделки',
        tags: ['Deal'],
        parameters: [
            new OA\Parameter(name: 'id', in: 'path', required: true, schema: new OA\Schema(type: 'integer')),
        ],
        responses: [
            new OA\Response(response: 200, description: 'Тип обновлён'),
            new OA\Response(response: 404, description: 'Тип не найден'),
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
        $payload = $this->typedPayload(DealInput::only($data, ['name', 'color', 'sortOrder', 'isActive']));

        try {
            $type = $this->service->update($id, $payload, $this->currentUser->get());
        } catch (\Throwable $exception) {
            return $this->errors->toResponse($exception);
        }

        return $this->responseFactory->success($type, $this->presenter);
    }

    #[OA\Delete(
        path: '/deal-types/{id}',
        summary: 'Удалить тип сделки',
        description: '409, если тип используется сделками.',
        tags: ['Deal'],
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
        } catch (\Throwable $exception) {
            return $this->errors->toResponse($exception);
        }

        return $this->responseFactory->success();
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

<?php

declare(strict_types=1);

namespace App\Module\Deal\Api\Controller;

use App\Api\Shared\Presenter\CollectionPresenter;
use App\Api\Shared\ResponseFactory;
use App\Module\Deal\Api\DealApiExceptionMapper;
use App\Module\Deal\Api\Presenter\DealPipelinePresenter;
use App\Module\Deal\Api\Request\DealInput;
use App\Module\Deal\Domain\Service\DealPipelineServiceInterface;
use App\Shared\CurrentUser\CurrentUserIdHolder;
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
use Yiisoft\Validator\ValidatorInterface;

use function array_key_exists;
use function is_array;

final readonly class DealPipelineController
{
    private const FIELDS = ['name', 'isDefault', 'sortOrder', 'autoWonStageId', 'autoLostStageId'];

    public function __construct(
        private DealPipelineServiceInterface $service,
        private CurrentUserIdHolder $currentUser,
        private ValidatorInterface $validator,
        private ResponseFactory $responseFactory,
        private DealPipelinePresenter $presenter,
        private DealApiExceptionMapper $errors,
    ) {}

    #[OA\Get(
        path: '/deal-pipelines',
        summary: 'Список воронок со стадиями',
        tags: ['Deal'],
        responses: [
            new OA\Response(response: 200, description: 'Воронки со стадиями, dealsCount, autoWon/autoLost'),
        ],
    )]
    public function index(): ResponseInterface
    {
        $pipelines = $this->service->findAll();

        return $this->responseFactory->success(
            $pipelines,
            new CollectionPresenter($this->presenter),
        );
    }

    #[OA\Post(
        path: '/deal-pipelines',
        summary: 'Создать воронку',
        description: 'Автоматически создаёт стадию «Новая».',
        tags: ['Deal'],
        responses: [
            new OA\Response(response: 201, description: 'Воронка создана'),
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
            'isDefault' => [new BooleanValue(skipOnEmpty: true)],
            'sortOrder' => [new Integer(min: 0, skipOnEmpty: true)],
            'autoWonStageId' => [new Integer(min: 1, skipOnEmpty: true)],
            'autoLostStageId' => [new Integer(min: 1, skipOnEmpty: true)],
        ]);
        if (!$result->isValid()) {
            return $this->responseFactory->failValidation($result);
        }

        /** @var array{
         *     name: string,
         *     isDefault?: bool,
         *     sortOrder?: int,
         *     autoWonStageId?: int|null,
         *     autoLostStageId?: int|null
         * } $payload
         */
        $payload = $this->typedPayload(DealInput::only($data, self::FIELDS));

        try {
            $pipeline = $this->service->create($payload, $this->currentUser->get());
        } catch (\Throwable $exception) {
            return $this->errors->toResponse($exception);
        }

        return $this->responseFactory
            ->success($pipeline, $this->presenter)
            ->withStatus(Status::CREATED);
    }

    #[OA\Patch(
        path: '/deal-pipelines/{id}',
        summary: 'Обновить воронку',
        description: 'autoWonStageId/autoLostStageId = null выключает автоматизацию.',
        tags: ['Deal'],
        parameters: [
            new OA\Parameter(name: 'id', in: 'path', required: true, schema: new OA\Schema(type: 'integer')),
        ],
        responses: [
            new OA\Response(response: 200, description: 'Воронка обновлена'),
            new OA\Response(response: 404, description: 'Воронка не найдена'),
            new OA\Response(response: 409, description: 'Конфликт/неверная стадия автоматизации'),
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
        if (array_key_exists('isDefault', $data)) {
            $rules['isDefault'] = [new BooleanValue()];
        }
        if (array_key_exists('sortOrder', $data)) {
            $rules['sortOrder'] = [new Integer(min: 0)];
        }
        if (array_key_exists('autoWonStageId', $data)) {
            $rules['autoWonStageId'] = [new Integer(min: 1, skipOnEmpty: true)];
        }
        if (array_key_exists('autoLostStageId', $data)) {
            $rules['autoLostStageId'] = [new Integer(min: 1, skipOnEmpty: true)];
        }

        $result = $this->validator->validate($data, $rules);
        if (!$result->isValid()) {
            return $this->responseFactory->failValidation($result);
        }

        /** @var array{
         *     name?: string,
         *     isDefault?: bool,
         *     sortOrder?: int,
         *     autoWonStageId?: int|null,
         *     autoLostStageId?: int|null
         * } $payload
         */
        $payload = $this->typedPayload(DealInput::only($data, self::FIELDS));

        try {
            $pipeline = $this->service->update($id, $payload, $this->currentUser->get());
        } catch (\Throwable $exception) {
            return $this->errors->toResponse($exception);
        }

        return $this->responseFactory->success($pipeline, $this->presenter);
    }

    #[OA\Delete(
        path: '/deal-pipelines/{id}',
        summary: 'Удалить воронку',
        description: '409, если воронка используется или последняя.',
        tags: ['Deal'],
        parameters: [
            new OA\Parameter(name: 'id', in: 'path', required: true, schema: new OA\Schema(type: 'integer')),
        ],
        responses: [
            new OA\Response(response: 200, description: 'Воронка удалена'),
            new OA\Response(response: 404, description: 'Воронка не найдена'),
            new OA\Response(response: 409, description: 'Воронка используется/последняя'),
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
        foreach (['sortOrder', 'autoWonStageId', 'autoLostStageId'] as $field) {
            if (array_key_exists($field, $data) && $data[$field] !== null && $data[$field] !== '') {
                $data[$field] = (int) $data[$field];
            }
        }

        if (array_key_exists('name', $data)) {
            $data['name'] = (string) $data['name'];
        }
        if (array_key_exists('isDefault', $data)) {
            $data['isDefault'] = (bool) $data['isDefault'];
        }

        return $data;
    }
}

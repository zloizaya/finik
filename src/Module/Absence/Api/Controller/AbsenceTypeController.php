<?php

declare(strict_types=1);

namespace App\Module\Absence\Api\Controller;

use App\Api\Shared\Presenter\CollectionPresenter;
use App\Api\Shared\ResponseFactory;
use App\Module\Absence\Api\Presenter\AbsenceTypePresenter;
use App\Module\Absence\Api\Request\AbsenceReorderInput;
use App\Module\Absence\Api\Request\AbsenceTypeInput;
use App\Module\Absence\Domain\Entity\AbsenceType;
use App\Module\Absence\Domain\Exception\AbsenceTypeConflictException;
use App\Module\Absence\Domain\Exception\AbsenceTypeInUseException;
use App\Module\Absence\Domain\Exception\AbsenceTypeNotFoundException;
use App\Module\Absence\Domain\Service\AbsenceTypeServiceInterface;
use App\Shared\CurrentUser\CurrentUserIdHolder;
use InvalidArgumentException;
use OpenApi\Attributes as OA;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Yiisoft\DataResponse\ResponseFactory\DataResponseFactoryInterface;
use Yiisoft\Http\Status;
use Yiisoft\Router\HydratorAttribute\RouteArgument;
use Yiisoft\Validator\ValidatorInterface;

use function array_map;
use function is_array;

/**
 * Справочник типов отсутствий.
 *
 * Чтение доступно admin/manager/accountant, мутации — только admin
 * (права маршрутов настраиваются в RbacService::DEFAULT_ROLES).
 */
final readonly class AbsenceTypeController
{
    public function __construct(
        private AbsenceTypeServiceInterface $service,
        private AbsenceTypePresenter $presenter,
        private CurrentUserIdHolder $currentUser,
        private ValidatorInterface $validator,
        private ResponseFactory $responseFactory,
        private DataResponseFactoryInterface $dataResponseFactory,
    ) {}

    #[OA\Get(
        path: '/absence-types',
        summary: 'Список типов отсутствий',
        description: '`active=true` — только активные типы.',
        tags: ['Absence'],
        parameters: [
            new OA\Parameter(name: 'active', in: 'query', schema: new OA\Schema(type: 'boolean')),
        ],
        responses: [
            new OA\Response(response: 200, description: 'Типы отсутствий с usageCount'),
        ],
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
        path: '/absence-types',
        summary: 'Создать тип отсутствия',
        tags: ['Absence'],
        responses: [
            new OA\Response(response: 201, description: 'Тип создан'),
            new OA\Response(response: 409, description: 'Дубликат кода'),
            new OA\Response(response: 422, description: 'Ошибка валидации'),
        ],
    )]
    public function create(ServerRequestInterface $request): ResponseInterface
    {
        $body = $request->getParsedBody();
        if (!is_array($body)) {
            return $this->responseFactory->fail('body: Invalid JSON body.');
        }

        $data = AbsenceTypeInput::normalize($body);
        $result = $this->validator->validate($data, AbsenceTypeInput::createRules());
        if (!$result->isValid()) {
            return $this->responseFactory->failValidation($result);
        }

        try {
            $type = $this->service->create(AbsenceTypeInput::createPayload($data), $this->currentUser->get());
        } catch (AbsenceTypeConflictException $exception) {
            return $this->responseFactory->fail($exception->getMessage(), httpCode: Status::CONFLICT);
        } catch (InvalidArgumentException $exception) {
            return $this->responseFactory->fail($exception->getMessage(), httpCode: Status::UNPROCESSABLE_ENTITY);
        }

        return $this->responseFactory
            ->success($type, $this->presenter)
            ->withStatus(Status::CREATED);
    }

    #[OA\Patch(
        path: '/absence-types/{id}',
        summary: 'Обновить тип отсутствия',
        tags: ['Absence'],
        parameters: [
            new OA\Parameter(name: 'id', in: 'path', required: true, schema: new OA\Schema(type: 'integer')),
        ],
        responses: [
            new OA\Response(response: 200, description: 'Тип обновлён'),
            new OA\Response(response: 404, description: 'Тип не найден'),
            new OA\Response(response: 409, description: 'Дубликат кода'),
            new OA\Response(response: 422, description: 'Ошибка валидации'),
        ],
    )]
    public function update(ServerRequestInterface $request, #[RouteArgument] int $id): ResponseInterface
    {
        $body = $request->getParsedBody();
        $data = is_array($body) ? AbsenceTypeInput::normalize($body) : [];
        if ($data === []) {
            return $this->responseFactory->fail(
                'body: Request body must contain at least one field.',
                httpCode: Status::UNPROCESSABLE_ENTITY,
            );
        }

        $result = $this->validator->validate($data, AbsenceTypeInput::updateRules($data));
        if (!$result->isValid()) {
            return $this->responseFactory->failValidation($result);
        }

        try {
            $type = $this->service->update($id, AbsenceTypeInput::updatePayload($data), $this->currentUser->get());
        } catch (AbsenceTypeNotFoundException $exception) {
            return $this->responseFactory->notFound($exception->getMessage());
        } catch (AbsenceTypeConflictException $exception) {
            return $this->responseFactory->fail($exception->getMessage(), httpCode: Status::CONFLICT);
        } catch (InvalidArgumentException $exception) {
            return $this->responseFactory->fail($exception->getMessage(), httpCode: Status::UNPROCESSABLE_ENTITY);
        }

        return $this->responseFactory->success($type, $this->presenter);
    }

    #[OA\Delete(
        path: '/absence-types/{id}',
        summary: 'Удалить тип отсутствия',
        description: '409 ABSENCE_TYPE_IN_USE, если тип используется отсутствиями.',
        tags: ['Absence'],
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
        } catch (AbsenceTypeNotFoundException $exception) {
            return $this->responseFactory->notFound($exception->getMessage());
        } catch (AbsenceTypeInUseException $exception) {
            return $this->dataResponseFactory
                ->createResponse([
                    'error' => [
                        'code' => 'ABSENCE_TYPE_IN_USE',
                        'message' => $exception->getMessage(),
                        'usageCount' => $exception->getUsageCount(),
                    ],
                ])
                ->withStatus(Status::CONFLICT);
        }

        return $this->responseFactory->success();
    }

    #[OA\Post(
        path: '/absence-types/reorder',
        summary: 'Изменить порядок типов отсутствий',
        description: 'Payload: массив id `[3,1,2]` или `[{id, sortOrder}]` (также `{items:[…]}`/`{ids:[…]}`).',
        tags: ['Absence'],
        responses: [
            new OA\Response(response: 200, description: 'Типы в новом порядке'),
            new OA\Response(response: 404, description: 'Тип не найден'),
            new OA\Response(response: 422, description: 'Ошибка валидации'),
        ],
    )]
    public function reorder(ServerRequestInterface $request): ResponseInterface
    {
        $body = $request->getParsedBody();
        if (!is_array($body)) {
            return $this->responseFactory->fail('body: Invalid JSON body.');
        }

        try {
            $items = AbsenceReorderInput::normalize($body);
            $types = $this->service->reorder($items, $this->currentUser->get());
        } catch (AbsenceTypeNotFoundException $exception) {
            return $this->responseFactory->notFound($exception->getMessage());
        } catch (InvalidArgumentException $exception) {
            return $this->responseFactory->fail($exception->getMessage(), httpCode: Status::UNPROCESSABLE_ENTITY);
        }

        return $this->responseFactory->success(
            array_map(fn(AbsenceType $type): array => $this->presenter->present($type), $types),
        );
    }
}

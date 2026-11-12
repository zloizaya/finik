<?php

declare(strict_types=1);

/*
 * Finik — система управленческого финансового учёта
 * Copyright (C) 2026 zloizaya (Sergey Demin) <imperka24@yandex.ru>
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace App\Module\Contact\Api\Controller;

use App\Api\Shared\ResponseFactory;
use App\Module\Contact\Api\Presenter\ContactCommentPresenter;
use App\Module\Contact\Domain\Exception\ContactConflictException;
use App\Module\Contact\Domain\Exception\ContactNotFoundException;
use App\Module\Contact\Domain\Exception\ContactValidationException;
use App\Module\Contact\Domain\Service\ContactActivityServiceInterface;
use App\Module\Rbac\Domain\Service\RbacServiceInterface;
use App\Shared\CurrentUser\CurrentUserIdHolder;
use OpenApi\Attributes as OA;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Yiisoft\Http\Status;
use Yiisoft\Router\HydratorAttribute\RouteArgument;
use Yiisoft\Validator\Rule\Length;
use Yiisoft\Validator\Rule\Required;
use Yiisoft\Validator\Rule\StringValue;
use Yiisoft\Validator\ValidatorInterface;

use function is_array;

final readonly class ContactCommentController
{
    public function __construct(
        private ContactActivityServiceInterface $service,
        private CurrentUserIdHolder $currentUser,
        private ValidatorInterface $validator,
        private ResponseFactory $responseFactory,
        private ContactCommentPresenter $presenter,
        private RbacServiceInterface $rbacService,
    ) {
    }

    #[OA\Get(
        path: '/contacts/{id}/comments',
        summary: 'Комментарии контакта',
        tags: ['Contact'],
        parameters: [
            new OA\Parameter(name: 'id', in: 'path', required: true, schema: new OA\Schema(type: 'integer')),
        ],
        responses: [
            new OA\Response(response: 200, description: 'Список комментариев'),
            new OA\Response(response: 404, description: 'Контакт не найден'),
        ],
    )]
    public function index(#[RouteArgument] int $id): ResponseInterface
    {
        try {
            $comments = $this->service->getComments($id);
        } catch (ContactNotFoundException $exception) {
            return $this->responseFactory->notFound($exception->getMessage());
        }

        return $this->responseFactory->success(
            array_map(fn ($comment): array => $this->presenter->present($comment), $comments),
        );
    }

    #[OA\Post(
        path: '/contacts/{id}/comments',
        summary: 'Добавить комментарий к контакту',
        tags: ['Contact'],
        parameters: [
            new OA\Parameter(name: 'id', in: 'path', required: true, schema: new OA\Schema(type: 'integer')),
        ],
        responses: [
            new OA\Response(response: 201, description: 'Комментарий создан'),
            new OA\Response(response: 404, description: 'Контакт не найден'),
            new OA\Response(response: 422, description: 'Ошибка валидации'),
        ],
    )]
    public function create(ServerRequestInterface $request, #[RouteArgument] int $id): ResponseInterface
    {
        $body = $request->getParsedBody();
        $data = is_array($body) ? $body : [];

        $result = $this->validator->validate($data, [
            'content' => [new Required(), new StringValue(), new Length(min: 1, max: 10000)],
        ]);

        if (!$result->isValid()) {
            return $this->responseFactory->failValidation($result);
        }

        try {
            $comment = $this->service->addComment(
                $id,
                (string) $data['content'],
                $this->currentUser->get(),
            );
        } catch (ContactNotFoundException $exception) {
            return $this->responseFactory->notFound($exception->getMessage());
        }

        return $this->responseFactory
            ->success($comment, $this->presenter)
            ->withStatus(Status::CREATED);
    }

    #[OA\Patch(
        path: '/contacts/{id}/comments/{commentId}',
        summary: 'Изменить комментарий контакта',
        tags: ['Contact'],
        parameters: [
            new OA\Parameter(name: 'id', in: 'path', required: true, schema: new OA\Schema(type: 'integer')),
            new OA\Parameter(name: 'commentId', in: 'path', required: true, schema: new OA\Schema(type: 'integer')),
        ],
        responses: [
            new OA\Response(response: 200, description: 'Комментарий изменён'),
            new OA\Response(response: 404, description: 'Комментарий не найден'),
            new OA\Response(response: 409, description: 'Комментарий принадлежит другому автору'),
            new OA\Response(response: 422, description: 'Ошибка валидации'),
        ],
    )]
    public function update(
        ServerRequestInterface $request,
        #[RouteArgument] int $id,
        #[RouteArgument] int $commentId,
    ): ResponseInterface {
        $body = $request->getParsedBody();
        $data = is_array($body) ? $body : [];

        $result = $this->validator->validate($data, [
            'content' => [new Required(), new StringValue(), new Length(min: 1, max: 10000)],
        ]);

        if (!$result->isValid()) {
            return $this->responseFactory->failValidation($result);
        }

        try {
            $comment = $this->service->updateComment(
                $id,
                $commentId,
                (string) $data['content'],
                $this->currentUser->get(),
                $this->actorIsAdmin(),
            );
        } catch (ContactNotFoundException $exception) {
            return $this->responseFactory->notFound($exception->getMessage());
        } catch (ContactConflictException | ContactValidationException $exception) {
            return $this->responseFactory->fail($exception->getMessage(), httpCode: Status::CONFLICT);
        }

        return $this->responseFactory->success($comment, $this->presenter);
    }

    #[OA\Delete(
        path: '/contacts/{id}/comments/{commentId}',
        summary: 'Удалить комментарий контакта',
        tags: ['Contact'],
        parameters: [
            new OA\Parameter(name: 'id', in: 'path', required: true, schema: new OA\Schema(type: 'integer')),
            new OA\Parameter(name: 'commentId', in: 'path', required: true, schema: new OA\Schema(type: 'integer')),
        ],
        responses: [
            new OA\Response(response: 200, description: 'Комментарий удалён'),
            new OA\Response(response: 404, description: 'Комментарий не найден'),
            new OA\Response(response: 409, description: 'Комментарий принадлежит другому автору'),
        ],
    )]
    public function delete(#[RouteArgument] int $id, #[RouteArgument] int $commentId): ResponseInterface
    {
        try {
            $this->service->deleteComment($id, $commentId, $this->currentUser->get(), $this->actorIsAdmin());
        } catch (ContactNotFoundException $exception) {
            return $this->responseFactory->notFound($exception->getMessage());
        } catch (ContactConflictException $exception) {
            return $this->responseFactory->fail($exception->getMessage(), httpCode: Status::CONFLICT);
        }

        return $this->responseFactory->success();
    }

    private function actorIsAdmin(): bool
    {
        $userId = $this->currentUser->get();

        return $userId !== null && $this->rbacService->userHasAnyRole((string) $userId, ['admin']);
    }
}

<?php

declare(strict_types=1);

namespace App\Module\Deal\Api\Controller;

use App\Api\Shared\ResponseFactory;
use App\Module\Deal\Api\DealApiExceptionMapper;
use App\Module\Deal\Api\Presenter\DealCommentPresenter;
use App\Module\Deal\Api\Request\DealInput;
use App\Module\Deal\Application\Service\DealActivityServiceInterface;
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

final readonly class DealCommentController
{
    public function __construct(
        private DealActivityServiceInterface $service,
        private CurrentUserIdHolder $currentUser,
        private ValidatorInterface $validator,
        private ResponseFactory $responseFactory,
        private DealCommentPresenter $presenter,
        private DealApiExceptionMapper $errors,
    ) {}

    #[OA\Post(
        path: '/deals/{id}/comments',
        summary: 'Добавить комментарий к сделке',
        tags: ['Deal'],
        parameters: [
            new OA\Parameter(name: 'id', in: 'path', required: true, schema: new OA\Schema(type: 'integer')),
        ],
        responses: [
            new OA\Response(response: 201, description: 'Комментарий создан'),
            new OA\Response(response: 404, description: 'Сделка не найдена'),
            new OA\Response(response: 422, description: 'Ошибка валидации'),
        ],
    )]
    public function create(ServerRequestInterface $request, #[RouteArgument] int $id): ResponseInterface
    {
        $body = $request->getParsedBody();
        $data = is_array($body) ? DealInput::normalize($body) : [];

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
        } catch (\Throwable $exception) {
            return $this->errors->toResponse($exception);
        }

        return $this->responseFactory
            ->success($comment, $this->presenter)
            ->withStatus(Status::CREATED);
    }
}

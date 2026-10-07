<?php

declare(strict_types=1);

/*
 * Finik — система управленческого финансового учёта
 * Copyright (C) 2026 zloizaya (Sergey Demin) <imperka24@yandex.ru>
 *
 * This program is free software: you can redistribute it and/or modify
 * it under the terms of the GNU Affero General Public License as published
 * by the Free Software Foundation, either version 3 of the License, or
 * (at your option) any later version.
 *
 * This program is distributed in the hope that it will be useful,
 * but WITHOUT ANY WARRANTY; without even the implied warranty of
 * MERCHANTABILITY or FITNESS FOR A PARTICULAR PURPOSE. See the
 * GNU Affero General Public License for more details.
 *
 * You should have received a copy of the GNU Affero General Public License
 * along with this program. If not, see <https://www.gnu.org/licenses/>.
 */

namespace App\Module\PaymentRequest\Api\Controller;

use App\Module\PaymentRequest\Domain\Enum\DecidedVia;
use App\Module\PaymentRequest\Domain\Exception\ApprovalTokenExpiredException;
use App\Module\PaymentRequest\Domain\Exception\ApprovalTokenNotFoundException;
use App\Module\PaymentRequest\Domain\Exception\ApprovalTokenUsedException;
use App\Module\PaymentRequest\Domain\Exception\PaymentRequestApprovalException;
use App\Module\PaymentRequest\Domain\Service\ExternalApprovalServiceInterface;
use App\Api\Shared\ResponseFactory;
use App\Module\Auth\Domain\Repository\UserRepositoryInterface;
use App\Shared\Domain\Money\MoneyFormatter;
use DateTimeImmutable;
use OpenApi\Attributes as OA;
use Psr\Http\Message\ResponseFactoryInterface;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Yiisoft\Http\Status;
use Yiisoft\Router\HydratorAttribute\RouteArgument;
use Yiisoft\Validator\Rule\Length;
use Yiisoft\Validator\Rule\StringValue;
use Yiisoft\Validator\ValidatorInterface;
use Yiisoft\View\ViewInterface;

use function is_string;
use function trim;

/**
 * Публичное согласование заявки по одноразовому токену (этап N3).
 *
 * Маршруты публичные (см. AccessControlMiddleware::PUBLIC_ROUTES) — они не
 * требуют аутентификации: токен сам удостоверяет заявку и согласующего.
 * GET /approval/{token} отдаёт человекочитаемую страницу, POST-эндпоинты —
 * JSON-обёртку (за них ходит и фронтенд-тестирование).
 */
final readonly class ExternalApprovalController
{
    private const COMMENT_MAX = 2000;

    public function __construct(
        private ExternalApprovalServiceInterface $approvals,
        private UserRepositoryInterface $users,
        private ViewInterface $view,
        private ResponseFactory $responseFactory,
        private ResponseFactoryInterface $psrResponseFactory,
        private ValidatorInterface $validator,
    ) {
    }

    #[OA\Get(
        path: '/approval/{token}',
        summary: 'HTML-страница согласования заявки по токену',
        description: 'Публичная страница без аутентификации: заявка и кнопки одобрить/отклонить (POST отправляют fetch).',
        tags: ['PaymentRequest'],
        parameters: [
            new OA\Parameter(name: 'token', in: 'path', required: true, schema: new OA\Schema(type: 'string'), description: 'Одноразовый токен из письма/мессенджера'),
        ],
        responses: [
            new OA\Response(response: 200, description: 'HTML-страница заявки'),
            new OA\Response(response: 404, description: 'Ссылка недействительна', content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
            new OA\Response(response: 410, description: 'Ссылка истекла', content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
            new OA\Response(response: 409, description: 'Ссылка уже использована', content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
        ],
    )]
    public function view(#[RouteArgument] string $token): ResponseInterface
    {
        $now = new DateTimeImmutable();

        try {
            $data = $this->approvals->describe($token, $now);
        } catch (ApprovalTokenNotFoundException $exception) {
            return $this->htmlError(Status::NOT_FOUND, 'Ссылка недействительна', $exception->getMessage());
        } catch (ApprovalTokenExpiredException $exception) {
            return $this->htmlError(Status::GONE, 'Ссылка истекла', $exception->getMessage());
        } catch (ApprovalTokenUsedException $exception) {
            return $this->htmlError(Status::CONFLICT, 'Ссылка уже использована', $exception->getMessage());
        }

        $request = $data['request'];
        $approver = $this->users->findById($data['token']->getApproverId());

        $html = $this->view->render('templates/approval/view', [
            'issue' => $request,
            'approver' => $approver,
            'amount' => MoneyFormatter::format($request->getAmount(), $request->getCurrency()),
            'dueDate' => $request->getDueDate()->format('d.m.Y'),
            'expiresAt' => $data['token']->getExpiresAt()->format('d.m.Y H:i'),
            'token' => $token,
        ]);

        $response = $this->psrResponseFactory->createResponse(Status::OK);
        $response->getBody()->write($html);

        return $response->withHeader('Content-Type', 'text/html; charset=utf-8');
    }

    #[OA\Post(
        path: '/approval/{token}/approve',
        summary: 'Согласовать заявку по токену',
        description: 'Публичный эндпоинт без аутентификации. Токен одноразовый.',
        tags: ['PaymentRequest'],
        parameters: [
            new OA\Parameter(name: 'token', in: 'path', required: true, schema: new OA\Schema(type: 'string'), description: 'Одноразовый токен'),
        ],
        requestBody: new OA\RequestBody(
            required: false,
            content: new OA\JsonContent(
                properties: [
                    new OA\Property(property: 'comment', type: 'string', nullable: true),
                ],
                type: 'object',
            ),
        ),
        responses: [
            new OA\Response(response: 200, description: 'Заявка согласована'),
            new OA\Response(response: 404, description: 'Ссылка недействительна', content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
            new OA\Response(response: 410, description: 'Ссылка истекла', content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
            new OA\Response(response: 409, description: 'Ссылка уже использована / шаг уже решён', content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
            new OA\Response(response: 403, description: 'Токен не соответствует согласующему', content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
        ],
    )]
    public function approve(#[RouteArgument] string $token, ServerRequestInterface $request): ResponseInterface
    {
        return $this->decide($token, $request, approve: true);
    }

    #[OA\Post(
        path: '/approval/{token}/reject',
        summary: 'Отклонить заявку по токену',
        description: 'Публичный эндпоинт без аутентификации. Токен одноразовый.',
        tags: ['PaymentRequest'],
        parameters: [
            new OA\Parameter(name: 'token', in: 'path', required: true, schema: new OA\Schema(type: 'string'), description: 'Одноразовый токен'),
        ],
        requestBody: new OA\RequestBody(
            required: false,
            content: new OA\JsonContent(
                properties: [
                    new OA\Property(property: 'comment', type: 'string', nullable: true),
                ],
                type: 'object',
            ),
        ),
        responses: [
            new OA\Response(response: 200, description: 'Заявка отклонена'),
            new OA\Response(response: 404, description: 'Ссылка недействительна', content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
            new OA\Response(response: 410, description: 'Ссылка истекла', content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
            new OA\Response(response: 409, description: 'Ссылка уже использована / шаг уже решён', content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
            new OA\Response(response: 403, description: 'Токен не соответствует согласующему', content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
        ],
    )]
    public function reject(#[RouteArgument] string $token, ServerRequestInterface $request): ResponseInterface
    {
        return $this->decide($token, $request, approve: false);
    }

    private function decide(string $token, ServerRequestInterface $request, bool $approve): ResponseInterface
    {
        $data = $this->parsedBody($request);

        $result = $this->validator->validate($data, [
            'comment' => [new StringValue(skipOnEmpty: true), new Length(max: self::COMMENT_MAX, skipOnEmpty: true)],
        ]);

        if (!$result->isValid()) {
            return $this->responseFactory->failValidation($result);
        }

        $comment = isset($data['comment']) && is_string($data['comment']) ? trim($data['comment']) : '';

        try {
            $entity = $approve
                ? $this->approvals->approve(
                    $token,
                    $comment === '' ? null : $comment,
                    DecidedVia::EMAIL,
                    new DateTimeImmutable(),
                    $this->requestMeta($request),
                )
                : $this->approvals->reject(
                    $token,
                    $comment === '' ? null : $comment,
                    DecidedVia::EMAIL,
                    new DateTimeImmutable(),
                    $this->requestMeta($request),
                );
        } catch (ApprovalTokenNotFoundException $exception) {
            return $this->responseFactory->notFound($exception->getMessage());
        } catch (ApprovalTokenExpiredException $exception) {
            return $this->responseFactory->fail($exception->getMessage(), httpCode: Status::GONE);
        } catch (ApprovalTokenUsedException $exception) {
            return $this->conflict($exception->getMessage());
        } catch (PaymentRequestApprovalException $exception) {
            if ($exception->isForbiddenApprover()) {
                return $this->forbidden($exception->getMessage());
            }

            return $this->conflict($exception->getMessage());
        }

        return $this->responseFactory->success([
            'id' => $entity->getId(),
            'number' => $entity->getNumber(),
            'status' => $entity->getStatus()->value,
        ]);
    }

    /**
     * @return array{ip: string|null, userAgent: string|null}
     */
    private function requestMeta(ServerRequestInterface $request): array
    {
        $server = $request->getServerParams();
        $ip = isset($server['REMOTE_ADDR']) && is_string($server['REMOTE_ADDR'])
            ? $server['REMOTE_ADDR']
            : null;
        $userAgent = trim($request->getHeaderLine('User-Agent'));

        return [
            'ip' => $ip,
            'userAgent' => $userAgent === '' ? null : $userAgent,
        ];
    }

    private function htmlError(int $status, string $title, string $message): ResponseInterface
    {
        $html = $this->view->render('templates/approval/error', [
            'title' => $title,
            'message' => $message,
        ]);

        $response = $this->psrResponseFactory->createResponse($status);
        $response->getBody()->write($html);

        return $response->withHeader('Content-Type', 'text/html; charset=utf-8');
    }

    /**
     * @return array<string, mixed>
     */
    private function parsedBody(ServerRequestInterface $request): array
    {
        $body = $request->getParsedBody();

        if (!is_array($body)) {
            return [];
        }

        /** @var array<string, mixed> $body */
        return $body;
    }

    private function conflict(string $message): ResponseInterface
    {
        return $this->responseFactory->fail($message, httpCode: Status::CONFLICT);
    }

    private function forbidden(string $message): ResponseInterface
    {
        return $this->responseFactory->fail($message, httpCode: Status::FORBIDDEN);
    }
}
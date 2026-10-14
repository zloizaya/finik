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

namespace App\Module\Bot\Api\Controller;

use App\Api\Shared\ResponseFactory;
use App\Module\Auth\Domain\Repository\UserRepositoryInterface;
use App\Module\Bot\Application\Service\BotService;
use App\Module\Bot\Domain\Entity\BotLinkCode;
use App\Module\Bot\Domain\Entity\BotUserLink;
use App\Module\Bot\Domain\Repository\BotUserLinkRepositoryInterface;
use DateTimeImmutable;
use DateTimeInterface;
use DateTimeZone;
use OpenApi\Attributes as OA;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Yiisoft\Http\Status;

use function array_filter;
use function implode;
use function is_string;
use function trim;

/**
 * Привязка аккаунтов мессенджеров к пользователям Finik.
 *
 * `POST /bot/link-code` доступен любому аутентифицированному (сотрудник сам
 * привязывает свой аккаунт), `DELETE /bot/link` — тоже любому аутентифицированному,
 * `GET /bot/links` — только admin.
 */
final readonly class BotLinkController
{
    public function __construct(
        private BotService $botService,
        private BotUserLinkRepositoryInterface $linkRepository,
        private UserRepositoryInterface $userRepository,
        private ResponseFactory $responseFactory,
    ) {
    }

    #[OA\Post(
        path: '/bot/link-code',
        summary: 'Выдать код привязки аккаунта',
        description: 'Код из 6 цифр, действует 10 минут, одноразовый. Сотрудник отправляет его боту командой `/link <код>`. '
            . 'Прежний действующий код пользователя заменяется.',
        tags: ['Bot'],
        responses: [
            new OA\Response(response: 201, description: 'Код выдан'),
            new OA\Response(response: 401, description: 'Требуется аутентификация', content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
        ],
    )]
    public function createCode(ServerRequestInterface $request): ResponseInterface
    {
        $userId = $this->userId($request);
        if ($userId === null) {
            return $this->responseFactory->fail('Authentication required.', httpCode: Status::UNAUTHORIZED);
        }

        $code = $this->botService->issueLinkCode($userId);
        $now = new DateTimeImmutable('now', new DateTimeZone('UTC'));

        return $this->responseFactory
            ->success([
                'code' => $code->getCode(),
                'expiresAt' => $code->getExpiresAt()->format(DateTimeInterface::ATOM),
                'expiresInSeconds' => $code->secondsUntilExpiry($now),
                'expiresInMinutes' => BotLinkCode::TTL_MINUTES,
            ])
            ->withStatus(201);
    }

    #[OA\Delete(
        path: '/bot/link',
        summary: 'Отвязать аккаунт от мессенджеров',
        description: 'Удаляет привязки текущего пользователя во всех мессенджерах.',
        tags: ['Bot'],
        responses: [
            new OA\Response(response: 200, description: 'Отвязано (removed — количество привязок)'),
            new OA\Response(response: 401, description: 'Требуется аутентификация', content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
        ],
    )]
    public function deleteLinks(ServerRequestInterface $request): ResponseInterface
    {
        $userId = $this->userId($request);
        if ($userId === null) {
            return $this->responseFactory->fail('Authentication required.', httpCode: Status::UNAUTHORIZED);
        }

        $removed = $this->linkRepository->deleteByUserId($userId);

        return $this->responseFactory->success(['removed' => $removed]);
    }

    #[OA\Get(
        path: '/bot/links',
        summary: 'Список привязанных аккаунтов',
        description: 'Доступно только admin. Показывает, какие пользователи могут вводить операции через ботов.',
        tags: ['Bot'],
        responses: [
            new OA\Response(response: 200, description: 'Привязки'),
            new OA\Response(response: 401, description: 'Требуется аутентификация', content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
            new OA\Response(response: 403, description: 'Доступ запрещён', content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
        ],
    )]
    public function listLinks(): ResponseInterface
    {
        $links = $this->linkRepository->findAll();

        $items = [];
        foreach ($links as $link) {
            $items[] = $this->present($link);
        }

        return $this->responseFactory->success([
            'items' => $items,
            'total' => count($items),
        ]);
    }

    /**
     * @return array{provider: string, providerLabel: string, externalUserId: string, userId: string, userEmail: string|null, userName: string|null, linkedAt: string}
     */
    private function present(BotUserLink $link): array
    {
        $user = $this->userRepository->findById($link->getUserId());

        $name = null;
        if ($user !== null) {
            $fullName = trim(implode(' ', array_filter([
                $user->getLastName(),
                $user->getFirstName(),
                $user->getMiddleName(),
            ])));
            $name = $fullName === '' ? null : $fullName;
        }

        return [
            'provider' => $link->getProviderValue(),
            'providerLabel' => $link->getProvider()->label(),
            'externalUserId' => $link->getExternalUserId(),
            'userId' => (string) $link->getUserId(),
            'userEmail' => $user?->getEmail(),
            'userName' => $name,
            'linkedAt' => $link->getCreatedAt()->format(DateTimeInterface::ATOM),
        ];
    }

    private function userId(ServerRequestInterface $request): ?int
    {
        $userId = $request->getAttribute('userId');

        return is_string($userId) && $userId !== '' ? (int) $userId : null;
    }
}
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

namespace App\Module\Auth\Api\Controller;

use App\Api\Shared\ResponseFactory;
use App\Environment;
use App\Module\Auth\Api\Cookie\AuthCookie;
use App\Module\Auth\Domain\Entity\User;
use App\Module\Auth\Domain\Exception\InvalidCredentialsException;
use App\Module\Auth\Domain\Exception\InvalidCurrentPasswordException;
use App\Module\Auth\Domain\Exception\TokenNotFoundException;
use App\Module\Auth\Domain\Exception\UserAlreadyExistsException;
use App\Module\Auth\Domain\Exception\UserNotFoundException;
use App\Module\Auth\Domain\Service\AuthServiceInterface;
use App\Shared\Module\ModuleStateInterface;
use App\Module\Rbac\Domain\Service\RbacServiceInterface;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Yiisoft\Http\Status;
use Yiisoft\Validator\Rule\Email;
use Yiisoft\Validator\Rule\Length;
use Yiisoft\Validator\Rule\Required;
use Yiisoft\Validator\Rule\StringValue;
use Yiisoft\Validator\ValidatorInterface;

use function array_key_exists;
use function is_array;
use function is_string;
use function str_starts_with;
use function substr;

use OpenApi\Attributes as OA;

final readonly class AuthController
{
    public function __construct(
        private AuthServiceInterface $authService,
        private RbacServiceInterface $rbacService,
        private ResponseFactory $responseFactory,
        private ValidatorInterface $validator,
        private ModuleStateInterface $moduleState,
    ) {
    }

    #[OA\Post(
        path: '/auth/tokens',
        summary: 'Авторизация (получить токен)',
        description: 'Публичный эндпоинт. Возвращает Bearer-токен и устанавливает httpOnly-cookie `finik_auth_token` (SameSite=Strict) — фронтенд аутентифицируется cookie, API-клиенты могут использовать заголовок Authorization.',
        tags: ['Auth'],
        security: [[]],
        requestBody: new OA\RequestBody(
            required: true,
            content: new OA\JsonContent(
                required: ['email', 'password'],
                properties: [
                    new OA\Property(property: 'email', type: 'string', format: 'email', example: 'admin@finik.local'),
                    new OA\Property(property: 'password', type: 'string', format: 'password'),
                ],
                type: 'object',
            ),
        ),
        responses: [
            new OA\Response(
                response: 200,
                description: 'Успешная авторизация; заголовок Set-Cookie содержит auth-cookie',
                content: new OA\JsonContent(
                    properties: [
                        new OA\Property(property: 'status', type: 'string', example: 'success'),
                        new OA\Property(
                            property: 'data',
                            properties: [
                                new OA\Property(property: 'token', type: 'string'),
                            ],
                            type: 'object',
                        ),
                    ],
                    type: 'object',
                ),
            ),
            new OA\Response(response: 401, description: 'Неверные учётные данные', content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
            new OA\Response(response: 422, description: 'Ошибка валидации', content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
        ],
    )]
    public function login(ServerRequestInterface $request): ResponseInterface
    {
        $body = $request->getParsedBody();
        $data = is_array($body) ? $body : [];

        $result = $this->validator->validate($data, [
            'email' => [new Required(), new Email()],
            'password' => [new Required()],
        ]);

        if (!$result->isValid()) {
            return $this->responseFactory->failValidation($result);
        }

        try {
            $token = $this->authService->login((string) $data['email'], (string) $data['password']);
        } catch (InvalidCredentialsException $e) {
            return $this->responseFactory->fail($e->getMessage(), httpCode: Status::UNAUTHORIZED);
        }

        $response = $this->responseFactory->success(['token' => $token]);

        return $response->withHeader(
            'Set-Cookie',
            AuthCookie::forToken($token, $this->authService->tokenTtlDays(), Environment::isProd()),
        );
    }

    #[OA\Post(
        path: '/auth/tokens/revoke',
        summary: 'Выход (отозвать токен)',
        description: 'Требует Bearer-токен текущего пользователя.',
        tags: ['Auth'],
        responses: [
            new OA\Response(
                response: 200,
                description: 'Токен отозван',
                content: new OA\JsonContent(
                    properties: [
                        new OA\Property(property: 'status', type: 'string', example: 'success'),
                        new OA\Property(
                            property: 'data',
                            properties: [
                                new OA\Property(property: 'loggedOut', type: 'boolean', example: true),
                            ],
                            type: 'object',
                        ),
                    ],
                    type: 'object',
                ),
            ),
            new OA\Response(response: 401, description: 'Требуется аутентификация', content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
            new OA\Response(response: 404, description: 'Токен не найден', content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
        ],
    )]
    public function logout(ServerRequestInterface $request): ResponseInterface
    {
        $token = $this->extractBearerToken($request) ?? AuthCookie::fromRequest($request);

        if ($token === null) {
            return $this->responseFactory->fail(
                'Authentication required.',
                httpCode: Status::UNAUTHORIZED,
            );
        }

        try {
            $this->authService->logout($token);
        } catch (TokenNotFoundException $e) {
            return $this->responseFactory->fail($e->getMessage(), httpCode: Status::NOT_FOUND);
        }

        // Отозвали токен — заодно убираем его из браузера (Max-Age=0).
        $response = $this->responseFactory->success(['loggedOut' => true]);

        return $response->withHeader('Set-Cookie', AuthCookie::clear(Environment::isProd()));
    }

    #[OA\Get(
        path: '/auth/me',
        summary: 'Текущий пользователь',
        description: 'Возвращает профиль текущего пользователя по Bearer-токену.',
        tags: ['Auth'],
        responses: [
            new OA\Response(
                response: 200,
                description: 'Профиль пользователя',
                content: new OA\JsonContent(
                    properties: [
                        new OA\Property(property: 'status', type: 'string', example: 'success'),
                        new OA\Property(
                            property: 'data',
                            properties: [
                                new OA\Property(property: 'userId', type: 'string'),
                                new OA\Property(property: 'email', type: 'string', format: 'email'),
                                new OA\Property(property: 'firstName', type: 'string', nullable: true),
                                new OA\Property(property: 'lastName', type: 'string', nullable: true),
                                new OA\Property(property: 'middleName', type: 'string', nullable: true),
                                new OA\Property(property: 'phone', type: 'string', nullable: true),
                                new OA\Property(
                                    property: 'roles',
                                    type: 'array',
                                    description: 'Назначенные роли',
                                    items: new OA\Items(type: 'string'),
                                ),
                                new OA\Property(
                                    property: 'permissions',
                                    type: 'array',
                                    description: 'Права пользователя, включая служебное task/view-all (аддитивное поле)',
                                    items: new OA\Items(type: 'string'),
                                ),
                            ],
                            type: 'object',
                        ),
                    ],
                    type: 'object',
                ),
            ),
            new OA\Response(response: 401, description: 'Требуется аутентификация', content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
        ],
    )]
    public function me(ServerRequestInterface $request): ResponseInterface
    {
        $userId = $this->authenticatedUserId($request);
        if ($userId === null) {
            return $this->responseFactory->fail(
                'Authentication required.',
                httpCode: Status::UNAUTHORIZED,
            );
        }

        $user = $this->authService->findUserById((int) $userId);
        if ($user === null) {
            return $this->responseFactory->notFound('User not found.');
        }

        return $this->responseFactory->success($this->profileData($user));
    }

    #[OA\Patch(
        path: '/auth/me',
        summary: 'Обновить профиль',
        description: 'Обновляет данные профиля текущего пользователя. Все поля опциональны; пустая строка очищает значение. Email — идентификатор, очистить его нельзя, при смене проверяется уникальность.',
        tags: ['Auth'],
        requestBody: new OA\RequestBody(
            required: true,
            content: new OA\JsonContent(
                properties: [
                    new OA\Property(property: 'firstName', type: 'string', nullable: true, example: 'Иван'),
                    new OA\Property(property: 'lastName', type: 'string', nullable: true, example: 'Иванов'),
                    new OA\Property(property: 'middleName', type: 'string', nullable: true, example: 'Иванович'),
                    new OA\Property(property: 'email', type: 'string', format: 'email', example: 'user@example.com', description: 'Опционально; пустое значение недопустимо'),
                    new OA\Property(property: 'phone', type: 'string', nullable: true, example: '+7 900 123-45-67'),
                ],
                type: 'object',
            ),
        ),
        responses: [
            new OA\Response(
                response: 200,
                description: 'Профиль обновлён',
                content: new OA\JsonContent(
                    properties: [
                        new OA\Property(property: 'status', type: 'string', example: 'success'),
                        new OA\Property(
                            property: 'data',
                            properties: [
                                new OA\Property(property: 'userId', type: 'string'),
                                new OA\Property(property: 'email', type: 'string', format: 'email'),
                                new OA\Property(property: 'firstName', type: 'string', nullable: true),
                                new OA\Property(property: 'lastName', type: 'string', nullable: true),
                                new OA\Property(property: 'middleName', type: 'string', nullable: true),
                                new OA\Property(property: 'phone', type: 'string', nullable: true),
                            ],
                            type: 'object',
                        ),
                    ],
                    type: 'object',
                ),
            ),
            new OA\Response(response: 401, description: 'Требуется аутентификация', content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
            new OA\Response(response: 422, description: 'Ошибка валидации', content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
        ],
    )]
    public function updateProfile(ServerRequestInterface $request): ResponseInterface
    {
        $userId = $this->authenticatedUserId($request);
        if ($userId === null) {
            return $this->responseFactory->fail(
                'Authentication required.',
                httpCode: Status::UNAUTHORIZED,
            );
        }

        $body = $request->getParsedBody();
        $data = is_array($body) ? $body : [];

        $rules = [
            'firstName' => [new StringValue(skipOnEmpty: true), new Length(max: 100, skipOnEmpty: true)],
            'lastName' => [new StringValue(skipOnEmpty: true), new Length(max: 100, skipOnEmpty: true)],
            'middleName' => [new StringValue(skipOnEmpty: true), new Length(max: 100, skipOnEmpty: true)],
            'phone' => [new StringValue(skipOnEmpty: true), new Length(max: 32, skipOnEmpty: true)],
        ];

        if (array_key_exists('email', $data)) {
            $rules['email'] = [new Required(), new Email(), new Length(max: 255)];
        }

        $result = $this->validator->validate($data, $rules);

        if (!$result->isValid()) {
            return $this->responseFactory->failValidation($result);
        }

        try {
            $user = $this->authService->updateProfile(
                (int) $userId,
                self::profileChanges($data),
                self::nullableField($data, 'email'),
            );
        } catch (UserNotFoundException $e) {
            return $this->responseFactory->notFound($e->getMessage());
        } catch (UserAlreadyExistsException $e) {
            return $this->responseFactory->fail($e->getMessage(), httpCode: Status::CONFLICT);
        }

        return $this->responseFactory->success($this->profileData($user));
    }

    #[OA\Patch(
        path: '/auth/me/password',
        summary: 'Изменить пароль текущего пользователя',
        description: 'Проверяет текущий пароль, сохраняет новый и отзывает все активные сессии пользователя (включая текущую). После смены требуется повторный вход.',
        tags: ['Auth'],
        requestBody: new OA\RequestBody(
            required: true,
            content: new OA\JsonContent(
                required: ['currentPassword', 'newPassword'],
                properties: [
                    new OA\Property(property: 'currentPassword', type: 'string', format: 'password'),
                    new OA\Property(property: 'newPassword', type: 'string', format: 'password', minLength: 6, maxLength: 255),
                ],
                type: 'object',
            ),
        ),
        responses: [
            new OA\Response(
                response: 200,
                description: 'Пароль изменён, все сессии отозваны',
                content: new OA\JsonContent(
                    properties: [
                        new OA\Property(property: 'status', type: 'string', example: 'success'),
                        new OA\Property(
                            property: 'data',
                            properties: [
                                new OA\Property(property: 'passwordChanged', type: 'boolean', example: true),
                            ],
                            type: 'object',
                        ),
                    ],
                    type: 'object',
                ),
            ),
            new OA\Response(response: 401, description: 'Требуется аутентификация', content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
            new OA\Response(response: 404, description: 'Пользователь не найден', content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
            new OA\Response(response: 422, description: 'Ошибка валидации или неверный текущий пароль', content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
        ],
    )]
    public function changePassword(ServerRequestInterface $request): ResponseInterface
    {
        $userId = $this->authenticatedUserId($request);
        if ($userId === null) {
            return $this->responseFactory->fail(
                'Authentication required.',
                httpCode: Status::UNAUTHORIZED,
            );
        }

        $body = $request->getParsedBody();
        $data = is_array($body) ? $body : [];

        $result = $this->validator->validate($data, [
            'currentPassword' => [new Required(), new StringValue()],
            'newPassword' => [new Required(), new StringValue(), new Length(min: 6, max: 255)],
        ]);

        if (!$result->isValid()) {
            return $this->responseFactory->failValidation($result);
        }

        try {
            $this->authService->changePassword(
                (int) $userId,
                (string) $data['currentPassword'],
                (string) $data['newPassword'],
            );
        } catch (InvalidCurrentPasswordException $e) {
            return $this->responseFactory->fail($e->getMessage(), httpCode: Status::UNPROCESSABLE_ENTITY);
        } catch (UserNotFoundException $e) {
            return $this->responseFactory->notFound($e->getMessage());
        }

        $response = $this->responseFactory->success(['passwordChanged' => true]);

        return $response->withHeader('Set-Cookie', AuthCookie::clear(Environment::isProd()));
    }

    private function authenticatedUserId(ServerRequestInterface $request): ?string
    {
        $userId = $request->getAttribute('userId');

        return is_string($userId) && $userId !== '' ? $userId : null;
    }

    private function profileData(User $user): array
    {
        $userId = (string) $user->getId();

        return [
            'userId' => $userId,
            'email' => $user->getEmail(),
            'firstName' => $user->getFirstName(),
            'lastName' => $user->getLastName(),
            'middleName' => $user->getMiddleName(),
            'phone' => $user->getPhone(),
            'roles' => $this->rbacService->getRolesByUser($userId),
            // Имена прав (совпадают с именами маршрутов; служебное
            // `task/view-all` не имеет маршрута). Аддитивное поле:
            // старые клиенты продолжают работать без него.
            'permissions' => $this->rbacService->getPermissionsByUser($userId),
            // Аддитивное поле: клиенты без поддержки модулей считают все включёнными.
            'modules' => $this->moduleState->getEnabled(),
        ];
    }

    /**
     * Профиль для частичного обновления: только переданные ключи, `''` → `null` (очистка).
     * Отсутствующие в теле поля не попадают в карту и не затрагиваются сервисом.
     *
     * @param array<array-key, mixed> $data
     *
     * @return array<string, string|null>
     */
    private static function profileChanges(array $data): array
    {
        $changes = [];

        foreach (['firstName', 'lastName', 'middleName', 'phone'] as $field) {
            if (array_key_exists($field, $data)) {
                $value = $data[$field];
                $changes[$field] = is_string($value) && $value !== '' ? $value : null;
            }
        }

        return $changes;
    }

    /** Пустая строка и отсутствующее поле считаются очисткой значения (null). */
    private static function nullableField(array $data, string $key): ?string
    {
        $value = $data[$key] ?? null;

        return is_string($value) && $value !== '' ? $value : null;
    }

    private function extractBearerToken(ServerRequestInterface $request): ?string
    {
        $authHeader = $request->getHeaderLine('Authorization');

        if ($authHeader === '' || !str_starts_with($authHeader, 'Bearer ')) {
            return null;
        }

        $token = substr($authHeader, 7);

        return $token !== '' ? $token : null;
    }
}
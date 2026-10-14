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
use App\Module\Bot\Application\Service\BotProviderRegistry;
use App\Module\Bot\Domain\Enum\BotProvider;
use App\Module\Bot\Domain\Exception\BotInvalidSettingException;
use App\Module\Bot\Domain\Service\BotSettingsServiceInterface;
use OpenApi\Attributes as OA;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Yiisoft\Http\Status;
use Yiisoft\Validator\Rule\BooleanValue;
use Yiisoft\Validator\Rule\Each;
use Yiisoft\Validator\Rule\In;
use Yiisoft\Validator\Rule\Integer;
use Yiisoft\Validator\Rule\Length;
use Yiisoft\Validator\Rule\StringValue;
use Yiisoft\Validator\ValidatorInterface;

use function array_key_exists;
use function array_map;
use function array_values;
use function in_array;
use function is_array;
use function is_bool;
use function is_scalar;
use function is_string;

/**
 * Настройки ботов мессенджеров (вкладка «Мессенджеры» в настройках).
 *
 * Доступ — admin. Токены ботов в ответе не отдаются: только признак наличия
 * (`tokenConfigured`). Правила собираются по `array_key_exists`, иначе нельзя
 * отличить «не передано» от «передать null».
 */
final readonly class BotSettingsController
{
    public function __construct(
        private BotSettingsServiceInterface $settings,
        private BotProviderRegistry $providers,
        private ValidatorInterface $validator,
        private ResponseFactory $responseFactory,
    ) {
    }

    #[OA\Get(
        path: '/bot/settings',
        summary: 'Настройки ботов мессенджеров',
        description: 'Карточки Telegram/MAX: включён ли бот, задан ли токен, есть ли webhook; общие настройки — '
            . 'кошелёк по умолчанию, направление операции и белый список чатов.',
        tags: ['Bot'],
        responses: [
            new OA\Response(response: 200, description: 'Настройки'),
            new OA\Response(response: 401, description: 'Требуется аутентификация', content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
            new OA\Response(response: 403, description: 'Доступ запрещён', content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
        ],
    )]
    public function index(): ResponseInterface
    {
        $providers = [];
        foreach ($this->providers->all() as $provider) {
            $botProvider = BotProvider::from($provider->getCode());

            $providers[] = [
                'provider' => $provider->getCode(),
                'displayName' => $provider->getDisplayName(),
                'enabled' => $this->settings->isEnabled($botProvider),
                // Признаки наличия — без расшифровки: см. BotSettingsServiceInterface::hasToken().
                'tokenConfigured' => $this->settings->hasToken($botProvider),
                'webhookConfigured' => $this->settings->hasWebhookSecret($botProvider),
                'linkInstructions' => $provider->getLinkInstructions(),
            ];
        }

        return $this->responseFactory->success([
            'providers' => $providers,
            'defaultWalletId' => $this->settings->getDefaultWalletId(),
            'defaultDirection' => $this->settings->getDefaultDirection(),
            'allowedChatIds' => $this->settings->getAllowedChatIds(),
        ]);
    }

    #[OA\Patch(
        path: '/bot/settings',
        summary: 'Изменить настройки ботов',
        description: 'Передаются только изменяемые поля. `botToken` — строковый токен (пустая строка сбрасывает), '
            . '`enabled` — 1/0, `allowedChatIds` — массив строк (пустой массив снимает ограничение).',
        tags: ['Bot'],
        requestBody: new OA\RequestBody(
            required: true,
            content: new OA\JsonContent(
                properties: [
                    new OA\Property(property: 'provider', type: 'string', enum: ['telegram', 'max'], description: 'Какого мессенджера касаются botToken/enabled'),
                    new OA\Property(property: 'enabled', type: 'integer', description: '1 — включить, 0 — выключить'),
                    new OA\Property(property: 'botToken', type: 'string', description: 'Токен бота; "" — удалить'),
                    new OA\Property(property: 'defaultWalletId', type: 'integer', nullable: true),
                    new OA\Property(property: 'defaultDirection', type: 'string', enum: ['expense', 'income']),
                    new OA\Property(property: 'allowedChatIds', type: 'array', items: new OA\Items(type: 'string')),
                ],
                type: 'object',
            ),
        ),
        responses: [
            new OA\Response(response: 200, description: 'Настройки обновлены'),
            new OA\Response(response: 422, description: 'Ошибка валидации', content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
            new OA\Response(response: 401, description: 'Требуется аутентификация', content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
            new OA\Response(response: 403, description: 'Доступ запрещён', content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
        ],
    )]
    public function update(ServerRequestInterface $request): ResponseInterface
    {
        $data = $request->getParsedBody();
        if (!is_array($data)) {
            $data = [];
        }

        $result = $this->validator->validate($data, [
            // Все правила опциональные: `skipOnEmpty` обязателен, иначе
            // отсутствующее поле валидируется как null → 422.
            'provider' => [
                new StringValue(skipOnEmpty: true),
                new In(BotProvider::values(), skipOnEmpty: true),
            ],
            'enabled' => [new BooleanValue(skipOnEmpty: true)],
            'botToken' => [new Length(max: 255, skipOnEmpty: true)],
            'defaultWalletId' => [new Integer(min: 1, skipOnEmpty: true)],
            'defaultDirection' => [
                new StringValue(skipOnEmpty: true),
                new In(['expense', 'income'], skipOnEmpty: true),
            ],
            'allowedChatIds' => [new Each(new StringValue(), skipOnEmpty: true)],
        ]);

        if (!$result->isValid()) {
            return $this->responseFactory->failValidation($result);
        }

        if (array_key_exists('provider', $data) && is_string($data['provider'])) {
            $provider = BotProvider::from($data['provider']);

            if (array_key_exists('enabled', $data)) {
                $this->settings->setEnabled($provider, $this->boolValue($data['enabled']));
            }

            if (array_key_exists('botToken', $data) && is_string($data['botToken'])) {
                // Пустая строка — сброс токена (бот выключается в UI).
                $this->settings->setToken($provider, $data['botToken'] === '' ? null : $data['botToken']);
            }
        }

        try {
            if (array_key_exists('defaultWalletId', $data)) {
                $walletId = $data['defaultWalletId'];
                $this->settings->setDefaultWalletId(
                    $walletId === null || $walletId === '' ? null : (int) $walletId,
                );
            }

            if (array_key_exists('defaultDirection', $data) && is_string($data['defaultDirection'])) {
                $this->settings->setDefaultDirection($data['defaultDirection']);
            }
        } catch (BotInvalidSettingException $e) {
            // Ошибка значения настройки — валидация, а не «плохой запрос».
            return $this->responseFactory->fail($e->getMessage(), httpCode: Status::UNPROCESSABLE_ENTITY);
        }

        if (array_key_exists('allowedChatIds', $data)) {
            $chats = $data['allowedChatIds'];
            $this->settings->setAllowedChatIds(is_array($chats) ? array_values(array_map(
                static fn (mixed $chatId): string => is_scalar($chatId) ? (string) $chatId : '',
                $chats,
            )) : []);
        }

        return $this->index();
    }

    /**
     * Приведение значения включения к bool.
     *
     * `BooleanValue` в мультипарт-теле оставляет «1»/«0» строками, а в JSON
     * приходит настоящий bool — учитываем оба варианта.
     */
    private function boolValue(mixed $value): bool
    {
        if (is_bool($value)) {
            return $value;
        }

        return in_array((string) $value, ['1', 'true', 'yes'], true);
    }
}
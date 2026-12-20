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

namespace App\Module\Uis\Api\Controller;

use App\Api\Shared\ResponseFactory;
use App\Module\Uis\Application\Service\UisClientInterface;
use App\Module\Uis\Application\Service\UisSettingsServiceInterface;
use App\Module\Uis\Domain\Exception\UisException;
use App\Shared\Security\MissingSecretBoxKeyException;
use OpenApi\Attributes as OA;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Yiisoft\Http\Status;

use function array_key_exists;
use function is_array;
use function is_bool;
use function is_string;
use function mb_strlen;
use function rtrim;
use function trim;

final readonly class UisSettingsController
{
    public function __construct(
        private UisSettingsServiceInterface $settings,
        private UisClientInterface $client,
        private ResponseFactory $responseFactory,
    ) {
    }

    #[OA\Get(
        path: '/uis/settings',
        summary: 'Настройки интеграции UIS',
        tags: ['Uis'],
        responses: [new OA\Response(response: 200, description: 'Настройки')],
    )]
    public function show(): ResponseInterface
    {
        return $this->responseFactory->success($this->present());
    }

    #[OA\Patch(
        path: '/uis/settings',
        summary: 'Изменить настройки интеграции UIS',
        tags: ['Uis'],
        responses: [
            new OA\Response(response: 200, description: 'Настройки сохранены'),
            new OA\Response(response: 422, description: 'Некорректные данные'),
        ],
    )]
    public function update(ServerRequestInterface $request): ResponseInterface
    {
        $body = $request->getParsedBody();
        $data = is_array($body) ? $body : [];

        $hasToken = array_key_exists('accessToken', $data);
        $token = null;
        if ($hasToken) {
            if ($data['accessToken'] !== null && !is_string($data['accessToken'])) {
                return $this->responseFactory->fail('accessToken must be a string or null.', httpCode: 422);
            }
            $token = is_string($data['accessToken']) ? trim($data['accessToken']) : '';
        }

        $hasEmployeeMap = array_key_exists('employeeMap', $data);
        $employeeMap = [];
        if ($hasEmployeeMap) {
            $rawMap = $data['employeeMap'];
            if (!is_array($rawMap)) {
                return $this->responseFactory->fail('employeeMap must be an object.', httpCode: 422);
            }
            foreach ($rawMap as $userId => $extension) {
                if (!is_string($extension) || trim($extension) === '') {
                    continue;
                }
                $employeeMap[(string) $userId] = trim($extension);
            }
        }

        $hasApiEndpoint = array_key_exists('apiEndpoint', $data);
        $apiEndpoint = '';
        if ($hasApiEndpoint) {
            if (!is_string($data['apiEndpoint']) || mb_strlen(trim($data['apiEndpoint'])) > 512) {
                return $this->responseFactory->fail('apiEndpoint must be a string up to 512 characters.', httpCode: 422);
            }
            $apiEndpoint = trim($data['apiEndpoint']);
        }

        $hasEnabled = array_key_exists('isEnabled', $data);
        $enabled = false;
        if ($hasEnabled) {
            if (!is_bool($data['isEnabled'])) {
                return $this->responseFactory->fail('isEnabled must be a boolean.', httpCode: 422);
            }
            $enabled = $data['isEnabled'];
        }

        if ($hasToken) {
            try {
                $this->settings->setToken($token === '' || $token === null ? null : $token);
            } catch (MissingSecretBoxKeyException) {
                return $this->responseFactory->fail(
                    'Сохранение токена недоступно: не настроен мастер-ключ шифрования (CREDENTIALS_MASTER_KEY).',
                    httpCode: Status::UNPROCESSABLE_ENTITY,
                );
            }
        }
        if ($hasEmployeeMap) {
            $this->settings->setEmployeeMap($employeeMap);
        }

        $settings = $this->settings->get();
        if ($hasApiEndpoint) {
            $settings->changeApiEndpoint($apiEndpoint);
        }
        if ($hasEnabled) {
            $settings->changeEnabled($enabled);
        }
        $this->settings->save($settings);

        return $this->responseFactory->success($this->present());
    }

    #[OA\Post(
        path: '/uis/settings/test',
        summary: 'Проверить подключение к UIS без звонка',
        tags: ['Uis'],
        responses: [
            new OA\Response(response: 200, description: 'Подключение работает'),
            new OA\Response(response: 422, description: 'Токен не задан или UIS вернул ошибку'),
        ],
    )]
    public function test(): ResponseInterface
    {
        if (!$this->settings->hasToken()) {
            return $this->responseFactory->fail('Access token is not configured.', httpCode: 422);
        }
        if (trim($this->settings->getApiEndpoint()) === '') {
            return $this->responseFactory->fail('API endpoint is not configured.', httpCode: 422);
        }

        try {
            $result = $this->client->checkConnection();
        } catch (UisException $exception) {
            return $this->responseFactory->fail($exception->getMessage(), httpCode: Status::UNPROCESSABLE_ENTITY);
        }

        return $this->responseFactory->success([
            'ok' => true,
            'employees' => $result,
        ]);
    }

    /**
     * @return array<string, mixed>
     */
    private function present(): array
    {
        $secret = null;
        $webhookError = null;
        try {
            $secret = $this->settings->ensureWebhookSecret();
        } catch (MissingSecretBoxKeyException) {
            // Настройки должны открываться даже без CREDENTIALS_MASTER_KEY: webhook
            // останется недоступным, а UI покажет предупреждение.
            $webhookError = 'Мастер-ключ шифрования не настроен (CREDENTIALS_MASTER_KEY).';
        }

        return [
            'enabled' => $this->settings->isEnabled(),
            'apiEndpoint' => $this->settings->getApiEndpoint(),
            'tokenConfigured' => $this->settings->hasToken(),
            'webhookPath' => $secret === null ? null : '/uis/webhook/' . $secret,
            'webhookUrl' => $secret === null ? null : $this->webhookUrl($secret),
            'webhookConfigured' => $secret !== null,
            'webhookError' => $webhookError,
            'employeeMap' => $this->settings->getEmployeeMap(),
        ];
    }

    private function webhookUrl(string $secret): ?string
    {
        $base = getenv('APP_PUBLIC_BASE_URL');
        if ($base === false || trim($base) === '') {
            $base = getenv('APP_URL');
        }
        if ($base === false || trim($base) === '') {
            return null;
        }

        return rtrim($base, '/') . '/uis/webhook/' . $secret;
    }
}

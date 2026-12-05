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

namespace App\Module\Salebot\Api\Controller;

use App\Api\Shared\ResponseFactory;
use App\Module\Salebot\Domain\Exception\SalebotException;
use App\Module\Salebot\Domain\Service\SalebotClientInterface;
use App\Module\Salebot\Domain\Service\SalebotSettingsServiceInterface;
use OpenApi\Attributes as OA;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Yiisoft\Http\Status;

use function array_key_exists;
use function getenv;
use function is_array;
use function is_bool;
use function is_string;
use function mb_strlen;
use function rtrim;
use function trim;

final readonly class SalebotSettingsController
{
    public function __construct(
        private SalebotSettingsServiceInterface $settings,
        private SalebotClientInterface $api,
        private ResponseFactory $responseFactory,
    ) {
    }

    #[OA\Get(
        path: '/salebot/settings',
        summary: 'Настройки интеграции Salebot',
        tags: ['Salebot'],
        responses: [new OA\Response(response: 200, description: 'Настройки')],
    )]
    public function show(): ResponseInterface
    {
        return $this->responseFactory->success($this->present());
    }

    #[OA\Patch(
        path: '/salebot/settings',
        summary: 'Изменить настройки Salebot',
        tags: ['Salebot'],
        responses: [
            new OA\Response(response: 200, description: 'Настройки после изменения'),
            new OA\Response(response: 422, description: 'Ошибка валидации'),
        ],
    )]
    public function update(ServerRequestInterface $request): ResponseInterface
    {
        $body = $request->getParsedBody();
        $data = is_array($body) ? $body : [];

        if (array_key_exists('enabled', $data)) {
            if (!is_bool($data['enabled'])) {
                return $this->responseFactory->fail('Field "enabled" must be boolean.', httpCode: Status::UNPROCESSABLE_ENTITY);
            }
            $this->settings->setEnabled($data['enabled']);
        }
        if (array_key_exists('apiKey', $data)) {
            if ($data['apiKey'] !== null && !is_string($data['apiKey'])) {
                return $this->responseFactory->fail('Field "apiKey" must be a string or null.', httpCode: Status::UNPROCESSABLE_ENTITY);
            }
            $this->settings->setApiKey(is_string($data['apiKey']) ? $data['apiKey'] : null);
        }
        if (array_key_exists('defaultGroupId', $data)) {
            if ($data['defaultGroupId'] !== null && !is_string($data['defaultGroupId'])) {
                return $this->responseFactory->fail('Field "defaultGroupId" must be a string or null.', httpCode: Status::UNPROCESSABLE_ENTITY);
            }
            if (is_string($data['defaultGroupId']) && mb_strlen($data['defaultGroupId']) > 255) {
                return $this->responseFactory->fail('Field "defaultGroupId" is too long.', httpCode: Status::UNPROCESSABLE_ENTITY);
            }
            $this->settings->setDefaultGroupId(is_string($data['defaultGroupId']) ? $data['defaultGroupId'] : null);
        }

        $flags = [
            'notifyDealCreated' => $this->settings->setDealCreatedNotificationEnabled(...),
            'notifyDealStage' => $this->settings->setDealStageNotificationEnabled(...),
            'notifyTaskCreated' => $this->settings->setTaskCreatedNotificationEnabled(...),
        ];
        foreach ($flags as $field => $setter) {
            if (!array_key_exists($field, $data)) {
                continue;
            }
            if (!is_bool($data[$field])) {
                return $this->responseFactory->fail('Field "' . $field . '" must be boolean.', httpCode: Status::UNPROCESSABLE_ENTITY);
            }
            $setter($data[$field]);
        }

        $templates = [
            'dealCreatedTemplate' => $this->settings->setDealCreatedTemplate(...),
            'dealStageTemplate' => $this->settings->setDealStageTemplate(...),
            'taskCreatedTemplate' => $this->settings->setTaskCreatedTemplate(...),
        ];
        foreach ($templates as $field => $setter) {
            if (!array_key_exists($field, $data)) {
                continue;
            }
            if (!is_string($data[$field])) {
                return $this->responseFactory->fail('Field "' . $field . '" must be a string.', httpCode: Status::UNPROCESSABLE_ENTITY);
            }
            if (mb_strlen($data[$field]) > 255) {
                return $this->responseFactory->fail('Field "' . $field . '" is too long.', httpCode: Status::UNPROCESSABLE_ENTITY);
            }
            $setter($data[$field]);
        }

        return $this->responseFactory->success($this->present());
    }

    #[OA\Post(
        path: '/salebot/settings/test',
        summary: 'Проверить API-ключ Salebot',
        tags: ['Salebot'],
        responses: [
            new OA\Response(response: 200, description: 'Соединение работает'),
            new OA\Response(response: 422, description: 'Ключ не настроен или отклонён'),
        ],
    )]
    public function test(): ResponseInterface
    {
        if (!$this->settings->hasApiKey()) {
            return $this->responseFactory->fail('API-ключ Salebot не настроен.', httpCode: Status::UNPROCESSABLE_ENTITY);
        }

        try {
            $result = $this->api->checkConnection();
        } catch (SalebotException $exception) {
            return $this->responseFactory->fail($exception->getMessage(), httpCode: Status::UNPROCESSABLE_ENTITY);
        }

        return $this->responseFactory->success([
            'connected' => true,
            'details' => $result,
        ]);
    }

    #[OA\Post(
        path: '/salebot/settings/rotate-webhook',
        summary: 'Перегенерировать токен webhook Salebot',
        tags: ['Salebot'],
        responses: [new OA\Response(response: 200, description: 'Новый webhook URL')],
    )]
    public function rotateWebhook(): ResponseInterface
    {
        $token = $this->settings->rotateWebhookToken();

        return $this->responseFactory->success([
            'webhookPath' => '/salebot/webhook/' . $token,
            'webhookUrl' => $this->webhookUrl($token),
        ]);
    }

    /**
     * @return array<string, mixed>
     */
    private function present(): array
    {
        $token = $this->settings->ensureWebhookToken();

        return [
            'enabled' => $this->settings->isEnabled(),
            'apiKeyConfigured' => $this->settings->hasApiKey(),
            'defaultGroupId' => $this->settings->getDefaultGroupId(),
            'webhookPath' => '/salebot/webhook/' . $token,
            'webhookUrl' => $this->webhookUrl($token),
            'lastSyncAt' => $this->settings->getLastSyncAt()?->format(DATE_ATOM),
            'notifyDealCreated' => $this->settings->isDealCreatedNotificationEnabled(),
            'notifyDealStage' => $this->settings->isDealStageNotificationEnabled(),
            'notifyTaskCreated' => $this->settings->isTaskCreatedNotificationEnabled(),
            'dealCreatedTemplate' => $this->settings->getDealCreatedTemplate(),
            'dealStageTemplate' => $this->settings->getDealStageTemplate(),
            'taskCreatedTemplate' => $this->settings->getTaskCreatedTemplate(),
        ];
    }

    private function webhookUrl(string $token): ?string
    {
        $base = getenv('APP_PUBLIC_BASE_URL');
        if ($base === false || trim($base) === '') {
            $base = getenv('APP_URL');
        }
        if ($base === false || trim($base) === '') {
            return null;
        }

        return rtrim($base, '/') . '/salebot/webhook/' . $token;
    }
}

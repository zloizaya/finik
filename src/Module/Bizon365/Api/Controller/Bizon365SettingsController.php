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

namespace App\Module\Bizon365\Api\Controller;

use App\Api\Shared\ResponseFactory;
use App\Module\Bizon365\Domain\Entity\Bizon365Settings;
use App\Module\Bizon365\Domain\Exception\Bizon365Exception;
use App\Module\Bizon365\Domain\Service\Bizon365ClientInterface;
use App\Module\Bizon365\Domain\Service\Bizon365SettingsServiceInterface;
use OpenApi\Attributes as OA;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Yiisoft\Http\Status;

use function array_key_exists;
use function is_array;
use function is_bool;
use function is_string;
use function mb_strlen;

final readonly class Bizon365SettingsController
{
    public function __construct(
        private Bizon365SettingsServiceInterface $settings,
        private Bizon365ClientInterface $client,
        private ResponseFactory $responseFactory,
    ) {
    }

    #[OA\Get(
        path: '/bizon365/settings',
        summary: 'Настройки интеграции Bizon365',
        tags: ['Bizon365'],
        responses: [new OA\Response(response: 200, description: 'Настройки')],
    )]
    public function show(): ResponseInterface
    {
        return $this->responseFactory->success($this->present($this->settings->get()));
    }

    #[OA\Patch(
        path: '/bizon365/settings',
        summary: 'Изменить настройки Bizon365',
        tags: ['Bizon365'],
        responses: [
            new OA\Response(response: 200, description: 'Настройки сохранены'),
            new OA\Response(response: 422, description: 'Некорректные данные'),
        ],
    )]
    public function update(ServerRequestInterface $request): ResponseInterface
    {
        $body = $request->getParsedBody();
        $body = is_array($body) ? $body : [];

        $projectId = null;
        if (array_key_exists('projectId', $body)) {
            if (!is_string($body['projectId'])) {
                return $this->responseFactory->fail(
                    'Field "projectId" must be a string.',
                    httpCode: Status::UNPROCESSABLE_ENTITY,
                );
            }
            $projectId = $body['projectId'];
            if (mb_strlen($projectId) > 64) {
                return $this->responseFactory->fail(
                    'Field "projectId" is too long.',
                    httpCode: Status::UNPROCESSABLE_ENTITY,
                );
            }
        }

        $enabled = null;
        if (array_key_exists('enabled', $body)) {
            if (!is_bool($body['enabled'])) {
                return $this->responseFactory->fail(
                    'Field "enabled" must be a boolean.',
                    httpCode: Status::UNPROCESSABLE_ENTITY,
                );
            }
            $enabled = $body['enabled'];
        }

        $token = null;
        if (array_key_exists('apiToken', $body)) {
            if ($body['apiToken'] !== null && !is_string($body['apiToken'])) {
                return $this->responseFactory->fail(
                    'Field "apiToken" must be a string or null.',
                    httpCode: Status::UNPROCESSABLE_ENTITY,
                );
            }
            $token = is_string($body['apiToken']) ? $body['apiToken'] : '';
            if (mb_strlen($token) > 4096) {
                return $this->responseFactory->fail(
                    'Field "apiToken" is too long.',
                    httpCode: Status::UNPROCESSABLE_ENTITY,
                );
            }
        }

        $this->settings->saveConfiguration($projectId, $enabled, $token);

        return $this->responseFactory->success($this->present($this->settings->get()));
    }

    #[OA\Post(
        path: '/bizon365/settings/test',
        summary: 'Проверить подключение к Bizon365',
        tags: ['Bizon365'],
        responses: [
            new OA\Response(response: 200, description: 'Подключение работает'),
            new OA\Response(response: 422, description: 'Ошибка подключения'),
        ],
    )]
    public function test(): ResponseInterface
    {
        if (!$this->settings->hasToken()) {
            return $this->responseFactory->fail(
                'Не задан API-токен Bizon365.',
                httpCode: Status::UNPROCESSABLE_ENTITY,
            );
        }

        try {
            $projects = $this->client->getProjects();
        } catch (Bizon365Exception $exception) {
            return $this->responseFactory->fail(
                $exception->getMessage(),
                httpCode: Status::UNPROCESSABLE_ENTITY,
            );
        }

        return $this->responseFactory->success([
            'ok' => true,
            'projects' => $projects,
        ]);
    }

    /**
     * @return array<string, mixed>
     */
    private function present(Bizon365Settings $settings): array
    {
        return [
            'enabled' => $settings->isEnabled(),
            'projectId' => $settings->getProjectId(),
            'tokenConfigured' => $this->settings->hasToken(),
            'lastSyncAt' => $settings->getLastSyncAt()?->format(DATE_ATOM),
        ];
    }
}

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

namespace App\Module\DaData\Api\Controller;

use App\Api\Shared\ResponseFactory;
use App\Module\DaData\Domain\Exception\DaDataException;
use App\Module\DaData\Domain\Service\DaDataSettingsServiceInterface;
use OpenApi\Attributes as OA;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;

use function array_key_exists;
use function is_array;
use function is_bool;
use function is_string;
use function trim;

final readonly class DaDataSettingsController
{
    public function __construct(
        private DaDataSettingsServiceInterface $settings,
        private ResponseFactory $responseFactory,
    ) {
    }

    #[OA\Get(
        path: '/settings/dadata',
        operationId: 'dadataSettingsView',
        summary: 'Настройки интеграции DaData',
        tags: ['Settings'],
        responses: [
            new OA\Response(response: 200, description: 'Настройки DaData (ключи не раскрываются)', content: new OA\JsonContent(ref: '#/components/schemas/SuccessResponse')),
            new OA\Response(response: 401, description: 'Требуется аутентификация', content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
            new OA\Response(response: 403, description: 'Доступ запрещён', content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
        ],
    )]
    public function view(): ResponseInterface
    {
        return $this->responseFactory->success($this->describe());
    }

    #[OA\Patch(
        path: '/settings/dadata',
        operationId: 'dadataSettingsUpdate',
        summary: 'Обновить настройки DaData',
        tags: ['Settings'],
        responses: [
            new OA\Response(response: 200, description: 'Обновлённые настройки', content: new OA\JsonContent(ref: '#/components/schemas/SuccessResponse')),
            new OA\Response(response: 401, description: 'Требуется аутентификация', content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
            new OA\Response(response: 403, description: 'Доступ запрещён', content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
            new OA\Response(response: 422, description: 'Ошибка валидации', content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
        ],
    )]
    public function update(ServerRequestInterface $request): ResponseInterface
    {
        $body = $this->body($request);
        if ($body === null) {
            return $this->responseFactory->fail('body: Invalid JSON body.');
        }

        $errors = [];
        if (array_key_exists('enabled', $body) && !is_bool($body['enabled'])) {
            $errors['enabled'][] = 'Must be a boolean.';
        }
        foreach (['api_key', 'secret'] as $field) {
            if (array_key_exists($field, $body) && $body[$field] !== null && !is_string($body[$field])) {
                $errors[$field][] = 'Must be a string or null.';
            }
        }
        foreach (['suggestions_url', 'cleaner_url'] as $field) {
            if (array_key_exists($field, $body) && $body[$field] !== null && !is_string($body[$field])) {
                $errors[$field][] = 'Must be a string or null.';
            }
        }

        if ($errors !== []) {
            $result = new \Yiisoft\Validator\Result();
            foreach ($errors as $field => $messages) {
                foreach ($messages as $message) {
                    $result->addError($message, valuePath: [$field]);
                }
            }

            return $this->responseFactory->failValidation($result);
        }

        try {
            if (array_key_exists('enabled', $body)) {
                $this->settings->setEnabled((bool) $body['enabled']);
            }
            if (array_key_exists('api_key', $body)) {
                $this->settings->setApiKey($this->nullableString($body['api_key']));
            }
            if (array_key_exists('secret', $body)) {
                $this->settings->setSecret($this->nullableString($body['secret']));
            }
            if (array_key_exists('suggestions_url', $body)) {
                $this->settings->setSuggestionsUrl($this->nullableString($body['suggestions_url']));
            }
            if (array_key_exists('cleaner_url', $body)) {
                $this->settings->setCleanerUrl($this->nullableString($body['cleaner_url']));
            }
        } catch (DaDataException $e) {
            return $this->responseFactory->fail($e->getMessage(), httpCode: $e->getHttpStatus());
        }

        return $this->responseFactory->success($this->describe());
    }

    #[OA\Get(
        path: '/settings/dadata.api_key',
        operationId: 'dadataApiKeyView',
        summary: 'Признак наличия ключа DaData',
        tags: ['Settings'],
        responses: [
            new OA\Response(response: 200, description: 'Признак наличия ключа', content: new OA\JsonContent(ref: '#/components/schemas/SuccessResponse')),
            new OA\Response(response: 401, description: 'Требуется аутентификация', content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
            new OA\Response(response: 403, description: 'Доступ запрещён', content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
        ],
    )]
    public function viewApiKey(): ResponseInterface
    {
        return $this->responseFactory->success(['configured' => $this->settings->hasApiKey()]);
    }

    #[OA\Patch(
        path: '/settings/dadata.api_key',
        operationId: 'dadataApiKeyUpdate',
        summary: 'Сохранить ключ DaData',
        tags: ['Settings'],
        responses: [
            new OA\Response(response: 200, description: 'Ключ сохранён', content: new OA\JsonContent(ref: '#/components/schemas/SuccessResponse')),
            new OA\Response(response: 401, description: 'Требуется аутентификация', content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
            new OA\Response(response: 403, description: 'Доступ запрещён', content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
            new OA\Response(response: 422, description: 'Ошибка валидации', content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
        ],
    )]
    public function updateApiKey(ServerRequestInterface $request): ResponseInterface
    {
        $body = $this->body($request);
        if ($body === null) {
            return $this->responseFactory->fail('body: Invalid JSON body.');
        }

        $value = $body['api_key'] ?? $body['value'] ?? null;
        if ($value !== null && !is_string($value)) {
            return $this->responseFactory->fail('api_key: Must be a string or null.');
        }

        try {
            $this->settings->setApiKey(is_string($value) ? $value : null);
        } catch (DaDataException $e) {
            return $this->responseFactory->fail($e->getMessage(), httpCode: $e->getHttpStatus());
        }

        return $this->responseFactory->success(['configured' => $this->settings->hasApiKey()]);
    }

    /**
     * @return array<string, mixed>
     */
    private function describe(): array
    {
        return [
            'configured' => $this->settings->isConfigured(),
            'enabled' => $this->settings->isEnabled(),
            'apiKeyConfigured' => $this->settings->hasApiKey(),
            'secretConfigured' => $this->settings->hasSecret(),
            'suggestionsUrl' => $this->settings->getSuggestionsUrl(),
            'cleanerUrl' => $this->settings->getCleanerUrl(),
        ];
    }

    /**
     * @return array<string, mixed>|null
     */
    private function body(ServerRequestInterface $request): ?array
    {
        $body = $request->getParsedBody();
        if (!is_array($body)) {
            return null;
        }

        /** @var array<string, mixed> $body */
        return $body;
    }

    private function nullableString(mixed $value): ?string
    {
        return is_string($value) && trim($value) !== '' ? trim($value) : null;
    }
}

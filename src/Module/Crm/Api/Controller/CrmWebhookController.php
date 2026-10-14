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

namespace App\Module\Crm\Api\Controller;

use App\Api\Shared\ResponseFactory;
use App\Module\Crm\Application\Service\CrmProviderRegistry;
use App\Module\Crm\Domain\Enum\CrmProvider;
use App\Module\Crm\Domain\Exception\CrmInvalidWebhookException;
use App\Module\Crm\Domain\Service\CrmEventProcessorInterface;
use App\Module\Crm\Domain\Service\CrmSettingsServiceInterface;
use OpenApi\Attributes as OA;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Yiisoft\Http\Status;
use Yiisoft\Router\CurrentRoute;

use function hash_equals;
use function is_array;

/**
 * Webhook CRM: `POST /crm/webhook/{provider}/{secret}`.
 *
 * Публичный маршрут (bypass `AccessControlMiddleware`), сервер-серверный вызов.
 * Порядок проверок: неизвестный провайдер (404) → секрет в URL (401) →
 * провайдер выключен (403) → подпись `X-Signature` (401) → разбор payload (422).
 * Успешная/штатно-пропущенная обработка — 202 с конвертом CrmProcessResult:
 * CRM повторяет доставку при не-2xx, а результат обработки виден в теле.
 */
final readonly class CrmWebhookController
{
    public function __construct(
        private CrmProviderRegistry $providers,
        private CrmSettingsServiceInterface $settings,
        private CrmEventProcessorInterface $processor,
        private ResponseFactory $responseFactory,
        private CurrentRoute $currentRoute,
    ) {
    }

    #[OA\Post(
        path: '/crm/webhook/{provider}/{secret}',
        summary: 'Webhook CRM (amoCRM / Битрикс24) — сделка выиграна',
        description: 'Принимает событие сделки и создаёт плановый платёж. Публичный маршрут: доступ '
            . 'определяется секретом в URL и (опционально) заголовком X-Signature.',
        tags: ['Crm'],
        parameters: [
            new OA\Parameter(name: 'provider', in: 'path', required: true, schema: new OA\Schema(type: 'string', enum: ['amocrm', 'bitrix24'])),
            new OA\Parameter(name: 'secret', in: 'path', required: true, schema: new OA\Schema(type: 'string')),
            new OA\Parameter(name: 'X-Signature', in: 'header', required: false, schema: new OA\Schema(type: 'string'), description: 'HMAC-SHA256 тела запроса с секретом webhook\'а (hex)'),
        ],
        responses: [
            new OA\Response(response: 202, description: 'Событие принято (в т.ч. повтор/пропуск)', content: new OA\JsonContent(ref: '#/components/schemas/SuccessResponse')),
            new OA\Response(response: 401, description: 'Неверный секрет или подпись', content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
            new OA\Response(response: 403, description: 'Провайдер выключен в настройках', content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
            new OA\Response(response: 404, description: 'Неизвестный провайдер', content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
            new OA\Response(response: 422, description: 'Некорректный payload', content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
        ],
    )]
    public function webhook(ServerRequestInterface $request): ResponseInterface
    {
        $providerCode = (string) $this->currentRoute->getArgument('provider');
        $urlSecret = (string) $this->currentRoute->getArgument('secret');

        if (!$this->providers->has($providerCode)) {
            return $this->responseFactory->notFound('Unknown CRM provider: ' . $providerCode . '.');
        }

        $provider = $this->providers->get($providerCode);
        $crmProvider = CrmProvider::from($provider->getCode());
        $secret = $this->settings->getWebhookSecret($crmProvider);

        if ($secret === null || !hash_equals($secret, $urlSecret)) {
            return $this->responseFactory->fail('Invalid webhook secret.', httpCode: Status::UNAUTHORIZED);
        }

        if (!$this->settings->isEnabled($crmProvider)) {
            return $this->responseFactory->fail(
                'CRM provider "' . $provider->getCode() . '" is disabled.',
                httpCode: Status::FORBIDDEN,
            );
        }

        $rawBody = (string) $request->getBody();
        if (!$provider->verifySignature($request, $rawBody, $secret)) {
            return $this->responseFactory->fail('Invalid webhook signature.', httpCode: Status::UNAUTHORIZED);
        }

        $payload = $request->getParsedBody();
        if (!is_array($payload)) {
            return $this->responseFactory->fail('Webhook payload must be a JSON object.');
        }

        /** @var array<string, mixed> $payload */
        try {
            $event = $provider->normalizeWebhook($payload);
        } catch (CrmInvalidWebhookException $e) {
            return $this->responseFactory->fail($e->getMessage(), httpCode: Status::UNPROCESSABLE_ENTITY);
        }

        $result = $this->processor->process($event);

        return $this->responseFactory->success($result->toArray())->withStatus(Status::ACCEPTED);
    }
}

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

namespace App\Module\PaymentExecution\Api\Controller;

use App\Api\Shared\ResponseFactory;
use App\Module\PaymentExecution\Domain\Entity\PaymentSubmission;
use App\Module\PaymentExecution\Domain\Enum\PaymentStatus;
use App\Module\PaymentExecution\Domain\Repository\PaymentSubmissionRepositoryInterface;
use App\Module\PaymentExecution\Domain\Service\BankWebhookSecretServiceInterface;
use OpenApi\Attributes as OA;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Yiisoft\Http\Status;
use Yiisoft\Router\HydratorAttribute\RouteArgument;

use function hash_equals;
use function in_array;
use function is_array;
use function is_string;

/**
 * Webhook банка обновляет статус платежа по внешнему id.
 *
 * Секрет хранится в настройке `bank.webhook_secret.{provider}` (зашифрован
 * SecretBox) и читается через BankWebhookSecretServiceInterface::reveal().
 * Ошибок конфигурации нет — банк всегда получает 200, чтобы не
 * повторять доставку webhook'а.
 */
final readonly class BankWebhookController
{
    public function __construct(
        private PaymentSubmissionRepositoryInterface $submissions,
        private BankWebhookSecretServiceInterface $secrets,
        private ResponseFactory $responseFactory,
    ) {
    }

    #[OA\Post(
        path: '/bank/webhook/{provider}/{secret}',
        summary: 'Webhook банка: статус платежа',
        description: 'Банк уведомляет об изменении статуса платежа по внешнему идентификатору. Секрет сверяется с настройкой bank.webhook_secret.{provider}.',
        tags: ['PaymentExecution'],
        parameters: [
            new OA\Parameter(name: 'provider', in: 'path', required: true, schema: new OA\Schema(type: 'string'), description: 'Код провайдера (например modulbank)'),
            new OA\Parameter(name: 'secret', in: 'path', required: true, schema: new OA\Schema(type: 'string'), description: 'Секрет webhook\'а'),
        ],
        requestBody: new OA\RequestBody(
            required: true,
            content: new OA\JsonContent(
                type: 'object',
                properties: [
                    new OA\Property(property: 'externalId', type: 'string', description: 'Внешний идентификатор платежа у банка'),
                    new OA\Property(property: 'status', type: 'string', description: 'Новый статус платежа'),
                ],
            ),
        ),
        responses: [
            new OA\Response(response: 200, description: 'Статус принят (в т.ч. при некорректном секрете — чтобы не повторять доставку)'),
            new OA\Response(response: 400, description: 'Невалидное тело', content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
        ],
    )]
    public function handle(
        ServerRequestInterface $request,
        #[RouteArgument] string $provider,
        #[RouteArgument] string $secret,
    ): ResponseInterface
    {
        $expected = $this->secrets->reveal($provider);
        if ($expected === null || !hash_equals($expected, $secret)) {
            return $this->responseFactory->success(['accepted' => false, 'reason' => 'invalid secret']);
        }

        $data = $request->getParsedBody();
        if (!is_array($data)) {
            return $this->responseFactory->fail('Webhook body must be a JSON object.', httpCode: Status::BAD_REQUEST);
        }

        $externalId = $data['externalId'] ?? null;
        $statusRaw = $data['status'] ?? null;
        if (!is_string($externalId) || $externalId === '' || !is_string($statusRaw)) {
            return $this->responseFactory->fail('Both externalId and status are required.', httpCode: Status::BAD_REQUEST);
        }

        $status = PaymentStatus::tryFrom($statusRaw);
        $submission = $this->submissions->findByExternalId($externalId);
        if ($status === null || !$submission instanceof PaymentSubmission) {
            return $this->responseFactory->success(['accepted' => false, 'reason' => 'unknown payment or status']);
        }

        $current = $submission->getStatus();
        /** @var list<string> $allowed */
        $allowed = $current->allowedTransitions();
        if ($current === $status || !in_array($status->value, $allowed, true)) {
            return $this->responseFactory->success(['accepted' => false, 'reason' => 'status transition not allowed']);
        }

        $submission->changeStatus($status);
        $this->submissions->save($submission);

        return $this->responseFactory->success(['accepted' => true, 'status' => $status->value]);
    }
}

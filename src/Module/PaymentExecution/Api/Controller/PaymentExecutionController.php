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
use App\Module\PaymentExecution\Api\Presenter\PaymentSubmissionPresenter;
use App\Module\PaymentExecution\Domain\Entity\PaymentExport;
use App\Module\PaymentExecution\Domain\Enum\PaymentStatus;
use App\Module\PaymentExecution\Domain\Exception\PaymentExecutionConflictException;
use App\Module\PaymentExecution\Domain\Exception\PaymentExecutionInvalidOrderException;
use App\Module\PaymentExecution\Domain\Exception\PaymentRequestNotFoundException;
use App\Module\PaymentExecution\Domain\Repository\PaymentExportRepositoryInterface;
use App\Module\PaymentExecution\Domain\Service\PaymentExecutionServiceInterface;
use App\Module\Settings\Domain\Service\SettingsServiceInterface;
use App\Shared\Api\Pagination\PaginationParams;
use OpenApi\Attributes as OA;
use Psr\Http\Message\ResponseFactoryInterface;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Yiisoft\Http\Status;
use Yiisoft\Router\HydratorAttribute\RouteArgument;

use function array_key_exists;
use function ctype_digit;
use function implode;
use function in_array;
use function is_array;
use function is_scalar;
use function is_string;
use function rawurlencode;
use function str_replace;
use function strlen;

/**
 * Передача согласованных заявок на оплату «на исполнение» в банк (P3).
 *
 * `POST /payment-requests/{id}/bank/submit` — передача (файл «Клиент-Банк»,
 * API банка или webhook-заглушка); `POST .../bank/unsubmit` — отзыв.
 * Статус в банке обновляется webhook'ом `POST /bank/webhook/{provider}/{secret}`
 * или консольным `payment:status:poll`.
 */
final readonly class PaymentExecutionController
{
    private const CHANNELS = ['file_1c', 'bank_api', 'webhook'];

    public function __construct(
        private PaymentExecutionServiceInterface $execution,
        private PaymentExportRepositoryInterface $exports,
        private PaymentSubmissionPresenter $presenter,
        private ResponseFactory $responseFactory,
        private ResponseFactoryInterface $psrResponseFactory,
        private SettingsServiceInterface $settings,
    ) {
    }

    #[OA\Post(
        path: '/payment-requests/{id}/bank/submit',
        summary: 'Передать заявку в банк «на исполнение»',
        description: 'Согласованная заявка (status=approved) передаётся в банк выбранным каналом: file_1c (файл «Клиент-Банк»), bank_api (API банка: Модульбанк или СберБизнес) или webhook. Повторная передача активного платежа — 409.',
        tags: ['PaymentExecution'],
        parameters: [
            new OA\Parameter(name: 'id', in: 'path', required: true, schema: new OA\Schema(type: 'integer'), description: 'ID заявки на оплату'),
        ],
        requestBody: new OA\RequestBody(
            required: false,
            content: new OA\JsonContent(
                type: 'object',
                properties: [
                    new OA\Property(property: 'channel', type: 'string', enum: self::CHANNELS, description: 'Канал передачи (по умолчанию из настройки payment.execution.default_channel)'),
                    new OA\Property(property: 'bankConnectionId', type: 'integer', nullable: true, description: 'ID подключения банка (для bank_api)'),
                ],
            ),
        ),
        responses: [
            new OA\Response(response: 200, description: 'Платёж передан', content: new OA\JsonContent(ref: '#/components/schemas/SuccessResponse')),
            new OA\Response(response: 404, description: 'Заявка не найдена', content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
            new OA\Response(response: 409, description: 'Заявка не в статусе approved / уже передана', content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
            new OA\Response(response: 422, description: 'Невалидные реквизиты / неизвестный канал / банк отклонил файл', content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
        ],
    )]
    public function submit(#[RouteArgument] int $id, ServerRequestInterface $request): ResponseInterface
    {
        $body = $request->getParsedBody();
        /** @var array<string, mixed> $data */
        $data = is_array($body) ? $body : [];

        $channel = $this->resolveChannel($data);
        if ($channel === null) {
            return $this->responseFactory->fail(
                'Channel must be one of: ' . implode(', ', self::CHANNELS) . '.',
                httpCode: Status::UNPROCESSABLE_ENTITY,
            );
        }

        $options = [];
        if (array_key_exists('bankConnectionId', $data) && $data['bankConnectionId'] !== null) {
            $options['bankConnectionId'] = (int) $data['bankConnectionId'];
        }

        $userId = $this->currentUserId($request);

        try {
            $submission = $this->execution->submit($id, $channel, $userId, $options);
        } catch (PaymentRequestNotFoundException) {
            return $this->responseFactory->notFound('Payment request not found.');
        } catch (PaymentExecutionConflictException $e) {
            return $this->responseFactory->fail($e->getMessage(), httpCode: Status::CONFLICT);
        } catch (PaymentExecutionInvalidOrderException $e) {
            return $this->responseFactory->fail($e->getMessage(), httpCode: Status::UNPROCESSABLE_ENTITY);
        } catch (\App\Module\Bank\Domain\Exception\ModulbankUploadRejectedException $e) {
            return $this->responseFactory->fail($e->getMessage(), httpCode: Status::UNPROCESSABLE_ENTITY);
        }

        return $this->responseFactory->success($this->presenter->present($submission));
    }

    #[OA\Post(
        path: '/payment-requests/{id}/bank/unsubmit',
        summary: 'Отозвать передачу платежа в банк',
        description: 'Отзывает передачу, пока банк не принял распоряжение к исполнению (status signed/executed → 409).',
        tags: ['PaymentExecution'],
        parameters: [
            new OA\Parameter(name: 'id', in: 'path', required: true, schema: new OA\Schema(type: 'integer'), description: 'ID заявки на оплату'),
        ],
        responses: [
            new OA\Response(response: 200, description: 'Платёж отозван', content: new OA\JsonContent(ref: '#/components/schemas/SuccessResponse')),
            new OA\Response(response: 404, description: 'Заявка не найдена', content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
            new OA\Response(response: 409, description: 'Платёж подписан/исполнен или не был передан', content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
        ],
    )]
    public function unsubmit(#[RouteArgument] int $id, ServerRequestInterface $request): ResponseInterface
    {
        $userId = $this->currentUserId($request);

        try {
            $submission = $this->execution->unsubmit($id, $userId);
        } catch (PaymentRequestNotFoundException) {
            return $this->responseFactory->notFound('Payment request not found.');
        } catch (PaymentExecutionConflictException $e) {
            return $this->responseFactory->fail($e->getMessage(), httpCode: Status::CONFLICT);
        }

        return $this->responseFactory->success($this->presenter->present($submission));
    }

    #[OA\Get(
        path: '/payment-requests/{id}/bank/status',
        summary: 'Статус передачи платежа в банк',
        description: 'Последняя попытка передачи заявки в банк (null — ещё не передавалась).',
        tags: ['PaymentExecution'],
        parameters: [
            new OA\Parameter(name: 'id', in: 'path', required: true, schema: new OA\Schema(type: 'integer'), description: 'ID заявки на оплату'),
        ],
        responses: [
            new OA\Response(response: 200, description: 'Статус передачи', content: new OA\JsonContent(ref: '#/components/schemas/SuccessResponse')),
            new OA\Response(response: 404, description: 'Заявка не найдена', content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
        ],
    )]
    public function bankStatus(#[RouteArgument] int $id): ResponseInterface
    {
        try {
            $submission = $this->execution->latestByRequestId($id);
        } catch (PaymentRequestNotFoundException) {
            return $this->responseFactory->notFound('Payment request not found.');
        }

        return $this->responseFactory->success($submission === null ? null : $this->presenter->present($submission));
    }

    #[OA\Get(
        path: '/payment-submissions',
        summary: 'Список передач платежей в банк',
        tags: ['PaymentExecution'],
        parameters: [
            new OA\Parameter(name: 'channel', in: 'query', schema: new OA\Schema(type: 'string', enum: self::CHANNELS)),
            new OA\Parameter(name: 'status', in: 'query', schema: new OA\Schema(type: 'string', enum: PaymentStatus::CASES)),
            new OA\Parameter(name: 'paymentRequestId', in: 'query', schema: new OA\Schema(type: 'integer')),
            new OA\Parameter(name: 'page', in: 'query', schema: new OA\Schema(type: 'integer')),
            new OA\Parameter(name: 'perPage', in: 'query', schema: new OA\Schema(type: 'integer')),
        ],
        responses: [
            new OA\Response(response: 200, description: 'Список передач', content: new OA\JsonContent(ref: '#/components/schemas/SuccessResponse')),
        ],
    )]
    public function index(ServerRequestInterface $request): ResponseInterface
    {
        $params = PaginationParams::fromQuery($request->getQueryParams());
        $query = $request->getQueryParams();

        $filters = [];
        if (isset($query['channel']) && is_scalar($query['channel'])) {
            $filters['channel'] = (string) $query['channel'];
        }
        if (isset($query['status']) && is_scalar($query['status'])) {
            $filters['status'] = (string) $query['status'];
        }
        if (isset($query['paymentRequestId']) && is_scalar($query['paymentRequestId'])) {
            $filters['paymentRequestId'] = (int) $query['paymentRequestId'];
        }

        $page = $this->execution->findPage($params, $filters);

        return $this->responseFactory->paginated($page, $this->presenter);
    }

    #[OA\Get(
        path: '/payment-exports/{id}',
        summary: 'Скачать файл «Клиент-Банк» по передаче',
        tags: ['PaymentExecution'],
        parameters: [
            new OA\Parameter(name: 'id', in: 'path', required: true, schema: new OA\Schema(type: 'integer'), description: 'ID экспорта (PaymentExport)'),
        ],
        responses: [
            new OA\Response(response: 200, description: 'Файл (1CClientBankExchange, text/plain)', content: new OA\MediaType(mediaType: 'text/plain')),
            new OA\Response(response: 404, description: 'Экспорт не найден', content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
        ],
    )]
    public function export(#[RouteArgument] int $id): ResponseInterface
    {
        $export = $this->exports->findById($id);
        if (!$export instanceof PaymentExport) {
            return $this->responseFactory->notFound('Payment export not found.');
        }

        $fileName = $export->getFileName();
        $asciiName = str_replace(['"', "\r", "\n"], '', $fileName);

        $response = $this->psrResponseFactory->createResponse(Status::OK);
        $response->getBody()->write($export->getContent());

        return $response
            ->withHeader('Content-Type', $export->getMimeType())
            ->withHeader('Content-Length', (string) strlen($export->getContent()))
            ->withHeader(
                'Content-Disposition',
                'attachment; filename="' . $asciiName . '"; filename*=UTF-8\'\'' . rawurlencode($fileName),
            );
    }

    /**
     * @param array<string, mixed> $data
     */
    private function resolveChannel(array $data): ?string
    {
        if (!array_key_exists('channel', $data) || $data['channel'] === null || $data['channel'] === '') {
            $default = $this->settings->get('payment.execution.default_channel');
            $channel = (string) $default;

            return in_array($channel, self::CHANNELS, true) ? $channel : 'file_1c';
        }

        $raw = $data['channel'];
        $channel = is_string($raw) ? $raw : '';

        return in_array($channel, self::CHANNELS, true) ? $channel : null;
    }

    private function currentUserId(ServerRequestInterface $request): int
    {
        $userId = $request->getAttribute('userId');

        return is_scalar($userId) && ctype_digit((string) $userId) ? (int) $userId : 0;
    }
}

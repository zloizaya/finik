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

namespace App\Module\PaymentRequest\Api\Controller;

use App\Module\PaymentRequest\Domain\Enum\DecidedVia;
use App\Module\PaymentRequest\Domain\Exception\ApprovalTokenExpiredException;
use App\Module\PaymentRequest\Domain\Exception\ApprovalTokenNotFoundException;
use App\Module\PaymentRequest\Domain\Exception\ApprovalTokenUsedException;
use App\Module\PaymentRequest\Domain\Exception\PaymentRequestApprovalException;
use App\Module\PaymentRequest\Domain\Exception\PaymentRequestNotFoundException;
use App\Module\PaymentRequest\Domain\Service\ExternalApprovalServiceInterface;
use DateTimeImmutable;
use OpenApi\Attributes as OA;
use Psr\Http\Message\ResponseFactoryInterface;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Yiisoft\Http\Status;

use function count;
use function explode;
use function hash_equals;
use function is_array;
use function is_string;
use function json_encode;
use function mb_strlen;
use function mb_substr;
use function str_starts_with;
use function trim;

use const JSON_UNESCAPED_UNICODE;

/**
 * Webhook-решения по заявкам из мессенджеров.
 *
 * Формат уведомлений — как у Telegram Bot API:
 *  - Telegram: `{"callback_query": {"data": "finik;approve|<token>"}}` /
 *    `finik;reject|<token>`;
 *  - MAX: `{"message": {"text": "Согласовать <token>"}}` /
 *    `Отклонить <token>`.
 *
 * Секрет проверяется заголовками `X-Telegram-Bot-Api-Secret-Token` (env
 * TELEGRAM_WEBHOOK_SECRET) и `X-Max-Bot-Secret` (env MAX_BOT_TOKEN). Пустой
 * секрет в окружении отключает webhook (503) — обхода проверки по умолчанию
 * больше нет. Неверный секрет → 403; ошибки решения не бросаются наружу:
 * возвращается `200 {ok:false, error: …}`, чтобы мессенджер не зациклил
 * повторы.
 */
final readonly class WebhookController
{
    private const TELEGRAM_HEADER = 'X-Telegram-Bot-Api-Secret-Token';
    private const MAX_HEADER = 'X-Max-Bot-Secret';

    /**
     * Команды MAX: префикс сообщения → одобрение.
     *
     * @var array<string, bool>
     */
    private const MAX_COMMANDS = [
        'Согласовать ' => true,
        'Отклонить ' => false,
    ];

    public function __construct(
        private ExternalApprovalServiceInterface $approvals,
        private string $telegramSecret,
        private string $maxSecret,
        private ResponseFactoryInterface $psrResponseFactory,
    ) {
    }

    #[OA\Post(
        path: '/webhooks/telegram',
        summary: 'Webhook Telegram: решение по заявке',
        description: 'callback_query.data имеет вид finik;approve|<token> или finik;reject|<token>.',
        tags: ['PaymentRequest'],
        requestBody: new OA\RequestBody(
            required: true,
            content: new OA\JsonContent(
                properties: [
                    new OA\Property(property: 'callback_query', type: 'object', nullable: true, properties: [
                        new OA\Property(property: 'data', type: 'string', example: 'finik;approve|abc…'),
                    ]),
                ],
                type: 'object',
            ),
        ),
        responses: [
            new OA\Response(response: 200, description: 'Обработано (ok: true/false)'),
            new OA\Response(response: 403, description: 'Неверный секрет', content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
            new OA\Response(response: 503, description: 'Webhook отключён (секрет не задан в окружении)', content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
        ],
    )]
    public function telegram(ServerRequestInterface $request): ResponseInterface
    {
        if ($this->telegramSecret === '') {
            return $this->json(Status::SERVICE_UNAVAILABLE, false, 'webhook is disabled');
        }

        if (!$this->checkSecret($request, self::TELEGRAM_HEADER, $this->telegramSecret)) {
            return $this->json(Status::FORBIDDEN, false, 'invalid secret');
        }

        $body = $this->jsonBody($request);
        $query = $body['callback_query'] ?? null;
        $raw = is_array($query) ? ($query['data'] ?? null) : null;
        $data = is_string($raw) ? $raw : '';

        if (!str_starts_with($data, 'finik;')) {
            return $this->json(Status::OK, false, 'unsupported payload');
        }

        $parts = explode('|', $data, 2);
        if (count($parts) !== 2 || ($parts[0] !== 'finik;approve' && $parts[0] !== 'finik;reject')) {
            return $this->json(Status::OK, false, 'invalid callback data');
        }

        return $this->decide(
            $parts[1],
            $parts[0] === 'finik;approve',
            DecidedVia::TELEGRAM,
            $request,
        );
    }

    #[OA\Post(
        path: '/webhooks/max',
        summary: 'Webhook MAX: решение по заявке',
        description: 'message.text имеет вид «Согласовать <token>» или «Отклонить <token>».',
        tags: ['PaymentRequest'],
        requestBody: new OA\RequestBody(
            required: true,
            content: new OA\JsonContent(
                properties: [
                    new OA\Property(property: 'message', type: 'object', nullable: true, properties: [
                        new OA\Property(property: 'text', type: 'string', example: 'Согласовать abc…'),
                    ]),
                ],
                type: 'object',
            ),
        ),
        responses: [
            new OA\Response(response: 200, description: 'Обработано (ok: true/false)'),
            new OA\Response(response: 403, description: 'Неверный секрет', content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
            new OA\Response(response: 503, description: 'Webhook отключён (секрет не задан в окружении)', content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
        ],
    )]
    public function max(ServerRequestInterface $request): ResponseInterface
    {
        if ($this->maxSecret === '') {
            return $this->json(Status::SERVICE_UNAVAILABLE, false, 'webhook is disabled');
        }

        if (!$this->checkSecret($request, self::MAX_HEADER, $this->maxSecret)) {
            return $this->json(Status::FORBIDDEN, false, 'invalid secret');
        }

        $body = $this->jsonBody($request);
        $message = $body['message'] ?? null;
        $text = is_array($message) ? ($message['text'] ?? null) : null;

        if (!is_string($text)) {
            return $this->json(Status::OK, false, 'unsupported payload');
        }

        foreach (self::MAX_COMMANDS as $prefix => $approve) {
            if (str_starts_with($text, $prefix)) {
                return $this->decide(trim(mb_substr($text, mb_strlen($prefix))), $approve, DecidedVia::MAX, $request);
            }
        }

        return $this->json(Status::OK, false, 'invalid text');
    }

    /**
     * @return array<string, mixed>
     */
    private function jsonBody(ServerRequestInterface $request): array
    {
        $body = $request->getParsedBody();

        if (!is_array($body)) {
            return [];
        }

        /** @var array<string, mixed> $body */
        return $body;
    }

    private function checkSecret(ServerRequestInterface $request, string $header, string $configured): bool
    {
        $present = trim($request->getHeaderLine($header));

        return $present !== '' && hash_equals($configured, $present);
    }

    private function decide(
        string $token,
        bool $approve,
        DecidedVia $via,
        ServerRequestInterface $request,
    ): ResponseInterface {
        $server = $request->getServerParams();
        $ip = isset($server['REMOTE_ADDR']) && is_string($server['REMOTE_ADDR'])
            ? $server['REMOTE_ADDR']
            : null;
        $userAgent = trim($request->getHeaderLine('User-Agent'));

        try {
            if ($approve) {
                $this->approvals->approve($token, null, $via, new DateTimeImmutable(), [
                    'ip' => $ip,
                    'userAgent' => $userAgent === '' ? null : $userAgent,
                ]);
            } else {
                $this->approvals->reject($token, null, $via, new DateTimeImmutable(), [
                    'ip' => $ip,
                    'userAgent' => $userAgent === '' ? null : $userAgent,
                ]);
            }
        } catch (
            ApprovalTokenNotFoundException
            | ApprovalTokenExpiredException
            | ApprovalTokenUsedException
            | PaymentRequestApprovalException
            | PaymentRequestNotFoundException $exception
        ) {
            return $this->json(Status::OK, false, $exception->getMessage());
        }

        return $this->json(Status::OK, true);
    }

    private function json(int $status, bool $ok, ?string $error = null): ResponseInterface
    {
        $payload = [
            'ok' => $ok,
        ];
        if ($error !== null) {
            $payload['error'] = $error;
        }

        $response = $this->psrResponseFactory->createResponse($status);
        $response->getBody()->write((string) json_encode($payload, JSON_UNESCAPED_UNICODE));

        return $response->withHeader('Content-Type', 'application/json; charset=utf-8');
    }
}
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

namespace App\Module\Idempotency\Api\Middleware;

use App\Api\Shared\ResponseFactory;
use App\Module\Idempotency\Domain\Entity\IdempotencyKey;
use App\Module\Idempotency\Domain\Service\IdempotencyServiceInterface;
use Psr\Http\Message\ResponseFactoryInterface;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\StreamFactoryInterface;
use Psr\Http\Message\ServerRequestInterface;
use Psr\Http\Server\MiddlewareInterface;
use Psr\Http\Server\RequestHandlerInterface;
use Yiisoft\DataResponse\DataStream\DataStream;
use Yiisoft\Http\Status;
use Yiisoft\Validator\Rule\Length;
use Yiisoft\Validator\Rule\Regex;
use Yiisoft\Validator\ValidatorInterface;
use Throwable;

use function hash;
use function json_encode;
use function strlen;
use function strtoupper;
use function trim;

/**
 * Идемпотентность POST-запросов по заголовку `Idempotency-Key`.
 *
 * Логика:
 * - без заголовка запрос выполняется как обычно (обратная совместимость);
 * - первый запрос резервирует ключ в БД и выполняется как обычно; успешный ответ
 *   (код < 400) сохраняется целиком;
 * - повтор с тем же ключом и тем же телом отдаёт сохранённый ответ с заголовком
 *   `Idempotency-Replayed: true` — операция второй раз не выполняется;
 * - повтор с тем же ключом, но другим телом (или на другом эндпоинте) — `409`;
 * - параллельный повтор, пока первый запрос ещё выполняется, — `409`;
 * - ответ с кодом >= 400 не запоминается, ключ освобождается для повторной попытки.
 *
 * Ключ живёт 24 часа (`IdempotencyService::TTL_HOURS`), очистка — `idempotency:purge`.
 */
final readonly class IdempotencyMiddleware implements MiddlewareInterface
{
    private const KEY_HEADER = 'Idempotency-Key';
    private const REPLAYED_HEADER = 'Idempotency-Replayed';
    private const MIN_KEY_LENGTH = 8;
    private const MAX_KEY_LENGTH = 255;
    private const JSON_CONTENT_TYPE = 'application/json; charset=UTF-8';

    public function __construct(
        private IdempotencyServiceInterface $service,
        private ResponseFactory $responseFactory,
        private ValidatorInterface $validator,
        private ResponseFactoryInterface $httpResponseFactory,
        private StreamFactoryInterface $streamFactory,
    ) {}

    public function process(ServerRequestInterface $request, RequestHandlerInterface $handler): ResponseInterface
    {
        $key = trim($request->getHeaderLine(self::KEY_HEADER));
        if ($key === '') {
            return $handler->handle($request);
        }

        $invalid = $this->validateKey($key);
        if ($invalid !== null) {
            return $invalid->withHeader(self::KEY_HEADER, $key);
        }

        $path = $request->getUri()->getPath();
        $endpoint = strtoupper($request->getMethod()) . ' ' . $path;
        $requestHash = hash('sha256', $endpoint . "\n" . (string) $request->getBody());

        // Ключ уникален в паре с пользователем: AuthenticationMiddleware кладёт
        // userId (string) до этого middleware; анонимные запросы получают null.
        $userId = $request->getAttribute('userId');
        $userId = is_string($userId) && $userId !== '' ? $userId : null;

        $decision = $this->service->begin($key, $endpoint, $requestHash, $userId);

        if ($decision->isConflict()) {
            return $this->responseFactory
                ->fail($decision->getMessage(), httpCode: Status::CONFLICT)
                ->withHeader(self::KEY_HEADER, $key);
        }

        if ($decision->isReplay()) {
            return $this->replay($decision->getRecord());
        }

        $record = $decision->getRecord();

        try {
            $response = $handler->handle($request);
        } catch (Throwable $e) {
            // Внутренняя ошибка не должна блокировать ключ на сутки: отпускаем его.
            $this->service->discard($record);

            throw $e;
        }

        if ($response->getStatusCode() >= Status::BAD_REQUEST) {
            $this->service->discard($record);

            return $response->withHeader(self::KEY_HEADER, $key);
        }

        $this->storeResponse($record, $response);

        return $response
            ->withHeader(self::KEY_HEADER, $key)
            ->withHeader(self::REPLAYED_HEADER, 'false');
    }

    private function validateKey(string $key): ResponseInterface|null
    {
        $validation = $this->validator->validate(
            ['idempotencyKey' => $key],
            [
                'idempotencyKey' => [
                    new Length(min: self::MIN_KEY_LENGTH, max: self::MAX_KEY_LENGTH),
                    new Regex('~^[A-Za-z0-9._:\-]+$~'),
                ],
            ],
        );

        return $validation->isValid() ? null : $this->responseFactory->failValidation($validation);
    }

    /**
     * Воспроизвести сохранённый ответ.
     *
     * Отдаём сохранённое тело байт-в-байт: `DataStream` в этой точке ещё не
     * отформатирован и не имеет `Content-Type` (его проставит внешний
     * `ContentNegotiatorDataResponseMiddleware`), поэтому готовый JSON-строку
     * проще вернуть сырым ответом, чем пересобирать через `ResponseFactory`.
     */
    private function replay(IdempotencyKey $record): ResponseInterface
    {
        $status = $record->getResponseStatus() ?? Status::OK;
        $body = $record->getResponseBody() ?? '';
        $contentType = $record->getResponseContentType() ?? self::JSON_CONTENT_TYPE;

        return $this->httpResponseFactory
            ->createResponse($status)
            ->withBody($this->streamFactory->createStream($body))
            ->withHeader('Content-Type', $contentType)
            ->withHeader('Content-Length', (string) strlen($body))
            ->withHeader(self::KEY_HEADER, $record->getKey())
            ->withHeader(self::REPLAYED_HEADER, 'true');
    }

    /**
     * Запомнить успешный ответ.
     *
     * Ответы API — это `HttpSoftResponse`, у которого тело-`DataStream` ещё не
     * отформатировано (форматирование делает внешний `ContentNegotiator`). Поэтому
     * JSON забираем из `DataStream::getData()`, а не из тела ответа: иначе
     * `__toString()` бросит «Formatter is not set».
     */
    private function storeResponse(IdempotencyKey $record, ResponseInterface $response): void
    {
        $stream = $response->getBody();

        if ($stream instanceof DataStream) {
            $body = json_encode($stream->getData(), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
            $contentType = self::JSON_CONTENT_TYPE;
        } else {
            $body = (string) $stream;
            $contentType = $response->getHeaderLine('Content-Type');
        }

        $this->service->complete(
            $record,
            $response->getStatusCode(),
            $body === false ? '{}' : $body,
            $contentType === '' ? null : $contentType,
        );
    }
}

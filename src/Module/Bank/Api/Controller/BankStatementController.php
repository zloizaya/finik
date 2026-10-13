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

namespace App\Module\Bank\Api\Controller;

use App\Api\Shared\ResponseFactory;
use App\Module\Bank\Domain\Exception\BankAuthenticationException;
use App\Module\Bank\Domain\Exception\BankConnectionNotFoundException;
use App\Module\Bank\Domain\Exception\BankInvalidPeriodException;
use App\Module\Bank\Domain\Exception\BankProviderSystemException;
use App\Module\Bank\Domain\Exception\ModulbankAccountNotFoundException;
use App\Module\Bank\Domain\Exception\ModulbankInvalidCredentialsException;
use App\Module\Bank\Domain\Exception\ModulbankRateLimitException;
use App\Module\Bank\Domain\Service\BankConnectionServiceInterface;
use App\Module\Bank\Domain\Service\BankStatementSyncServiceInterface;
use App\Module\Job\Api\Presenter\JobPresenter;
use App\Module\Job\Domain\Enum\JobType;
use App\Module\Job\Domain\Service\JobServiceInterface;
use DateTimeImmutable;
use OpenApi\Attributes as OA;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Yiisoft\Http\Status;
use Yiisoft\Validator\Rule\BooleanValue;
use Yiisoft\Validator\Rule\Date\Date;
use Yiisoft\Validator\Rule\Integer;
use Yiisoft\Validator\Rule\Required;
use Yiisoft\Validator\ValidatorInterface;

use function array_key_exists;
use function is_array;

/**
 * Синхронизация банковских выписок.
 */
final readonly class BankStatementController
{
    public function __construct(
        private BankStatementSyncServiceInterface $syncService,
        private JobServiceInterface $jobService,
        private BankConnectionServiceInterface $connectionService,
        private ResponseFactory $responseFactory,
        private ValidatorInterface $validator,
    ) {
    }

    #[OA\Parameter(
        name: 'Idempotency-Key',
        in: 'header',
        required: false,
        description: 'Ключ идемпотентности: 8..255 символов (A-Z, a-z, 0-9, `.`, `_`, `:`, `-`). Повтор запроса с тем же ключом и тем же телом возвращает сохранённый ответ и НЕ выполняет операцию повторно; в ответе будет заголовок `Idempotency-Replayed`. Срок жизни ключа — 24 часа.',
        schema: new OA\Schema(type: 'string', minLength: 8, maxLength: 255),
    )]
    #[OA\Post(
        path: '/bank/statements/sync',
        summary: 'Синхронизация выписки банка за период',
        tags: ['Bank'],
        security: [['bearerAuth' => []]],
        requestBody: new OA\RequestBody(
            required: true,
            content: new OA\JsonContent(
                properties: [
                    new OA\Property(property: 'connectionId', type: 'integer', description: 'ID банковского подключения'),
                    new OA\Property(property: 'from', type: 'string', example: '2026-09-01', description: 'Дата начала (Y-m-d)'),
                    new OA\Property(property: 'to', type: 'string', example: '2026-09-30', description: 'Дата окончания (Y-m-d)'),
                    new OA\Property(property: 'async', type: 'boolean', example: false, description: 'Поставить в очередь и вернуть jobId вместо синхронного выполнения'),
                ],
                type: 'object',
            ),
        ),
        responses: [
            new OA\Response(response: 200, description: 'Результат синхронизации'),
            new OA\Response(response: 202, description: 'Задача поставлена в очередь (async: true)'),
            new OA\Response(response: 401, description: 'Ошибка аутентификации у провайдера', content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
            new OA\Response(response: 404, description: 'Подключение не найдено', content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
            new OA\Response(response: 422, description: 'Ошибка валидации/периода/неверный токен провайдера', content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
            new OA\Response(response: 502, description: 'Ошибка API провайдера', content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
            new OA\Response(response: 503, description: 'Лимит запросов / сервисные работы API', content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
        ],
    )]
    public function sync(ServerRequestInterface $request): ResponseInterface
    {
        $body = $request->getParsedBody();
        $data = is_array($body) ? $body : [];

        $result = $this->validator->validate($data, [
            'connectionId' => [new Required(), new Integer(min: 1)],
            'from' => [new Required(), new Date(format: 'php:Y-m-d')],
            'to' => [new Required(), new Date(format: 'php:Y-m-d')],
            'async' => [new BooleanValue(skipOnEmpty: true)],
        ]);

        if (!$result->isValid()) {
            return $this->responseFactory->failValidation($result);
        }

        $from = $this->parseDate((string) $data['from']);
        $to = $this->parseDate((string) $data['to']);

        if (array_key_exists('async', $data) && $data['async'] === true) {
            // Подключение проверяем до постановки в очередь, иначе задача
            // была бы принята и падала бы на каждой попытке.
            if ($this->connectionService->findById((int) $data['connectionId']) === null) {
                return $this->responseFactory->notFound('Bank connection not found.');
            }

            try {
                $this->syncService->validatePeriod($from, $to);
            } catch (BankInvalidPeriodException $e) {
                return $this->responseFactory->fail(
                    $e->getMessage(),
                    httpCode: Status::UNPROCESSABLE_ENTITY,
                );
            }

            $job = $this->jobService->enqueue(JobType::BankStatementSync, [
                'connectionId' => (int) $data['connectionId'],
                'from' => $from->format('Y-m-d'),
                'to' => $to->format('Y-m-d'),
            ]);

            return $this->responseFactory
                ->success($job, new JobPresenter())
                ->withStatus(Status::ACCEPTED);
        }

        try {
            $syncResult = $this->syncService->syncConnection(
                (int) $data['connectionId'],
                $from,
                $to,
            );
        } catch (BankConnectionNotFoundException) {
            return $this->responseFactory->notFound('Bank connection not found.');
        } catch (BankInvalidPeriodException $e) {
            return $this->responseFactory->fail(
                $e->getMessage(),
                httpCode: Status::UNPROCESSABLE_ENTITY,
            );
        } catch (BankAuthenticationException $e) {
            return $this->responseFactory->fail(
                $e->getMessage(),
                httpCode: Status::UNAUTHORIZED,
            );
        } catch (BankProviderSystemException $e) {
            return $this->providerErrorResponse($e);
        }

        return $this->responseFactory->success($syncResult->toArray());
    }

    private function parseDate(string $value): DateTimeImmutable
    {
        $date = DateTimeImmutable::createFromFormat('!Y-m-d', $value);

        return $date !== false ? $date : new DateTimeImmutable($value);
    }

    /**
     * Системная ошибка провайдера банка → HTTP-ответ.
     *
     * Маппинг статусов: неверный токен → 422 (не 401, иначе фронт разлогинит
     * сессию Finik), счёт не найден у провайдера → 404, лимит запросов → 503,
     * сервисные работы API (503) → 503, прочие сбои → 502.
     */
    private function providerErrorResponse(BankProviderSystemException $e): ResponseInterface
    {
        $status = match (true) {
            $e instanceof ModulbankInvalidCredentialsException => Status::UNPROCESSABLE_ENTITY,
            $e instanceof ModulbankAccountNotFoundException => Status::NOT_FOUND,
            $e instanceof ModulbankRateLimitException => Status::SERVICE_UNAVAILABLE,
            $e->getCode() === 503 => Status::SERVICE_UNAVAILABLE,
            default => Status::BAD_GATEWAY,
        };

        return $this->responseFactory->fail($e->getMessage(), httpCode: $status);
    }
}
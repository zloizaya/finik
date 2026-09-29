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

namespace App\Module\Job\Api\Controller;

use App\Api\Shared\ResponseFactory;
use App\Module\Job\Api\Presenter\JobPresenter;
use App\Module\Job\Domain\Enum\JobStatus;
use App\Module\Job\Domain\Enum\JobType;
use App\Module\Job\Domain\Exception\JobNotFoundException;
use App\Module\Job\Domain\Service\JobServiceInterface;
use App\Shared\Api\Pagination\PaginationParams;
use OpenApi\Attributes as OA;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Yiisoft\Router\HydratorAttribute\RouteArgument;
use Yiisoft\Validator\Rule\Each;
use Yiisoft\Validator\Rule\In;
use Yiisoft\Validator\ValidatorInterface;

use function array_map;
use function explode;
use function is_string;
use function trim;

/**
 * Просмотр очереди отложенных операций (только чтение).
 *
 * Задачи ставятся в очередь внутренними сценариями (async-режим API, cron) —
 * ручного создания через API нет: payload привязан к доменному сервису.
 * Доступ — администратор (права `job/index`, `job/view`).
 */
final readonly class JobController
{
    public function __construct(
        private JobServiceInterface $service,
        private ResponseFactory $responseFactory,
        private ValidatorInterface $validator,
    ) {
    }

    #[OA\Get(
        path: '/jobs',
        summary: 'Список задач очереди',
        description: 'Отложенные операции с их статусом, результатом и ошибками. '
            . 'Фильтры: `type` (один или список через запятую), `status`.',
        tags: ['Job'],
        parameters: [
            new OA\Parameter(name: 'type', in: 'query', required: false, schema: new OA\Schema(type: 'string', enum: ['bank:statement:sync', 'recurring:run', 'notification:process', 'pdf:generate', 'currency:import-cbr', 'invoice:overdue-detection']), description: 'Тип задачи (можно перечислить через запятую)'),
            new OA\Parameter(name: 'status', in: 'query', required: false, schema: new OA\Schema(type: 'string', enum: ['pending', 'running', 'done', 'failed']), description: 'Фильтр по статусу (можно перечислить через запятую)'),
            new OA\Parameter(name: 'page', in: 'query', required: false, schema: new OA\Schema(type: 'integer', minimum: 1, default: 1), description: 'Номер страницы (с 1)'),
            new OA\Parameter(name: 'perPage', in: 'query', required: false, schema: new OA\Schema(type: 'integer', minimum: 1, maximum: 200, default: 50), description: 'Размер страницы (1..200)'),
        ],
        responses: [
            new OA\Response(response: 200, description: 'Страница задач очереди', content: new OA\JsonContent(ref: '#/components/schemas/PaginatedResponse')),
            new OA\Response(response: 401, description: 'Требуется аутентификация', content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
            new OA\Response(response: 422, description: 'Ошибка валидации', content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
        ],
        security: [['bearerAuth' => []]],
    )]
    public function index(ServerRequestInterface $request): ResponseInterface
    {
        $query = $request->getQueryParams();

        $types = $this->list($query['type'] ?? null);
        $statuses = $this->list($query['status'] ?? null);

        $params = $query;
        $params['type'] = $types;
        $params['status'] = $statuses;

        $result = $this->validator->validate(
            $params,
            [
                'type' => [new Each(new In(JobType::values()), skipOnEmpty: true)],
                'status' => [new Each(new In(JobStatus::values()), skipOnEmpty: true)],
            ] + PaginationParams::rules(),
        );

        if (!$result->isValid()) {
            return $this->responseFactory->failValidation($result);
        }

        return $this->responseFactory->paginated(
            $this->service->findPage(
                PaginationParams::fromQuery($query),
                $this->jobTypes($types),
                $this->jobStatuses($statuses),
            ),
            new JobPresenter(),
        );
    }

    #[OA\Get(
        path: '/jobs/{id}',
        summary: 'Задача очереди по id',
        tags: ['Job'],
        parameters: [new OA\Parameter(name: 'id', in: 'path', required: true, schema: new OA\Schema(type: 'integer'))],
        responses: [
            new OA\Response(response: 200, description: 'Задача очереди', content: new OA\JsonContent(ref: '#/components/schemas/SuccessResponse')),
            new OA\Response(response: 404, description: 'Задача не найдена', content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
        ],
        security: [['bearerAuth' => []]],
    )]
    public function view(#[RouteArgument] int $id): ResponseInterface
    {
        try {
            $job = $this->service->get($id);
        } catch (JobNotFoundException) {
            return $this->responseFactory->notFound('Job not found.');
        }

        return $this->responseFactory->success($job, new JobPresenter());
    }

    /**
     * @param list<mixed> $types
     * @return list<JobType>
     */
    private function jobTypes(array $types): array
    {
        $result = [];

        foreach ($types as $type) {
            $result[] = JobType::from((string) $type);
        }

        return $result;
    }

    /**
     * @param list<mixed> $values
     *
     * @return list<JobStatus>
     */
    private function jobStatuses(array $values): array
    {
        $statuses = [];
        foreach ($values as $value) {
            $statuses[] = JobStatus::from((string) $value);
        }

        return $statuses;
    }

    /**
     * Фильтр принимает одиночное значение или список через запятую.
     *
     * @return list<string>
     */
    private function list(mixed $value): array
    {
        if (!is_string($value) || $value === '') {
            return [];
        }

        return array_map(static fn (string $item): string => trim($item), explode(',', $value));
    }
}

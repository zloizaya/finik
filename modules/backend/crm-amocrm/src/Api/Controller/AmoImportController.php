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
use App\Module\Crm\Api\Presenter\AmoImportRunPresenter;
use App\Module\Crm\Application\Service\AmoImportRunner;
use App\Module\Crm\Domain\Entity\AmoImportRun;
use App\Module\Crm\Domain\Enum\AmoImportPhase;
use App\Module\Crm\Domain\Exception\AmoConnectionException;
use App\Module\Crm\Domain\Repository\AmoImportRunRepositoryInterface;
use DateTimeImmutable;
use OpenApi\Attributes as OA;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Psr\Log\LoggerInterface;
use Throwable;
use Yiisoft\Http\Status;

use function set_time_limit;

/**
 * История и запуск extract/load-миграции amoCRM.
 */
final readonly class AmoImportController
{
    public function __construct(
        private AmoImportRunRepositoryInterface $runs,
        private AmoImportRunPresenter $presenter,
        private AmoImportRunner $runner,
        private ResponseFactory $response,
        private LoggerInterface $logger,
    ) {
    }

    public function runs(ServerRequestInterface $request): ResponseInterface
    {
        return $this->response->success([
            'items' => $this->presenter->presentCollection($this->runs->findLatest(50)),
        ]);
    }

    #[OA\Post(
        path: '/crm/amocrm/import/extract',
        summary: 'Выгрузить все поддерживаемые сущности amoCRM в сырой архив',
        tags: ['Crm'],
        responses: [
            new OA\Response(response: 200, description: 'Итоги выгрузки: totals и runs'),
            new OA\Response(response: 422, description: 'amoCRM не подключён или отклонил запрос', content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
            new OA\Response(response: 500, description: 'Выгрузка прервана ошибкой', content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
        ],
    )]
    public function extract(): ResponseInterface
    {
        return $this->run(AmoImportPhase::EXTRACT);
    }

    #[OA\Post(
        path: '/crm/amocrm/import/load',
        summary: 'Загрузить сохранённые данные amoCRM в сущности Finik',
        tags: ['Crm'],
        responses: [
            new OA\Response(response: 200, description: 'Итоги загрузки: totals и runs'),
            new OA\Response(response: 422, description: 'amoCRM не подключён или сырые данные недоступны', content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
            new OA\Response(response: 500, description: 'Загрузка прервана ошибкой', content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
        ],
    )]
    public function load(): ResponseInterface
    {
        return $this->run(AmoImportPhase::LOAD);
    }

    private function run(AmoImportPhase $phase): ResponseInterface
    {
        // Полная миграция может идти минутами; php.ini в контейнере уже
        // ставит max_execution_time=0, но эндпоинт не должен зависеть от него.
        set_time_limit(0);

        $startedAt = new DateTimeImmutable();

        try {
            $runs = $phase === AmoImportPhase::EXTRACT
                ? $this->runner->extractAll()
                : $this->runner->loadAll();
        } catch (AmoConnectionException $exception) {
            $this->logger->warning('amoCRM migration failed.', [
                'phase' => $phase->value,
                'error' => $exception->getMessage(),
            ]);

            return $this->response->fail(
                $exception->getMessage(),
                httpCode: Status::UNPROCESSABLE_ENTITY,
            );
        } catch (Throwable $exception) {
            $this->logger->error('amoCRM migration interrupted.', [
                'phase' => $phase->value,
                'exception' => $exception,
            ]);

            return $this->response->fail(
                'Миграция amoCRM прервана: ' . $exception->getMessage(),
                httpCode: Status::INTERNAL_SERVER_ERROR,
            );
        }

        return $this->response->success($this->presentSummary(
            $phase,
            $runs,
            $startedAt,
            new DateTimeImmutable(),
        ));
    }

    /**
     * @param list<AmoImportRun> $runs
     * @return array<string, mixed>
     */
    private function presentSummary(
        AmoImportPhase $phase,
        array $runs,
        DateTimeImmutable $startedAt,
        DateTimeImmutable $finishedAt,
    ): array {
        $totals = [
            'extractedCount' => 0,
            'loadedCount' => 0,
            'skippedCount' => 0,
            'failedCount' => 0,
        ];

        foreach ($runs as $run) {
            $totals['extractedCount'] += $run->getExtractedCount();
            $totals['loadedCount'] += $run->getLoadedCount();
            $totals['skippedCount'] += $run->getSkippedCount();
            $totals['failedCount'] += $run->getFailedCount();
        }

        return [
            'phase' => $phase->value,
            'startedAt' => $startedAt->format(DATE_ATOM),
            'finishedAt' => $finishedAt->format(DATE_ATOM),
            'totals' => $totals,
            'runs' => $this->presenter->presentCollection($runs),
        ];
    }
}

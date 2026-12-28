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
 */

namespace App\Module\Audit\Api\Controller;

use App\Api\Shared\ResponseFactory;
use App\Module\Audit\Domain\Exception\SupervisorLogException;
use App\Module\Audit\Domain\Service\SupervisorLogServiceInterface;
use OpenApi\Attributes as OA;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Yiisoft\Router\HydratorAttribute\RouteArgument;

use function array_key_exists;
use function ctype_digit;
use function is_string;

final readonly class SupervisorLogController
{
    public function __construct(
        private SupervisorLogServiceInterface $supervisor,
        private ResponseFactory $responseFactory,
    ) {
    }

    #[OA\Get(path: '/audit/supervisor/processes', summary: 'Процессы Supervisor', tags: ['Audit'], responses: [new OA\Response(response: 200, description: 'Список процессов')])]
    public function processes(): ResponseInterface
    {
        try {
            return $this->responseFactory->success(['items' => $this->supervisor->processes()]);
        } catch (SupervisorLogException $exception) {
            return $this->fail($exception);
        }
    }

    #[OA\Get(path: '/audit/supervisor/log', summary: 'Лог активности Supervisor', tags: ['Audit'], responses: [new OA\Response(response: 200, description: 'Фрагмент лога')])]
    public function log(ServerRequestInterface $request): ResponseInterface
    {
        try {
            [$offset, $length, $tail] = $this->pagination($request->getQueryParams());

            return $this->responseFactory->success(
                $this->supervisor->activityLog($offset, $length, $tail),
            );
        } catch (SupervisorLogException $exception) {
            return $this->fail($exception);
        }
    }

    #[OA\Get(path: '/audit/supervisor/process/{name}/log', summary: 'Лог процесса Supervisor', tags: ['Audit'], responses: [new OA\Response(response: 200, description: 'Фрагмент лога')])]
    public function processLog(
        ServerRequestInterface $request,
        #[RouteArgument] string $name,
    ): ResponseInterface {
        $query = $request->getQueryParams();
        $stream = $query['stream'] ?? 'stdout';
        if (!is_string($stream) || ($stream !== 'stdout' && $stream !== 'stderr')) {
            return $this->responseFactory->fail(
                'Параметр stream должен быть stdout или stderr.',
                httpCode: 422,
            );
        }

        try {
            [$offset, $length, $tail] = $this->pagination($query);

            return $this->responseFactory->success(
                $this->supervisor->processLog($name, $stream, $offset, $length, $tail),
            );
        } catch (SupervisorLogException $exception) {
            return $this->fail($exception);
        }
    }

    /**
     * @param array<string, mixed> $query
     * @return array{int, int, int|null}
     */
    private function pagination(array $query): array
    {
        $offset = $this->nonNegativeInt($query['offset'] ?? null, 'offset', 0);
        $length = $this->nonNegativeInt($query['length'] ?? null, 'length', 65536);
        if ($length < 1 || $length > 262144) {
            throw SupervisorLogException::invalidValue('length', 'Допустимый диапазон: 1..262144.');
        }

        $tail = null;
        if (array_key_exists('tail', $query) && $query['tail'] !== null && $query['tail'] !== '') {
            $raw = $query['tail'];
            if (!is_int($raw) && !(is_string($raw) && ctype_digit($raw))) {
                throw SupervisorLogException::invalidValue('tail', 'Ожидается целое число.');
            }
            $tail = (int) $raw;
            if ($tail < 1 || $tail > 2000) {
                throw SupervisorLogException::invalidValue('tail', 'Допустимый диапазон: 1..2000.');
            }
        }

        return [$offset, $length, $tail];
    }

    private function nonNegativeInt(mixed $raw, string $field, int $default): int
    {
        if ($raw === null || $raw === '') {
            return $default;
        }
        if (!is_int($raw) && !(is_string($raw) && ctype_digit($raw))) {
            throw SupervisorLogException::invalidValue($field, 'Ожидается неотрицательное целое число.');
        }
        $value = (int) $raw;
        if ($value < 0) {
            throw SupervisorLogException::invalidValue($field, 'Ожидается неотрицательное целое число.');
        }

        return $value;
    }

    private function fail(SupervisorLogException $exception): ResponseInterface
    {
        return $this->responseFactory->fail(
            $exception->getMessage(),
            httpCode: $exception->getHttpStatusCode(),
        );
    }
}

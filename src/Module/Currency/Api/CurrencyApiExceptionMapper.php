<?php

declare(strict_types=1);

namespace App\Module\Currency\Api;

use App\Api\Shared\ResponseFactory;
use App\Module\Currency\Domain\Exception\CurrencyInUseException;
use App\Module\Currency\Domain\Exception\CurrencyNotFoundException;
use App\Module\Currency\Domain\Exception\CurrencyValidationException;
use InvalidArgumentException;
use Psr\Http\Message\ResponseInterface;
use Yiisoft\Http\Status;

/**
 * Отображение доменных исключений справочника валют в HTTP-статусы:
 * 404 — валюта не найдена, 409 — валюта используется, 422 — ошибка данных.
 */
final readonly class CurrencyApiExceptionMapper
{
    public function __construct(
        private ResponseFactory $responseFactory,
    ) {}

    public function toResponse(\Throwable $exception): ResponseInterface
    {
        if ($exception instanceof CurrencyNotFoundException) {
            return $this->responseFactory->notFound($exception->getMessage());
        }

        if ($exception instanceof CurrencyInUseException) {
            return $this->responseFactory->fail(
                $exception->getMessage(),
                httpCode: Status::CONFLICT,
            );
        }

        if ($exception instanceof CurrencyValidationException) {
            return $this->responseFactory->fail(
                $exception->getMessage(),
                httpCode: $exception->isConflict() ? Status::CONFLICT : Status::UNPROCESSABLE_ENTITY,
            );
        }

        if ($exception instanceof InvalidArgumentException) {
            return $this->responseFactory->fail(
                $exception->getMessage(),
                httpCode: Status::UNPROCESSABLE_ENTITY,
            );
        }

        throw $exception;
    }
}

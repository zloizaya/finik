<?php

declare(strict_types=1);

namespace App\Module\Accounting\Api;

use App\Api\Shared\ResponseFactory;
use App\Module\Accounting\Domain\Exception\AccountingConflictException;
use App\Module\Accounting\Domain\Exception\AccountingNotFoundException;
use App\Module\Accounting\Domain\Exception\AccountingValidationException;
use InvalidArgumentException;
use Psr\Http\Message\ResponseInterface;
use Yiisoft\Http\Status;

/**
 * Единое отображение доменных исключений Accounting API в HTTP-статусы:
 * 404 — счёт/проводка/период/правило не найдены; 409 — конфликт инварианта
 * (закрытый период, используемый счёт, повторное проведение); 422 — данные.
 */
final readonly class AccountingApiExceptionMapper
{
    public function __construct(
        private ResponseFactory $responseFactory,
    ) {}

    public function toResponse(\Throwable $exception): ResponseInterface
    {
        if ($exception instanceof AccountingNotFoundException) {
            return $this->responseFactory->notFound($exception->getMessage());
        }

        if ($exception instanceof AccountingConflictException) {
            return $this->responseFactory->fail(
                $exception->getMessage(),
                httpCode: Status::CONFLICT,
            );
        }

        if ($exception instanceof AccountingValidationException || $exception instanceof InvalidArgumentException) {
            return $this->responseFactory->fail(
                $exception->getMessage(),
                httpCode: Status::UNPROCESSABLE_ENTITY,
            );
        }

        throw $exception;
    }
}

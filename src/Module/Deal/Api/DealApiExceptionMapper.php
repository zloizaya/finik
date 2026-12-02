<?php

declare(strict_types=1);

namespace App\Module\Deal\Api;

use App\Api\Shared\ResponseFactory;
use App\Module\Deal\Domain\Exception\DealConflictException;
use App\Module\Deal\Domain\Exception\DealCustomFieldConflictException;
use App\Module\Deal\Domain\Exception\DealCustomFieldNotFoundException;
use App\Module\Deal\Domain\Exception\DealCustomFieldValidationException;
use App\Module\Deal\Domain\Exception\DealNotFoundException;
use App\Module\Deal\Domain\Exception\DealPipelineNotFoundException;
use App\Module\Deal\Domain\Exception\DealStageNotFoundException;
use App\Module\Deal\Domain\Exception\DealTagNotFoundException;
use App\Module\Deal\Domain\Exception\DealTypeNotFoundException;
use App\Module\Deal\Domain\Exception\DealValidationException;
use InvalidArgumentException;
use Psr\Http\Message\ResponseInterface;
use Yiisoft\Http\Status;
use Yiisoft\Validator\Result;

use function explode;

/**
 * Единое отображение доменных исключений Deal API в HTTP-статусы.
 *
 * 404 — сущность справочника/сделки не найдена;
 * 409 — конфликт инварианта (используемая стадия, дубль имени, последняя воронка);
 * 422 — ошибка входных данных.
 */
final readonly class DealApiExceptionMapper
{
    public function __construct(
        private ResponseFactory $responseFactory,
    ) {}

    public function toResponse(\Throwable $exception): ResponseInterface
    {
        if (
            $exception instanceof DealNotFoundException
            || $exception instanceof DealPipelineNotFoundException
            || $exception instanceof DealStageNotFoundException
            || $exception instanceof DealTypeNotFoundException
            || $exception instanceof DealTagNotFoundException
            || $exception instanceof DealCustomFieldNotFoundException
        ) {
            return $this->responseFactory->notFound($exception->getMessage());
        }

        if ($exception instanceof DealConflictException || $exception instanceof DealCustomFieldConflictException) {
            return $this->responseFactory->fail(
                $exception->getMessage(),
                httpCode: Status::CONFLICT,
            );
        }

        if ($exception instanceof DealCustomFieldValidationException) {
            $result = new Result();
            foreach ($exception->getErrors() as $path => $message) {
                $result->addError($message, valuePath: explode('.', $path));
            }

            return $this->responseFactory->failValidation($result);
        }

        if ($exception instanceof DealValidationException || $exception instanceof InvalidArgumentException) {
            return $this->responseFactory->fail(
                $exception->getMessage(),
                httpCode: Status::UNPROCESSABLE_ENTITY,
            );
        }

        throw $exception;
    }
}

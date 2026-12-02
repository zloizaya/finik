<?php

declare(strict_types=1);

namespace App\Shared\CustomField\Api;

use App\Api\Shared\ResponseFactory;
use App\Shared\CustomField\Domain\Exception\CustomFieldConflictException;
use App\Shared\CustomField\Domain\Exception\CustomFieldNotFoundException;
use App\Shared\CustomField\Domain\Exception\CustomFieldValidationException;
use Psr\Http\Message\ResponseInterface;
use Yiisoft\Http\Status;
use Yiisoft\Validator\Result;

use function explode;

/**
 * Единое отображение доменных исключений пользовательских полей в HTTP.
 *
 * 404 — определение не найдено; 409 — дубликат/смена типа используемого поля;
 * 422 — ошибка входных данных с путями `customFields.<code>`.
 */
final readonly class CustomFieldApiExceptionMapper
{
    public function __construct(
        private ResponseFactory $responseFactory,
    ) {
    }

    public function toResponse(\Throwable $exception): ResponseInterface
    {
        if ($exception instanceof CustomFieldNotFoundException) {
            return $this->responseFactory->notFound($exception->getMessage());
        }

        if ($exception instanceof CustomFieldConflictException) {
            return $this->responseFactory->fail(
                $exception->getMessage(),
                httpCode: Status::CONFLICT,
            );
        }

        if ($exception instanceof CustomFieldValidationException) {
            $result = new Result();
            foreach ($exception->getErrors() as $path => $message) {
                $result->addError($message, valuePath: explode('.', $path));
            }

            return $this->responseFactory->failValidation($result);
        }

        throw $exception;
    }
}

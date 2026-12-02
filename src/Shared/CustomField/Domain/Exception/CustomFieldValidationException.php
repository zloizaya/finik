<?php

declare(strict_types=1);

namespace App\Shared\CustomField\Domain\Exception;

use Yiisoft\ErrorHandler\Exception\UserException;

use function array_merge;

#[UserException]
final class CustomFieldValidationException extends \RuntimeException
{
    /**
     * @param array<string, string> $errors path => message
     */
    private function __construct(
        string $message,
        private readonly array $errors,
    ) {
        parent::__construct($message);
    }

    /**
     * @param array<string, string> $errors path => message
     */
    public static function withErrors(array $errors, string $message = 'Validation failed.'): self
    {
        return new self($message, $errors);
    }

    public static function forPath(string $path, string $message): self
    {
        return new self($message, [$path => $message]);
    }

    public static function forField(string $code, string $message): self
    {
        return self::forPath(self::fieldPath($code), $message);
    }

    public static function fieldPath(string $code): string
    {
        return 'customFields.' . $code;
    }

    /**
     * @return array<string, string>
     */
    public function getErrors(): array
    {
        return $this->errors;
    }

    public function merge(self $other): self
    {
        return new self($this->getMessage(), array_merge($this->errors, $other->errors));
    }
}

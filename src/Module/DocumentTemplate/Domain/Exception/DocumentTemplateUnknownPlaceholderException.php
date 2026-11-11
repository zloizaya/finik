<?php

declare(strict_types=1);

namespace App\Module\DocumentTemplate\Domain\Exception;

use RuntimeException;
use Yiisoft\ErrorHandler\Exception\UserException;

use function implode;

/**
 * В шаблоне есть плейсхолдеры, для которых не передано значение.
 *
 * Молчаливая подстановка пустой строки опасна: пользователь получил бы
 * документ с «дырами» вместо данных. API возвращает список ключей, чтобы
 * опечатку или неполный набор значений было видно сразу.
 */
#[UserException]
final class DocumentTemplateUnknownPlaceholderException extends RuntimeException
{
    /**
     * @param list<string> $keys
     */
    private function __construct(private readonly array $keys)
    {
        parent::__construct('Unknown template placeholders: ' . implode(', ', $keys));
    }

    /**
     * @param list<string> $keys
     */
    public static function forKeys(array $keys): self
    {
        return new self($keys);
    }

    /**
     * @return list<string>
     */
    public function getKeys(): array
    {
        return $this->keys;
    }
}

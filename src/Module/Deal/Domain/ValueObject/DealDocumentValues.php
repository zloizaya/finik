<?php

declare(strict_types=1);

namespace App\Module\Deal\Domain\ValueObject;

/**
 * Набор значений для подстановки в DOCX-шаблон.
 *
 * Скалярные ключи — плейсхолдеры вида `deal.title`, `counterparty.name`,
 * `responsible.name`; значения уже приведены к строковому виду. Служебный
 * ключ `items` содержит строки таблицы позиций для повторяющихся макросов.
 */
final readonly class DealDocumentValues
{
    /**
     * @param array<string, mixed> $values
     */
    public function __construct(private array $values = [])
    {
    }

    /** @return array<string, mixed> */
    public function toArray(): array
    {
        return $this->values;
    }
}

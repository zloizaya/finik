<?php

declare(strict_types=1);

namespace App\Module\Deal\Domain\ValueObject;

/**
 * Плоский набор значений для подстановки в DOCX-шаблон.
 *
 * Ключи — плейсхолдеры вида `deal.title`, `counterparty.name`,
 * `responsible.name`; значения уже приведены к строковому виду.
 */
final readonly class DealDocumentValues
{
    /**
     * @param array<string, string> $values
     */
    public function __construct(private array $values = [])
    {
    }

    /** @return array<string, string> */
    public function toArray(): array
    {
        return $this->values;
    }
}

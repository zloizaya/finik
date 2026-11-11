<?php

declare(strict_types=1);

namespace App\Module\Deal\Domain\ValueObject;

use JsonSerializable;

/**
 * Итог CSV-импорта сделок.
 *
 * Ошибки строк не прерывают импорт: строка попадает в `errors`, остальные
 * обрабатываются. `dryRun` возвращает тот же результат, но без записи.
 */
final readonly class DealImportResult implements JsonSerializable
{
    /**
     * @param list<string> $errors
     */
    public function __construct(
        public int $imported = 0,
        public int $skipped = 0,
        public array $errors = [],
    ) {}

    public function addImported(): self
    {
        return new self($this->imported + 1, $this->skipped, $this->errors);
    }

    public function addSkipped(): self
    {
        return new self($this->imported, $this->skipped + 1, $this->errors);
    }

    public function addError(string $error): self
    {
        return new self(
            $this->imported,
            $this->skipped,
            [...$this->errors, $error],
        );
    }

    /**
     * @return array{imported: int, skipped: int, errors: list<string>}
     */
    public function toArray(): array
    {
        return [
            'imported' => $this->imported,
            'skipped' => $this->skipped,
            'errors' => $this->errors,
        ];
    }

    public function jsonSerialize(): array
    {
        return $this->toArray();
    }
}

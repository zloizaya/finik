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
 *
 * This program is distributed in the hope that it will be useful,
 * but WITHOUT ANY WARRANTY; without even the implied warranty of
 * MERCHANTABILITY or FITNESS FOR A PARTICULAR PURPOSE. See the
 * GNU Affero General Public License for more details.
 *
 * You should have received a copy of the GNU Affero General Public License
 * along with this program. If not, see <https://www.gnu.org/licenses/>.
 */

namespace App\Module\Import\Domain\ValueObject;

/**
 * Ответ `POST /imports/preview`: что за файл, какие колонки, первые строки
 * и предложенный маппинг (пользователь правит его на шаге 2 мастера).
 */
final readonly class ImportPreview
{
    /**
     * @param list<string> $columns
     * @param list<list<string>> $sampleRows
     * @param array<string, int> $suggestedMapping
     */
    public function __construct(
        public int $sessionId,
        public string $fileName,
        public array $columns,
        public array $sampleRows,
        public array $suggestedMapping,
        public ?string $detectedEncoding,
        public ?string $detectedDelimiter,
        public int $rowCount,
    ) {
    }

    /** @return array<string, mixed> */
    public function toArray(): array
    {
        return [
            'sessionId' => $this->sessionId,
            'fileName' => $this->fileName,
            'columns' => $this->columns,
            'sampleRows' => $this->sampleRows,
            'suggestedMapping' => $this->suggestedMapping,
            'detectedEncoding' => $this->detectedEncoding,
            'detectedDelimiter' => $this->detectedDelimiter,
            'rowCount' => $this->rowCount,
        ];
    }
}

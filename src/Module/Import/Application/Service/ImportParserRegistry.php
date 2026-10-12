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

namespace App\Module\Import\Application\Service;

use App\Module\Import\Domain\Exception\ImportUnsupportedFileException;
use App\Module\Import\Domain\Service\ImportParserInterface;

use function count;
use function str_starts_with;

/**
 * Реестр парсеров файлов импорта.
 *
 * Variadic-конструктор не автовайнится контейнером — привязка собирается
 * вручную в `config/common/di/modules.php`. **Порядок важен**: специализированные
 * форматы (Клиент-Банк, банковская выписка) проверяются до универсальных
 * CSV/XLSX, иначе CsvParser (поддерживает любой текст) их перехватит.
 */
final readonly class ImportParserRegistry
{
    /** @var list<ImportParserInterface> */
    private array $parsers;

    public function __construct(ImportParserInterface ...$parsers)
    {
        if (count($parsers) === 0) {
            throw new \InvalidArgumentException('At least one import parser is required.');
        }

        $this->parsers = array_values($parsers);
    }

    /**
     * @throws ImportUnsupportedFileException ни один парсер не взял файл
     */
    public function resolve(string $contents, string $fileName): ImportParserInterface
    {
        foreach ($this->parsers as $parser) {
            if ($parser->supports($contents, $fileName)) {
                return $parser;
            }
        }

        throw ImportUnsupportedFileException::forReason(
            'Unsupported file type: expected CSV, XLSX workbook, 1C ClientBankExchange or bank statement.',
        );
    }

    /**
     * Расширение для имени файла в хранилище: zip-сигнатура → xlsx, иначе csv.
     */
    public function extensionFor(string $contents): string
    {
        return str_starts_with($contents, ImportParserInterface::ZIP_SIGNATURE) ? 'xlsx' : 'csv';
    }
}

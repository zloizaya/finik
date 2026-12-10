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

namespace App\Module\Imbox\Application\Service;

use App\Module\Imbox\Application\Dto\ImboxChatCsvRow;
use DateTimeImmutable;
use DateTimeZone;
use RuntimeException;

use function fclose;
use function feof;
use function fgetcsv;
use function fopen;
use function is_array;
use function is_resource;
use function mb_strtolower;
use function str_starts_with;
use function trim;

/**
 * Разбор CSV-выгрузки чатов amoCRM.
 *
 * Формат: UTF-8 (возможно с BOM), разделитель — запятая, одна строка — одно сообщение.
 */
final class ImboxChatCsvParser
{
    private const HEADER = [
        'Дата',
        'Направление',
        'Автор',
        'Роль',
        'Канал',
        'Сущность',
        'ID',
        'Название',
        'Контакт',
        'Телефон',
        'Ответственный',
        'Этап',
        'Текст',
        'Медиа',
        'Номер беседы',
        'Ссылка',
    ];

    /**
     * @return list<ImboxChatCsvRow>
     */
    public function parse(string $file): array
    {
        $handle = fopen($file, 'rb');
        if (!is_resource($handle)) {
            throw new RuntimeException('Не удалось открыть CSV-файл: ' . $file);
        }

        try {
            $header = fgetcsv($handle, 0, ',', '"', '');
            if (!is_array($header)) {
                throw new RuntimeException('CSV-файл пуст.');
            }

            $header[0] = $this->stripBom($header[0] ?? '');
            $indexes = $this->headerIndexes($header);

            $rows = [];
            $line = 1;
            while (!feof($handle)) {
                $values = fgetcsv($handle, 0, ',', '"', '');
                if (!is_array($values)) {
                    break;
                }
                ++$line;

                if ($this->isEmptyLine($values)) {
                    continue;
                }

                $rows[] = $this->row($values, $indexes, $line);
            }

            return $rows;
        } finally {
            fclose($handle);
        }
    }

    private function stripBom(string $value): string
    {
        return str_starts_with($value, "\xEF\xBB\xBF") ? substr($value, 3) : $value;
    }

    /**
     * @param list<string|null> $header
     *
     * @return array<string, int>
     */
    private function headerIndexes(array $header): array
    {
        $indexes = [];
        foreach ($header as $position => $name) {
            $name = trim((string) $name);
            if ($name !== '') {
                $indexes[$name] = $position;
            }
        }

        $missing = [];
        foreach (self::HEADER as $name) {
            if (!isset($indexes[$name])) {
                $missing[] = $name;
            }
        }

        if ($missing !== []) {
            throw new RuntimeException('В CSV нет обязательных колонок: ' . implode(', ', $missing));
        }

        return $indexes;
    }

    /**
     * @param list<string|null> $values
     */
    private function isEmptyLine(array $values): bool
    {
        foreach ($values as $value) {
            if (trim((string) $value) !== '') {
                return false;
            }
        }

        return true;
    }

    /**
     * @param list<string|null>         $values
     * @param array<string, int>        $indexes
     */
    private function row(array $values, array $indexes, int $line): ImboxChatCsvRow
    {
        $get = static function (string $name) use ($values, $indexes): string {
            $position = $indexes[$name];

            return trim($values[$position] ?? '');
        };

        $raw = [];
        foreach (self::HEADER as $name) {
            $raw[$name] = $get($name);
        }

        $talkId = $raw['Номер беседы'];
        if ($talkId === '') {
            throw new RuntimeException('Строка ' . $line . ': пустой номер беседы.');
        }

        $date = $this->parseDate($raw['Дата'], $line);
        $direction = mb_strtolower($raw['Направление']);
        if ($direction !== 'входящее' && $direction !== 'исходящее') {
            throw new RuntimeException('Строка ' . $line . ': неизвестное направление «' . $raw['Направление'] . '».');
        }

        $role = mb_strtolower($raw['Роль']);
        if ($role !== 'менеджер' && $role !== 'клиент') {
            throw new RuntimeException('Строка ' . $line . ': неизвестная роль «' . $raw['Роль'] . '».');
        }

        return new ImboxChatCsvRow(
            rowNumber: $line,
            date: $date,
            direction: $direction,
            author: $raw['Автор'],
            role: $role,
            channel: $raw['Канал'],
            amoDealId: $raw['ID'],
            dealTitle: $raw['Название'],
            contactName: $raw['Контакт'],
            phone: $raw['Телефон'],
            responsibleName: $raw['Ответственный'],
            stage: $raw['Этап'],
            text: $raw['Текст'],
            mediaUrl: $raw['Медиа'],
            talkId: $talkId,
            link: $raw['Ссылка'],
            raw: $raw,
        );
    }

    private function parseDate(string $value, int $line): DateTimeImmutable
    {
        $date = DateTimeImmutable::createFromFormat(
            'd.m.Y H:i:s',
            $value,
            new DateTimeZone('Europe/Moscow'),
        );

        if (!$date instanceof DateTimeImmutable) {
            throw new RuntimeException('Строка ' . $line . ': неверная дата «' . $value . '».');
        }

        return $date;
    }
}

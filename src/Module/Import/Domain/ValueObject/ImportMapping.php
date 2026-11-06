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

use App\Module\Import\Domain\Exception\ImportInvalidMappingException;

use function array_keys;
use function array_unique;
use function count;
use function implode;
use function in_array;
use function mb_strtolower;
use function sprintf;
use function trim;

/**
 * Маппинг полей Finik на колонки файла + значения по умолчанию.
 *
 * `fields` — поле => индекс колонки (0-based); отсутствующее поле = не импортировать.
 * `defaults` — `walletId` (обязателен: все строки уходят в один кошелёк) и
 * опциональный `categoryId` (дефолтная категория, применяется только если её тип
 * совпадает с типом строки).
 */
final readonly class ImportMapping
{
    /** Обязательные поля — без них импорт невозможен. */
    public const REQUIRED_FIELDS = ['date', 'type', 'amount'];

    /** Необязательные поля — колонку можно не сопоставлять. */
    public const OPTIONAL_FIELDS = [
        'currency',
        'counterpartyName',
        'counterpartyInn',
        'counterpartyOgrn',
        'category',
        'project',
        'description',
        'documentNumber',
    ];

    /** Все поля в порядке UI-маппера. */
    public const ALL_FIELDS = [
        'date',
        'type',
        'amount',
        'currency',
        'counterpartyName',
        'counterpartyInn',
        'counterpartyOgrn',
        'category',
        'project',
        'description',
        'documentNumber',
    ];

    /**
     * Порядок эвристики: `counterpartyInn` раньше `counterpartyName`,
     * иначе «ИНН контрагента» совпадёт по слову «контрагент» и пропадёт.
     */
    private const SUGGEST_ORDER = [
        'date',
        'type',
        'amount',
        'counterpartyInn',
        'counterpartyOgrn',
        'currency',
        'counterpartyName',
        'category',
        'project',
        'description',
        'documentNumber',
    ];

    /** Ключи поиска (подстрока после mb_strtolower заголовка колонки). */
    private const FIELD_KEYWORDS = [
        'date' => ['дата', 'date'],
        'type' => ['тип', 'type', 'направлен'],
        'amount' => ['сумм', 'amount'],
        'counterpartyInn' => ['инн', 'inn'],
        'counterpartyOgrn' => ['огрн', 'ogrn'],
        'currency' => ['валют', 'currency'],
        'counterpartyName' => ['контрагент', 'counterparty', 'поставщик', 'покупатель', 'партнер', 'плательщик', 'получатель'],
        'category' => ['категор', 'category', 'стать'],
        'project' => ['проект', 'project'],
        'description' => ['описан', 'description', 'назначен', 'коммент'],
        'documentNumber' => ['номер', 'number', '№'],
    ];

    /**
     * @param array<string, int> $fields поле => индекс колонки
     * @param array<string, mixed> $defaults walletId/categoryId
     */
    public function __construct(
        public array $fields,
        public array $defaults,
    ) {}

    public function indexFor(string $field): ?int
    {
        $index = $this->fields[$field] ?? null;

        return \is_int($index) ? $index : null;
    }

    public function walletId(): int
    {
        $value = $this->defaults['walletId'] ?? null;

        if (\is_int($value)) {
            return $value;
        }

        return \is_string($value) && $value !== '' && ctype_digit($value) ? (int) $value : 0;
    }

    public function categoryId(): ?int
    {
        $value = $this->defaults['categoryId'] ?? null;

        if ($value === null) {
            return null;
        }

        if (\is_int($value)) {
            return $value;
        }

        return \is_string($value) && $value !== '' && ctype_digit($value) ? (int) $value : null;
    }

    /**
     * Проверка маппинга против реального заголовка файла.
     *
     * @param list<string> $columns
     *
     * @throws ImportInvalidMappingException
     */
    public function assertValidFor(array $columns): void
    {
        $missing = [];

        foreach (self::REQUIRED_FIELDS as $field) {
            if ($this->indexFor($field) === null) {
                $missing[] = $field;
            }
        }

        if ($missing !== []) {
            throw ImportInvalidMappingException::forMessage(sprintf(
                'mapping must include required fields: %s.',
                implode(', ', $missing),
            ));
        }

        $columnCount = count($columns);

        foreach ($this->fields as $field => $index) {
            if ($index < 0 || $index >= $columnCount) {
                throw ImportInvalidMappingException::forMessage(sprintf(
                    'field "%s" maps to column %d, but the file has %d column(s).',
                    $field,
                    $index,
                    $columnCount,
                ));
            }
        }
    }

    /**
     * Эвристика предзаполнения маппинга по заголовкам колонок.
     * Первое подходящее поле «забирает» колонку; уже занятые пропускаются.
     *
     * @param list<string> $columns
     *
     * @return array<string, int> поле => индекс колонки (только совпавшие поля)
     */
    public static function suggest(array $columns): array
    {
        $normalized = [];

        foreach ($columns as $index => $column) {
            $normalized[$index] = mb_strtolower(trim($column));
        }

        $claimed = [];
        $mapping = [];

        foreach (self::SUGGEST_ORDER as $field) {
            foreach ($normalized as $index => $header) {
                if ($header === '' || isset($claimed[$index])) {
                    continue;
                }

                foreach (self::FIELD_KEYWORDS[$field] as $keyword) {
                    if (str_contains($header, $keyword)) {
                        $mapping[$field] = $index;
                        $claimed[$index] = true;
                        continue 3;
                    }
                }
            }
        }

        return $mapping;
    }

    /**
     * Список полей, которые UI-маппер считает «заданными» (для подсветки).
     *
     * @return list<string>
     */
    public function mappedFields(): array
    {
        $fields = array_keys($this->fields);

        /** @var list<string> $fields */
        return array_values(array_unique($fields));
    }

    /** Поля, которые должен прислать клиент (для документации/валидации UI). */
    public static function isKnownField(string $field): bool
    {
        return in_array($field, self::ALL_FIELDS, true);
    }
}

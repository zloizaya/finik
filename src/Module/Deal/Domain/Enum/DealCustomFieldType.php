<?php

declare(strict_types=1);

namespace App\Module\Deal\Domain\Enum;

use function array_map;
use function in_array;

/**
 * Тип пользовательского поля сделки.
 *
 * Денежные значения (`money`) хранятся в копейках целым числом, как и
 * системные суммы проекта.
 */
enum DealCustomFieldType: string
{
    case Text = 'text';
    case Textarea = 'textarea';
    case Integer = 'integer';
    case Money = 'money';
    case Number = 'number';
    case Boolean = 'boolean';
    case Date = 'date';
    case Datetime = 'datetime';
    case Select = 'select';
    case Multiselect = 'multiselect';
    case Reference = 'reference';

    /**
     * @return list<string>
     */
    public static function values(): array
    {
        return array_map(
            static fn(self $type): string => $type->value,
            self::cases(),
        );
    }

    public function isSelect(): bool
    {
        return $this === self::Select || $this === self::Multiselect;
    }

    public function usesOptions(): bool
    {
        return $this->isSelect() || $this === self::Reference;
    }

    public function isNumeric(): bool
    {
        return in_array($this, [self::Integer, self::Money, self::Number], true);
    }
}

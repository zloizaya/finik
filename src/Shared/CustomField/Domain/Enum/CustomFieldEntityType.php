<?php

declare(strict_types=1);

namespace App\Shared\CustomField\Domain\Enum;

use function array_map;

/**
 * Сущность, к которой относятся определения и значения пользовательских полей.
 */
enum CustomFieldEntityType: string
{
    case Deal = 'deal';
    case Contact = 'contact';
    case Counterparty = 'counterparty';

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

    /**
     * Человекочитаемая метка для сообщений об ошибках.
     */
    public function label(): string
    {
        return match ($this) {
            self::Deal => 'Deal custom field',
            self::Contact => 'Contact custom field',
            self::Counterparty => 'Counterparty custom field',
        };
    }

    /**
     * Сущность для аудита определений (историческое имя Deal сохранено).
     */
    public function definitionAuditType(): string
    {
        return $this->value . '_custom_field';
    }

    /**
     * Название записей сущности во множественном числе для сообщений.
     */
    public function recordsLabel(): string
    {
        return match ($this) {
            self::Deal => 'deals',
            self::Contact => 'contacts',
            self::Counterparty => 'counterparties',
        };
    }
}

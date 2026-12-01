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

namespace App\Module\CrmAutomation\Domain\Enum;

/**
 * Сущность, к которой применяется правило автоматизации.
 *
 * Хранится строкой в `crm_automation_rule.entity` и приводится к enum через
 * `from()` — так schema остаётся расширяемой без миграции enum-типа.
 */
enum CrmAutomationEntity: string
{
    case Deal = 'deal';
    case Invoice = 'invoice';
    case Contract = 'contract';
    case Counterparty = 'counterparty';
    case ScheduledPayment = 'scheduled_payment';

    /**
     * @return list<string>
     */
    public static function values(): array
    {
        return array_map(static fn(self $entity): string => $entity->value, self::cases());
    }

    public function label(): string
    {
        return match ($this) {
            self::Deal => 'Сделка',
            self::Invoice => 'Счёт на оплату',
            self::Contract => 'Договор',
            self::Counterparty => 'Контрагент',
            self::ScheduledPayment => 'Плановый платёж',
        };
    }
}

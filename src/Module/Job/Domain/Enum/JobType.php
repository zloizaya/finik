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

namespace App\Module\Job\Domain\Enum;

/**
 * Типы отложенных операций очереди. Значение попадает в колонку `jobs.type` и
 * определяет, какой обработчик (`JobHandlerInterface`) выполнит payload.
 */
enum JobType: string
{
    /** Синхронизация банковской выписки за период. */
    case BankStatementSync = 'bank:statement:sync';

    /** Создание транзакций по правилам повторов. */
    case RecurringRun = 'recurring:run';

    /** Доставка отложенных уведомлений. */
    case NotificationProcess = 'notification:process';

    /** Генерация PDF-документа и сохранение его вложением. */
    case PdfGenerate = 'pdf:generate';

    /** Импорт курсов валют ЦБ РФ. */
    case CurrencyImportCbr = 'currency:import-cbr';

    /** Помечение просроченных счетов. */
    case InvoiceOverdueDetection = 'invoice:overdue-detection';

    /** Исполнение правила автоматизации CRM (событие уже произошло). */
    case CrmAutomationRun = 'crm:automation:run';

    /**
     * @return list<string>
     */
    public static function values(): array
    {
        return array_map(static fn (self $type): string => $type->value, self::cases());
    }
}

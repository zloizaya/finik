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

namespace App\Module\Settings\Domain\Enum;

/**
 * Известные ключи настроек системы.
 *
 * Дефолтные значения — fallback в коде: запись в БД создаётся только при
 * явном переопределении через SettingsService (см. SettingsService).
 */
enum SettingKey: string
{
    case VatRate = 'vat.rate';
    case VatRetroRules = 'vat.retro_rules';
    case DefaultCurrency = 'currency.default';
    case CrmDefaultCurrency = 'crm.default_currency';
    case CrmAutoLoseOverdueDays = 'crm.auto_lose_overdue_days';
    case CrmManagersSeeOnlyOwnDeals = 'crm.managers_see_only_own_deals';
    case DocumentStampSignature = 'documents.stamp_signature';
    case ExportFormat = 'export.format';
    case BudgetWarningThreshold = 'budget.warning_threshold';
    case PurchaseApprovalThreshold = 'purchase.approval_threshold';
    case DividendSafeRatio = 'dividend.safe_ratio';
    case PaymentExecutionDefaultChannel = 'payment.execution.default_channel';
    case OneCWebhookUrl = '1c.webhook_url';
    case PayrollAmountDisplay = 'payroll.amount_display';
    case PayrollDefaultNdflPayer = 'payroll.default_ndfl_payer';
    case PayrollDefaultPayoutFrequency = 'payroll.default_payout_frequency';
    case PayrollDefaultPaymentDay = 'payroll.default_payment_day';
    case PayrollDefaultPaymentDay2 = 'payroll.default_payment_day_2';
    case PayrollDefaultPaymentWeekday = 'payroll.default_payment_weekday';

    public const DEFAULT_VAT_RATE = 22;
    public const DEFAULT_CURRENCY = 'RUB';
    public const DEFAULT_DOCUMENT_STAMP_SIGNATURE = '1';
    public const DEFAULT_EXPORT_FORMAT = 'csv';
    public const DEFAULT_BUDGET_WARNING_THRESHOLD = 30;

    /**
     * Порог суммы заявки на закупку (копейки), выше которого согласование
     * становится двухшаговым. Дефолт — 1 000 000 ₽: типовые заявки
     * сохраняют прежнее одношаговое поведение.
     */
    public const DEFAULT_PURCHASE_APPROVAL_THRESHOLD = 100_000_000;

    /** Через сколько дней после срока оплаты счёт считается просроченным для авто-провала. */
    public const DEFAULT_CRM_AUTO_LOSE_OVERDUE_DAYS = 7;

    /**
     * Менеджеры видят только сделки, где они ответственные. По умолчанию
     * выключено: менеджер видит все сделки. Admin видит все сделки всегда.
     */
    public const DEFAULT_CRM_MANAGERS_SEE_ONLY_OWN_DEALS = '0';

    /**
     * Безопасная доля выплаты дивидендов от свободного кэша (этап P4):
     * десятичная доля (0; 1], хранится строкой — в дашборде приводится к
     * пермиллям целочисленно (0.5 → 500), чтобы не считать деньги во float.
     */
    public const DEFAULT_DIVIDEND_SAFE_RATIO = '0.5';

    /**
     * Канал передачи платежей «на исполнение» по умолчанию (этап P3):
     * `file_1c` (файл «Клиент-Банк»), `bank_api` (Модульбанк, СберБизнес)
     * или `webhook`. Дефолт — `file_1c`: работает без настройки банковского API.
     */
    public const DEFAULT_PAYMENT_EXECUTION_CHANNEL = 'file_1c';

    /**
     * URL вебхука 1С:Бухгалтерии (этап P7): куда POST-ить push-описания
     * операций (POST /1c/push/{target}). Пустая строка = не настроен → 422.
     */
    public const DEFAULT_ONEC_WEBHOOK_URL = '';

    /** Допустимые каналы; сверяется с реестром в PaymentExecutionService. */
    public const PAYMENT_EXECUTION_CHANNELS = ['file_1c', 'bank_api', 'webhook'];

    /**
     * Правила ретро-разбора НДС (этап N5.4): приоритет источников правил,
     * явные правила по контрагенту/категории/описанию и кандидаты кратности суммы.
     * Хранится как JSON-строка (jsonb в БД), дефолт — fallback в коде.
     */
    public const DEFAULT_VAT_RETRO_RULES = '{"priority":["counterparty","category","description","amount"],'
        . '"counterpartyRules":[],"categoryRules":[],"descriptionRules":[],"amountRates":[20,18,10,22,5]}';

    public const TYPE_INT = 'int';
    public const TYPE_STRING = 'string';
    public const TYPE_JSON = 'json';

    public const EXPORT_FORMATS = ['csv', 'json'];
    public const PAYROLL_AMOUNT_DISPLAY_MODES = ['gross', 'net'];
    public const PAYROLL_NDFL_PAYERS = ['company', 'employee'];
    public const PAYROLL_PAYOUT_FREQUENCIES = ['monthly', 'twice_monthly', 'weekly'];
    public const DEFAULT_PAYROLL_AMOUNT_DISPLAY = 'gross';
    public const DEFAULT_PAYROLL_NDFL_PAYER = 'company';
    public const DEFAULT_PAYROLL_PAYOUT_FREQUENCY = 'monthly';
    public const DEFAULT_PAYROLL_PAYMENT_DAY = 10;
    public const DEFAULT_PAYROLL_PAYMENT_DAY2 = 25;
    public const DEFAULT_PAYROLL_PAYMENT_WEEKDAY = 5;

    public function label(): string
    {
        return match ($this) {
            self::VatRate => 'Ставка НДС',
            self::VatRetroRules => 'Правила ретро-разбора НДС',
            self::DefaultCurrency => 'Валюта по умолчанию',
            self::CrmDefaultCurrency => 'Валюта CRM по умолчанию',
            self::CrmAutoLoseOverdueDays => 'Дней просрочки для авто-провала сделки',
            self::CrmManagersSeeOnlyOwnDeals => 'Менеджеры видят только свои сделки',
            self::DocumentStampSignature => 'Печать и подпись в документах',
            self::ExportFormat => 'Формат экспорта',
            self::BudgetWarningThreshold => 'Порог предупреждения бюджета',
            self::PurchaseApprovalThreshold => 'Порог двухшагового согласования закупки',
            self::DividendSafeRatio => 'Безопасная доля дивидендов',
            self::PaymentExecutionDefaultChannel => 'Канал передачи платежей по умолчанию',
            self::OneCWebhookUrl => 'URL вебхука 1С',
            self::PayrollAmountDisplay => 'Суммы в начислениях ФОТ',
            self::PayrollDefaultNdflPayer => 'Плательщик НДФЛ по умолчанию',
            self::PayrollDefaultPayoutFrequency => 'Периодичность выплат по умолчанию',
            self::PayrollDefaultPaymentDay => 'День выплаты по умолчанию',
            self::PayrollDefaultPaymentDay2 => 'Второй день выплаты по умолчанию',
            self::PayrollDefaultPaymentWeekday => 'День недели выплаты по умолчанию',
        };
    }

    public function type(): string
    {
        return match ($this) {
            self::VatRate, self::BudgetWarningThreshold, self::CrmAutoLoseOverdueDays => self::TYPE_INT,
            self::PurchaseApprovalThreshold, self::PayrollDefaultPaymentDay, self::PayrollDefaultPaymentDay2, self::PayrollDefaultPaymentWeekday => self::TYPE_INT,
            self::VatRetroRules => self::TYPE_JSON,
            self::DefaultCurrency, self::CrmDefaultCurrency, self::CrmManagersSeeOnlyOwnDeals, self::DocumentStampSignature, self::ExportFormat, self::DividendSafeRatio, self::PaymentExecutionDefaultChannel, self::OneCWebhookUrl, self::PayrollAmountDisplay, self::PayrollDefaultNdflPayer, self::PayrollDefaultPayoutFrequency => self::TYPE_STRING,
        };
    }

    public function isInt(): bool
    {
        return $this->type() === self::TYPE_INT;
    }

    /**
     * Значение по умолчанию для ключа.
     */
    public function default(): int|string
    {
        return match ($this) {
            self::VatRate => self::DEFAULT_VAT_RATE,
            self::VatRetroRules => self::DEFAULT_VAT_RETRO_RULES,
            self::DefaultCurrency => self::DEFAULT_CURRENCY,
            self::CrmDefaultCurrency => '',
            self::CrmAutoLoseOverdueDays => self::DEFAULT_CRM_AUTO_LOSE_OVERDUE_DAYS,
            self::CrmManagersSeeOnlyOwnDeals => self::DEFAULT_CRM_MANAGERS_SEE_ONLY_OWN_DEALS,
            self::DocumentStampSignature => self::DEFAULT_DOCUMENT_STAMP_SIGNATURE,
            self::ExportFormat => self::DEFAULT_EXPORT_FORMAT,
            self::BudgetWarningThreshold => self::DEFAULT_BUDGET_WARNING_THRESHOLD,
            self::PurchaseApprovalThreshold => self::DEFAULT_PURCHASE_APPROVAL_THRESHOLD,
            self::DividendSafeRatio => self::DEFAULT_DIVIDEND_SAFE_RATIO,
            self::PaymentExecutionDefaultChannel => self::DEFAULT_PAYMENT_EXECUTION_CHANNEL,
            self::OneCWebhookUrl => self::DEFAULT_ONEC_WEBHOOK_URL,
            self::PayrollAmountDisplay => self::DEFAULT_PAYROLL_AMOUNT_DISPLAY,
            self::PayrollDefaultNdflPayer => self::DEFAULT_PAYROLL_NDFL_PAYER,
            self::PayrollDefaultPayoutFrequency => self::DEFAULT_PAYROLL_PAYOUT_FREQUENCY,
            self::PayrollDefaultPaymentDay => self::DEFAULT_PAYROLL_PAYMENT_DAY,
            self::PayrollDefaultPaymentDay2 => self::DEFAULT_PAYROLL_PAYMENT_DAY2,
            self::PayrollDefaultPaymentWeekday => self::DEFAULT_PAYROLL_PAYMENT_WEEKDAY,
        };
    }
}

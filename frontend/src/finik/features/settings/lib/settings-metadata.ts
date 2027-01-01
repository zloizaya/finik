/*
 * Finik — система управленческого финансового учёта
 * Copyright (C) 2026 zloizaya (Sergey Demin) <imperka24@yandex.ru>
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

import type { CurrencyCode } from '../../../entities/currency';
import type { Setting } from '../../../entities/setting';
import {
  asKopecks,
  formatKopecks,
  minorUnitsToInput,
  parseRublesInput,
} from '../../../shared/lib/money';

export type SettingControl =
  | 'text'
  | 'url'
  | 'json'
  | 'integer'
  | 'percent'
  | 'ratioPercent'
  | 'money'
  | 'select'
  | 'currency'
  | 'boolean';

export interface SettingOption {
  value: string;
  label: string;
}

export interface SettingMetadata {
  key: string;
  label: string;
  description: string;
  control: SettingControl;
  options?: SettingOption[];
  min?: number;
  max?: number;
  allowEmpty?: boolean;
  emptyLabel?: string;
  placeholder?: string;
  valueLabel?: string;
  suffix?: string;
  booleanLabel?: string;
}

export type SettingDraft =
  | { control: 'text' | 'url' | 'json'; value: string }
  | { control: 'integer' | 'percent' | 'ratioPercent'; value: number | null }
  | { control: 'money'; value: string }
  | { control: 'select' | 'currency'; value: string }
  | { control: 'boolean'; value: boolean };

const CURRENCY_HINT = 'Выберите валюту из справочника активных валют.';

const SETTINGS_METADATA: Record<string, SettingMetadata> = {
  'vat.rate': {
    key: 'vat.rate',
    label: 'Ставка НДС',
    description:
      'Базовая ставка НДС в процентах (0–100). 0% допустим для операций, не облагаемых НДС, и экспортных операций.',
    control: 'percent',
    min: 0,
    max: 100,
    valueLabel: 'Ставка НДС',
    suffix: '%',
  },
  'vat.retro_rules': {
    key: 'vat.retro_rules',
    label: 'Правила определения ставки НДС',
    description:
      'Дополнительные правила для автоматического определения ставки НДС в ретро-операциях: порядок источников, правила по контрагентам, категориям и описаниям, а также список ставок. Обычно менять это поле не требуется — оно для опытных пользователей.',
    control: 'json',
    valueLabel: 'Правила в формате JSON',
    placeholder: '{\n  "priority": ["counterparty", "category", "description", "amount"]\n}',
  },
  'currency.default': {
    key: 'currency.default',
    label: 'Валюта по умолчанию',
    description: `Валюта, которая подставляется в новые документы и операции, если не выбрана другая. ${CURRENCY_HINT}`,
    control: 'currency',
    valueLabel: 'Валюта',
  },
  'crm.default_currency': {
    key: 'crm.default_currency',
    label: 'Валюта сделок CRM по умолчанию',
    description: `Валюта новых сделок в CRM. Можно не выбирать — тогда используется валюта системы. ${CURRENCY_HINT}`,
    control: 'currency',
    allowEmpty: true,
    emptyLabel: 'Не выбрана',
    valueLabel: 'Валюта CRM',
  },
  'crm.auto_lose_overdue_days': {
    key: 'crm.auto_lose_overdue_days',
    label: 'Автопровал сделки при просрочке',
    description:
      'Количество дней просрочки, после которого сделка автоматически получает статус «Провалена».',
    control: 'integer',
    min: 1,
    max: 3650,
    valueLabel: 'Дней просрочки',
    suffix: 'дн.',
  },
  'crm.managers_see_only_own_deals': {
    key: 'crm.managers_see_only_own_deals',
    label: 'Ограничивать менеджеров своими сделками',
    description:
      'Если включено, менеджеры видят только свои сделки. Если выключено — все сделки CRM доступны менеджерам.',
    control: 'boolean',
    booleanLabel: 'Менеджеры видят только свои сделки',
  },
  'documents.stamp_signature': {
    key: 'documents.stamp_signature',
    label: 'Печать и подпись в документах',
    description:
      'Если включено, в счета, акты и другие документы добавляются печать и подпись. Если выключено — документы формируются без печати и подписи.',
    control: 'boolean',
    booleanLabel: 'Добавлять печать и подпись в документы',
  },
  'export.format': {
    key: 'export.format',
    label: 'Формат файла экспорта',
    description: 'В каком формате выгружать данные для бухгалтерии и 1С.',
    control: 'select',
    options: [
      { value: 'csv', label: 'CSV (открывается в Excel и 1С)' },
      { value: 'json', label: 'JSON (для интеграций)' },
    ],
    valueLabel: 'Формат',
  },
  'budget.warning_threshold': {
    key: 'budget.warning_threshold',
    label: 'Порог предупреждения бюджета',
    description:
      'Доля исполнения бюджета в процентах, при достижении которой показывается предупреждение о перерасходе или приближении к лимиту.',
    control: 'percent',
    min: 1,
    max: 100,
    valueLabel: 'Порог предупреждения',
    suffix: '%',
  },
  'purchase.approval_threshold': {
    key: 'purchase.approval_threshold',
    label: 'Порог согласования закупки',
    description:
      'Сумма закупки, начиная с которой требуется дополнительное согласование. Укажите сумму в рублях.',
    control: 'money',
    valueLabel: 'Сумма закупки',
  },
  'dividend.safe_ratio': {
    key: 'dividend.safe_ratio',
    label: 'Безопасная доля дивидендов',
    description:
      'Максимальная доля чистой прибыли, которую безопасно направлять на дивиденды. Укажите процент от 0,01 до 100.',
    control: 'ratioPercent',
    min: 0.01,
    max: 100,
    valueLabel: 'Доля чистой прибыли',
    suffix: '%',
  },
  'payment.execution.default_channel': {
    key: 'payment.execution.default_channel',
    label: 'Канал передачи платежей по умолчанию',
    description: 'Способ, которым платёжные поручения по умолчанию передаются в банк или 1С.',
    control: 'select',
    options: [
      { value: 'file_1c', label: 'Файл для 1С' },
      { value: 'bank_api', label: 'API банка' },
      { value: 'webhook', label: 'Webhook (HTTP-уведомления)' },
    ],
    valueLabel: 'Канал передачи',
  },
  '1c.webhook_url': {
    key: '1c.webhook_url',
    label: 'URL вебхука для 1С',
    description:
      'Адрес, на который отправляются события для интеграции с 1С. Оставьте поле пустым, чтобы отключить отправку.',
    control: 'url',
    allowEmpty: true,
    emptyLabel: 'Не настроен',
    placeholder: 'https://example.ru/webhook',
    valueLabel: 'Адрес вебхука',
  },
  'payroll.amount_display': {
    key: 'payroll.amount_display',
    label: 'Суммы в начислениях ФОТ',
    description:
      'Что показывать в колонке «К выплате» на странице «Зарплата → Начисления», в отчёте по ФОТ, деталях начисления, разделе «Задолженности» и истории сотрудника. Колонка «Начислено» всегда показывает сумму до удержания НДФЛ.',
    control: 'select',
    options: [
      { value: 'gross', label: 'До удержания НДФЛ (gross)' },
      { value: 'net', label: 'На руки после НДФЛ и удержаний (net)' },
    ],
    valueLabel: 'Отображать суммы',
  },
  'payroll.default_ndfl_payer': {
    key: 'payroll.default_ndfl_payer',
    label: 'Плательщик НДФЛ по умолчанию',
    description:
      'Применяется при создании нового сотрудника. При изменении настройки обновляется плательщик НДФЛ у существующих сотрудников и пересчитываются рассчитанные (не выплаченные) начисления. Если НДФЛ удерживает компания, она рассчитывает и перечисляет налог и включает доход в отчётность 6-НДФЛ/2-НДФЛ. Если сотрудник платит НДФЛ самостоятельно, компания налог не удерживает, выплачивает сумму полностью и не включает доход в отчётность; страховые взносы при этом начисляются как обычно.',
    control: 'select',
    options: [
      { value: 'company', label: 'Компания удерживает НДФЛ (налоговый агент)' },
      { value: 'employee', label: 'Сотрудник платит НДФЛ самостоятельно' },
    ],
    valueLabel: 'Кто платит НДФЛ',
  },
  'payroll.default_payout_frequency': {
    key: 'payroll.default_payout_frequency',
    label: 'Периодичность выплат по умолчанию',
    description:
      'Как часто по умолчанию выплачивать зарплату новым сотрудникам: раз в месяц, два раза в месяц или раз в неделю. Фактические выплаты можно дробить на части.',
    control: 'select',
    options: [
      { value: 'monthly', label: 'Раз в месяц' },
      { value: 'twice_monthly', label: 'Два раза в месяц' },
      { value: 'weekly', label: 'Раз в неделю' },
    ],
    valueLabel: 'Периодичность',
  },
  'payroll.default_payment_day': {
    key: 'payroll.default_payment_day',
    label: 'День выплаты по умолчанию',
    description:
      'День месяца для ежемесячной выплаты или первой выплаты при выплатах два раза в месяц. Укажите число от 1 до 31.',
    control: 'integer',
    min: 1,
    max: 31,
    valueLabel: 'День месяца',
  },
  'payroll.default_payment_day_2': {
    key: 'payroll.default_payment_day_2',
    label: 'Второй день выплаты по умолчанию',
    description:
      'Используется, если зарплата выплачивается два раза в месяц. Укажите число от 1 до 31, отличное от первого дня.',
    control: 'integer',
    min: 1,
    max: 31,
    valueLabel: 'Второй день месяца',
  },
  'payroll.default_payment_weekday': {
    key: 'payroll.default_payment_weekday',
    label: 'День недели выплаты по умолчанию',
    description: 'Используется при еженедельных выплатах зарплаты.',
    control: 'select',
    options: [
      { value: '1', label: 'Понедельник' },
      { value: '2', label: 'Вторник' },
      { value: '3', label: 'Среда' },
      { value: '4', label: 'Четверг' },
      { value: '5', label: 'Пятница' },
      { value: '6', label: 'Суббота' },
      { value: '7', label: 'Воскресенье' },
    ],
    valueLabel: 'День недели',
  },
};

export function getSettingMetadata(key: string): SettingMetadata | undefined {
  return SETTINGS_METADATA[key];
}

export function resolveSettingMetadata(
  setting: Pick<Setting, 'key' | 'label' | 'type'>,
): SettingMetadata {
  const known = getSettingMetadata(setting.key);
  if (known) return known;

  return {
    key: setting.key,
    label: setting.label || setting.key,
    description: '',
    control: setting.type === 'int' ? 'integer' : setting.type === 'json' ? 'json' : 'text',
    min: setting.type === 'int' ? 1 : undefined,
    valueLabel: 'Значение',
  };
}

function isTrueValue(value: unknown): boolean {
  if (typeof value === 'boolean') return value;
  if (typeof value === 'number') return value !== 0;
  const normalized = String(value ?? '').trim().toLowerCase();
  return normalized === '1' || normalized === 'true' || normalized === 'on' || normalized === 'yes';
}

function formatNumber(value: number, maximumFractionDigits = 0): string {
  return value.toLocaleString('ru-RU', {
    maximumFractionDigits,
  });
}

function formatVatRules(value: unknown): string {
  const labels: Record<string, string> = {
    counterparty: 'контрагент',
    category: 'категория',
    description: 'описание',
    amount: 'сумма',
  };
  try {
    const parsed: unknown =
      typeof value === 'string' ? JSON.parse(value) : value && typeof value === 'object' ? value : null;
    if (parsed && typeof parsed === 'object' && !Array.isArray(parsed)) {
      const record = parsed as Record<string, unknown>;
      const priority = Array.isArray(record.priority)
        ? record.priority.map((item) => labels[String(item)] ?? String(item)).join(' → ')
        : '';
      const rulesCount = ['counterpartyRules', 'categoryRules', 'descriptionRules'].reduce<number>(
        (sum, key) => sum + (Array.isArray(record[key]) ? (record[key] as unknown[]).length : 0),
        0,
      );
      if (priority) {
        return `Порядок определения: ${priority}${rulesCount > 0 ? `; дополнительных правил: ${rulesCount}` : ''}`;
      }
      return 'Правила определения ставки заданы';
    }
  } catch {
    return String(value ?? '');
  }
  return String(value ?? '');
}

export function formatSettingValue(
  setting: Setting,
  currencies?: CurrencyCode[],
): string {
  const meta = resolveSettingMetadata(setting);
  const raw = setting.value;

  switch (meta.control) {
    case 'money': {
      const amount = Number(raw);
      if (!Number.isFinite(amount)) return String(raw ?? '');
      return formatKopecks(asKopecks(Math.round(amount)), 'RUB');
    }
    case 'ratioPercent': {
      const ratio = Number(raw);
      if (!Number.isFinite(ratio)) return String(raw ?? '');
      return `${formatNumber(ratio * 100, 2)}%`;
    }
    case 'percent':
    case 'integer': {
      const number = Number(raw);
      if (!Number.isFinite(number)) return String(raw ?? '');
      const formatted = formatNumber(number, 2);
      if (meta.suffix === '%') return `${formatted}%`;
      return meta.suffix ? `${formatted} ${meta.suffix}` : formatted;
    }
    case 'boolean':
      return isTrueValue(raw) ? 'Включено' : 'Выключено';
    case 'select': {
      const value = String(raw ?? '');
      return meta.options?.find((option) => option.value === value)?.label ?? value;
    }
    case 'currency': {
      const code = String(raw ?? '').trim();
      if (!code) return meta.emptyLabel ?? 'Не выбрана';
      const currency = currencies?.find((item) => item.code === code);
      return currency?.name ? `${code} — ${currency.name}` : code;
    }
    case 'url': {
      const url = String(raw ?? '').trim();
      return url || meta.emptyLabel || 'Не настроен';
    }
    case 'json':
      return formatVatRules(raw);
    default:
      return String(raw ?? '');
  }
}

export function makeInitialDraft(setting: Setting): SettingDraft {
  const meta = resolveSettingMetadata(setting);
  const raw = setting.value;

  switch (meta.control) {
    case 'money': {
      const amount = Number(raw);
      return {
        control: 'money',
        value: Number.isFinite(amount)
          ? minorUnitsToInput(asKopecks(Math.round(amount)), 2)
          : '',
      };
    }
    case 'ratioPercent': {
      const ratio = Number(raw);
      return {
        control: 'ratioPercent',
        value: Number.isFinite(ratio) ? Math.round(ratio * 100 * 10000) / 10000 : null,
      };
    }
    case 'integer':
    case 'percent': {
      const number = Number(raw);
      return {
        control: meta.control,
        value: Number.isFinite(number) ? number : null,
      };
    }
    case 'boolean':
      return { control: 'boolean', value: isTrueValue(raw) };
    case 'json': {
      try {
        const parsed: unknown = typeof raw === 'string' ? JSON.parse(raw) : raw;
        return { control: 'json', value: JSON.stringify(parsed, null, 2) };
      } catch {
        return { control: 'json', value: String(raw ?? '') };
      }
    }
    case 'select':
    case 'currency': {
      const value =
        raw === undefined || raw === null ? (meta.options?.[0]?.value ?? '') : String(raw);
      return { control: meta.control, value };
    }
    case 'url':
      return { control: 'url', value: String(raw ?? '') };
    default:
      return { control: 'text', value: String(raw ?? '') };
  }
}

export function validateSettingDraft(meta: SettingMetadata, draft: SettingDraft): string | null {
  switch (draft.control) {
    case 'integer':
    case 'percent': {
      if (draft.value === null || !Number.isFinite(draft.value)) return 'Введите целое число';
      if (!Number.isInteger(draft.value)) return 'Значение должно быть целым числом';
      const min = meta.min ?? 1;
      if (min === 0 && draft.value < 0) {
        return 'Значение не может быть отрицательным';
      }
      if (draft.value < min) {
        return min === 1 ? 'Значение должно быть больше нуля' : `Минимальное значение — ${min}`;
      }
      if (meta.max !== undefined && draft.value > meta.max) {
        return `Максимальное значение — ${meta.max}`;
      }
      return null;
    }
    case 'ratioPercent': {
      if (draft.value === null || !Number.isFinite(draft.value)) return 'Введите значение';
      const min = meta.min ?? 0.01;
      const max = meta.max ?? 100;
      if (draft.value < min || draft.value > max) {
        return `Укажите значение от ${formatNumber(min, 2)} до ${formatNumber(max, 2)}`;
      }
      return null;
    }
    case 'money': {
      if (draft.value.trim() === '') return 'Укажите сумму';
      const parsed = parseRublesInput(draft.value);
      if (parsed === null) return 'Введите сумму в рублях, например 1 000 000';
      if (parsed <= 0) return 'Сумма должна быть больше нуля';
      return null;
    }
    case 'select': {
      if (draft.value === '') return 'Выберите значение из списка';
      return null;
    }
    case 'currency': {
      const code = draft.value.trim();
      if (code === '') return meta.allowEmpty ? null : 'Выберите валюту';
      if (!/^[A-Z]{3}$/.test(code)) {
        return 'Код валюты должен состоять из трёх заглавных латинских букв, например RUB';
      }
      return null;
    }
    case 'boolean':
      return null;
    case 'json': {
      const value = draft.value.trim();
      if (value === '') return 'Введите JSON-объект';
      try {
        const parsed: unknown = JSON.parse(value);
        if (!parsed || typeof parsed !== 'object' || Array.isArray(parsed)) {
          return 'Значение должно быть JSON-объектом';
        }
      } catch {
        return 'Введите корректный JSON-объект';
      }
      return null;
    }
    case 'url': {
      const value = draft.value.trim();
      if (value === '') return meta.allowEmpty ? null : 'Введите адрес';
      if (!/^https?:\/\/\S+$/i.test(value)) {
        return 'Введите корректный URL, начинающийся с http:// или https://';
      }
      return null;
    }
    default: {
      if (!meta.allowEmpty && draft.value.trim() === '') return 'Введите значение';
      return null;
    }
  }
}

export function serializeSettingDraft(meta: SettingMetadata, draft: SettingDraft): number | string {
  switch (draft.control) {
    case 'integer':
    case 'percent':
      return draft.value ?? 0;
    case 'ratioPercent':
      return Number(((draft.value ?? 0) / 100).toFixed(6)).toString();
    case 'money': {
      const parsed = parseRublesInput(draft.value);
      if (parsed === null) throw new Error('Некорректная сумма');
      return parsed;
    }
    case 'boolean':
      return draft.value ? '1' : '0';
    case 'currency':
      return draft.value.trim().toUpperCase();
    case 'json': {
      const parsed: unknown = JSON.parse(draft.value);
      return JSON.stringify(parsed);
    }
    case 'select':
    case 'url':
    case 'text':
      return draft.value.trim();
  }
  throw new Error('Неизвестный тип настройки');
}

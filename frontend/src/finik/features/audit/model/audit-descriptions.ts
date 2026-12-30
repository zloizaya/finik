/*
 * Finik — система управленческого финансового учёта
 * Copyright (C) 2026 zloizaya (Sergey Demin) <imperka24@yandex.ru>
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

import { auditActionLabel, type AuditAction, type AuditChange, type AuditLog } from '../../../entities/audit';
import { formatDateRu, formatDateTimeRu } from '../../../shared/lib/date';

/**
 * Человекочитаемые описания журнала аудита: сущности, поля и значения.
 *
 * Модуль расширяемый: чтобы поддержать новый тип сущности или поле, достаточно
 * добавить запись в `ENTITY_DESCRIPTORS` / `FIELD_LABELS`. Неизвестные значения
 * не ломают экран — для них работает нейтральный fallback.
 */

export type AuditEntityGender = 'm' | 'f' | 'n';

export type AuditEntityGroupKey =
  | 'finance'
  | 'sales'
  | 'staff'
  | 'absences'
  | 'tasks'
  | 'procurement'
  | 'documents'
  | 'rbac'
  | 'settings'
  | 'other';

export interface AuditEntityGroup {
  key: AuditEntityGroupKey;
  label: string;
}

export const AUDIT_ENTITY_GROUPS: readonly AuditEntityGroup[] = [
  { key: 'finance', label: 'Счета и финансы' },
  { key: 'sales', label: 'Продажи и CRM' },
  { key: 'staff', label: 'Сотрудники' },
  { key: 'absences', label: 'Отсутствия' },
  { key: 'tasks', label: 'Задачи' },
  { key: 'procurement', label: 'Закупки и склад' },
  { key: 'documents', label: 'Документы и справочники' },
  { key: 'rbac', label: 'Роли и права' },
  { key: 'settings', label: 'Настройки' },
  { key: 'other', label: 'Прочее' },
];

export interface AuditEntityDescriptor {
  label: string;
  group: AuditEntityGroupKey;
  gender: AuditEntityGender;
}

export const ENTITY_DESCRIPTORS: Record<string, AuditEntityDescriptor> = {
  // Финансы
  wallet: { label: 'Счёт', group: 'finance', gender: 'm' },
  transaction: { label: 'Операция', group: 'finance', gender: 'f' },
  category: { label: 'Категория', group: 'finance', gender: 'f' },
  budget: { label: 'Бюджет', group: 'finance', gender: 'm' },
  fund: { label: 'Фонд', group: 'finance', gender: 'm' },
  fund_allocation: { label: 'Распределение фонда', group: 'finance', gender: 'n' },
  accounting_account: { label: 'Счёт учёта', group: 'finance', gender: 'm' },
  accounting_entry: { label: 'Проводка', group: 'finance', gender: 'f' },
  accounting_period: { label: 'Учётный период', group: 'finance', gender: 'm' },
  accounting_rule: { label: 'Правило учёта', group: 'finance', gender: 'n' },
  tax_obligation: { label: 'Налоговое обязательство', group: 'finance', gender: 'n' },
  fixed_asset: { label: 'Основное средство', group: 'finance', gender: 'n' },

  // Продажи и CRM
  deal: { label: 'Сделка', group: 'sales', gender: 'f' },
  deal_pipeline: { label: 'Воронка', group: 'sales', gender: 'f' },
  deal_stage: { label: 'Стадия сделки', group: 'sales', gender: 'f' },
  deal_tag: { label: 'Тег сделки', group: 'sales', gender: 'm' },
  deal_type: { label: 'Тип сделки', group: 'sales', gender: 'm' },
  counterparty: { label: 'Контрагент', group: 'sales', gender: 'm' },
  contact: { label: 'Контакт', group: 'sales', gender: 'm' },
  contact_comment: { label: 'Комментарий контакта', group: 'sales', gender: 'm' },
  contract: { label: 'Договор', group: 'sales', gender: 'm' },
  invoice: { label: 'Счёт на оплату', group: 'sales', gender: 'm' },
  vat_invoice: { label: 'Счёт-фактура', group: 'sales', gender: 'm' },
  project: { label: 'Проект', group: 'sales', gender: 'm' },
  payment_request: { label: 'Заявка на оплату', group: 'sales', gender: 'f' },

  // Сотрудники и отсутствия
  employee: { label: 'Сотрудник', group: 'staff', gender: 'm' },
  production_calendar: { label: 'Производственный календарь', group: 'staff', gender: 'm' },
  user: { label: 'Пользователь', group: 'staff', gender: 'm' },
  payroll_payment: { label: 'Выплата зарплаты', group: 'staff', gender: 'f' },
  department: { label: 'Подразделение', group: 'staff', gender: 'n' },
  absence: { label: 'Отсутствие', group: 'absences', gender: 'n' },
  absence_type: { label: 'Тип отсутствия', group: 'absences', gender: 'm' },

  // Задачи
  task: { label: 'Задача', group: 'tasks', gender: 'f' },
  task_type: { label: 'Тип задачи', group: 'tasks', gender: 'm' },

  // Закупки
  purchase_batch: { label: 'Партия закупки', group: 'procurement', gender: 'f' },

  // Документы и справочники
  document: { label: 'Документ', group: 'documents', gender: 'm' },
  attachment: { label: 'Вложение', group: 'documents', gender: 'n' },
  import: { label: 'Импорт', group: 'documents', gender: 'm' },
  legal_entity: { label: 'Юрлицо', group: 'documents', gender: 'n' },

  // Права и настройки
  rbac_role: { label: 'Роль', group: 'rbac', gender: 'f' },
  setting: { label: 'Настройка', group: 'settings', gender: 'f' },
  custom_field: { label: 'Пользовательское поле', group: 'settings', gender: 'n' },
  deal_custom_field: { label: 'Поле сделки', group: 'settings', gender: 'n' },
  contact_custom_field: { label: 'Поле контакта', group: 'settings', gender: 'n' },
  counterparty_custom_field: { label: 'Поле контрагента', group: 'settings', gender: 'n' },
};

/** Подписи полей в диффе. Ключи — технические имена из `AuditLog.changes`. */
export const FIELD_LABELS: Record<string, string> = {
  // Общие
  id: 'ID',
  name: 'Название',
  title: 'Заголовок',
  description: 'Описание',
  code: 'Код',
  color: 'Цвет',
  sortOrder: 'Порядок',
  isActive: 'Активность',
  isDefault: 'По умолчанию',
  comment: 'Комментарий',
  notes: 'Заметки',
  event: 'Событие',
  action: 'Действие',
  reason: 'Причина',
  status: 'Статус',
  type: 'Тип',
  kind: 'Вид',
  group: 'Группа',
  createdAt: 'Дата создания',
  updatedAt: 'Дата изменения',
  archivedAt: 'Дата архивации',

  // Деньги
  amount: 'Сумма',
  currency: 'Валюта',
  limit: 'Лимит',
  planAmount: 'Плановая сумма',
  budgetAmount: 'Сумма бюджета',
  creditLimit: 'Кредитный лимит',
  vatRate: 'Ставка НДС',
  vatIncluded: 'НДС включён',
  vatAmount: 'Сумма НДС',
  taxRate: 'Налоговая ставка',
  taxRegime: 'Налоговый режим',
  periodStart: 'Начало периода',
  periodEnd: 'Конец периода',
  thresholdPercent: 'Порог, %',
  date: 'Дата',
  paidAmount: 'Сумма оплаты',
  grossAmount: 'Сумма с НДС',
  netAmount: 'Сумма без НДС',

  // Связи
  user: 'Пользователь',
  userId: 'Пользователь',
  employeeId: 'Сотрудник',
  employeeName: 'Сотрудник',
  fields: 'Поля',
  permissions: 'Права',
  walletId: 'Счёт',
  walletIds: 'Счета',
  budgetIds: 'Бюджеты',
  categoryId: 'Категория',
  parentId: 'Родительская категория',
  counterpartyId: 'Контрагент',
  contractId: 'Договор',
  contactId: 'Контакт',
  dealId: 'Сделка',
  projectId: 'Проект',
  legalEntityId: 'Юрлицо',
  responsibleId: 'Ответственный',
  responsibleUserId: 'Ответственный',
  customerId: 'Клиент',
  pipelineId: 'Воронка',
  stageId: 'Стадия',
  typeId: 'Тип',
  invoiceId: 'Счёт',
  tags: 'Теги',
  customFields: 'Пользовательские поля',

  // Сотрудники
  fullName: 'ФИО',
  firstName: 'Имя',
  lastName: 'Фамилия',
  middleName: 'Отчество',
  email: 'Email',
  phone: 'Телефон',
  position: 'Должность',
  hireDate: 'Дата приёма',
  terminationDate: 'Дата увольнения',
  birthDate: 'Дата рождения',
  managerId: 'Руководитель',
  employmentType: 'Тип занятости',
  probationEndDate: 'Испытательный срок',
  address: 'Адрес',
  salary: 'Оклад',
  paymentDay: 'День выплаты',
  startDate: 'Дата начала',
  endDate: 'Дата окончания',

  // Реквизиты
  inn: 'ИНН',
  kpp: 'КПП',
  ogrn: 'ОГРН',
  bankAccount: 'Расчётный счёт',
  bankBik: 'БИК банка',
  bankName: 'Банк',
  bik: 'БИК',
  accountNumber: 'Номер счёта',
  correspondentAccount: 'Корр. счёт',
  region: 'Регион',
  paymentTermDays: 'Отсрочка, дней',
  isCustomer: 'Клиент',
  isSupplier: 'Поставщик',

  // Проекты, сделки, документы
  startsAt: 'Дата начала',
  endsAt: 'Дата окончания',
  dueDate: 'Срок',
  dueAt: 'Срок оплаты',
  issuedAt: 'Дата выставления',
  validFrom: 'Действует с',
  validTo: 'Действует по',
  closedAt: 'Дата закрытия',
  externalId: 'Внешний ID',
  automationPaused: 'Автоматизация',
  number: 'Номер',
  subject: 'Тема',
  recipient: 'Получатель',
  channel: 'Канал',
  invoiceNumber: 'Номер счёта',
  documentTitle: 'Документ',
  documentName: 'Документ',
  fileName: 'Файл',
  documentKind: 'Вид документа',
  documentSource: 'Источник документа',
  autoWonStageId: 'Стадия успеха',
  autoLostStageId: 'Стадия проигрыша',
  decidedVia: 'Способ решения',
  ip: 'IP-адрес',
  userAgent: 'Браузер',
  updated: 'Обновлено',
  conditions: 'Условия',
  actions: 'Действия',
  targetFilter: 'Фильтр цели',
  triggerType: 'Триггер',
  schedule: 'Расписание',

  // Пользовательские поля
  entityType: 'Сущность',
  defaultValue: 'Значение по умолчанию',
  isRequired: 'Обязательное',
  options: 'Варианты',
  showInCard: 'Показывать в карточке',
  showInForm: 'Показывать в форме',
};

const ENUM_VALUE_LABELS: Record<string, Record<string, string>> = {
  type: {
    income: 'Доход',
    expense: 'Расход',
    transfer: 'Перевод',
  },
  status: {
    active: 'Активен',
    inactive: 'Неактивен',
    open: 'Открыта',
    won: 'Успешно закрыта',
    lost: 'Проиграна',
    draft: 'Черновик',
    sent: 'Отправлен',
    paid: 'Оплачен',
    overdue: 'Просрочен',
    cancelled: 'Отменён',
    pending: 'На рассмотрении',
    approved: 'Согласован',
    rejected: 'Отклонён',
  },
  group: {
    new: 'Новые',
    in_progress: 'В работе',
    won: 'Успешные',
    lost: 'Проигранные',
  },
  kind: {
    invoice: 'Счёт',
    act: 'Акт',
    invoice_out: 'Исходящий счёт',
    invoice_in: 'Входящий счёт',
    outgoing: 'Исходящий',
    incoming: 'Входящий',
  },
  taxRegime: {
    general: 'Общая',
    simplified: 'Упрощённая',
    patent: 'Патент',
  },
  decidedVia: {
    email: 'Email',
    link: 'Ссылка',
    api: 'API',
    token: 'Токен',
  },
  channel: {
    email: 'Email',
    messenger: 'Мессенджер',
    sms: 'SMS',
  },
};

const DATE_FIELDS = new Set([
  'date',
  'startDate',
  'endDate',
  'hireDate',
  'terminationDate',
  'periodStart',
  'periodEnd',
  'startsAt',
  'endsAt',
  'dueDate',
  'dueAt',
  'issuedAt',
  'validFrom',
  'validTo',
  'closedAt',
  'birthDate',
  'archivedAt',
]);

const DATE_TIME_FIELDS = new Set([
  'createdAt',
  'updatedAt',
  'sentAt',
  'decidedAt',
]);

const ISO_DATE_RE = /^\d{4}-\d{2}-\d{2}$/;

const REFERENCE_FIELDS = new Set([
  'user',
  'userId',
  'employeeId',
  'walletId',
  'walletIds',
  'budgetIds',
  'categoryId',
  'parentId',
  'counterpartyId',
  'contractId',
  'contactId',
  'dealId',
  'projectId',
  'legalEntityId',
  'responsibleId',
  'responsibleUserId',
  'customerId',
  'pipelineId',
  'stageId',
  'typeId',
  'invoiceId',
]);

const ARRAY_LABELS: Record<string, { added: string; removed: string }> = {
  permissions: { added: 'Добавлены права', removed: 'Удалены права' },
  walletIds: { added: 'Добавлены счета', removed: 'Удалены счета' },
  budgetIds: { added: 'Добавлены бюджеты', removed: 'Удалены бюджеты' },
  fields: { added: 'Добавлены поля', removed: 'Удалены поля' },
  tags: { added: 'Добавлены теги', removed: 'Удалены теги' },
};

const SUMMARY_IGNORED_FIELDS = new Set(['event', 'action', 'ip', 'userAgent']);

const SYSTEM_EVENT_LABELS: Record<string, string> = {
  'deal.payment_link_sent': 'отправлена платёжная ссылка',
  'invoice.payment_link_sent': 'отправлена платёжная ссылка',
  'invoice.payment_registered': 'принята оплата',
  'purchase-batch.email': 'отправлен документ партии',
  'purchase-batch.mark-sent': 'партия отмечена отправленной',
  'task.bulk-status': 'массовое изменение статуса задач',
  'task.status': 'изменён статус задачи',
  'deal.stage_changed': 'изменена стадия сделки',
  'deal.auto_won': 'сделка автоматически закрыта успешно',
  'deal.auto_lost': 'сделка автоматически закрыта как проигранная',
};

const ACTION_VERBS: Record<
  Exclude<AuditAction, 'update'>,
  Record<AuditEntityGender, string>
> = {
  create: { m: 'создан', f: 'создана', n: 'создано' },
  delete: { m: 'удалён', f: 'удалена', n: 'удалено' },
  restore: { m: 'восстановлен', f: 'восстановлена', n: 'восстановлено' },
  approve: { m: 'согласован', f: 'согласована', n: 'согласовано' },
  reject: { m: 'отклонён', f: 'отклонена', n: 'отклонено' },
  sync: { m: 'синхронизирован', f: 'синхронизирована', n: 'синхронизировано' },
};

export interface AuditDiffEntry {
  field: string;
  label: string;
  /** `changed` — пара old/new, `value` — плоское значение (create/approve). */
  kind: 'changed' | 'value';
  oldValue: unknown;
  newValue: unknown;
  oldText: string;
  newText: string;
  added: string[];
  removed: string[];
  /** Значение стоит показывать в monospace-блоке (объект или длинный текст). */
  isComplex: boolean;
}

export interface AuditEntityOptionGroup {
  label: string;
  options: { value: string; content: string }[];
}

/** Описание сущности с fallback для неизвестных типов. */
export function auditEntityDescriptor(entityType: string): AuditEntityDescriptor {
  return (
    ENTITY_DESCRIPTORS[entityType] ?? {
      label: humanizeIdentifier(entityType),
      group: 'other',
      gender: 'n',
    }
  );
}

export function auditEntityLabel(entityType: string): string {
  return auditEntityDescriptor(entityType).label;
}

export function auditEntityGroupLabel(entityType: string): string {
  const group = auditEntityDescriptor(entityType).group;
  return AUDIT_ENTITY_GROUPS.find((item) => item.key === group)?.label ?? 'Прочее';
}

/** Группы для `Select`: каждая группа — модуль/раздел продукта. */
export function auditEntityOptionGroups(): AuditEntityOptionGroup[] {
  return AUDIT_ENTITY_GROUPS.map((group) => ({
    label: group.label,
    options: Object.entries(ENTITY_DESCRIPTORS)
      .filter(([, descriptor]) => descriptor.group === group.key)
      .map(([value, descriptor]) => ({ value, content: descriptor.label }))
      .sort((left, right) => left.content.localeCompare(right.content, 'ru')),
  })).filter((group) => group.options.length > 0);
}

export function auditFieldLabel(field: string): string {
  return FIELD_LABELS[field] ?? humanizeIdentifier(field);
}

export function isDiffChange(value: unknown): value is AuditChange {
  if (typeof value !== 'object' || value === null || Array.isArray(value)) return false;
  const record = value as Record<string, unknown>;
  return 'old' in record || 'new' in record;
}

/** Короткое человекочитаемое значение для строки таблицы. */
export function formatAuditValue(field: string, value: unknown): string {
  if (value === null || value === undefined || value === '') return '—';

  if (typeof value === 'boolean') {
    if (field === 'isActive') return value ? 'активен' : 'неактивен';
    if (field === 'vatIncluded') return value ? 'включён' : 'не включён';
    if (field === 'automationPaused') return value ? 'приостановлена' : 'активна';
    if (field === 'isCustomer') return value ? 'клиент' : 'не клиент';
    if (field === 'isSupplier') return value ? 'поставщик' : 'не поставщик';
    return value ? 'да' : 'нет';
  }

  if (typeof value === 'string') {
    const enumLabel = ENUM_VALUE_LABELS[field]?.[value];
    if (enumLabel !== undefined) return enumLabel;
    if (DATE_FIELDS.has(field) && ISO_DATE_RE.test(value)) return formatDateRu(value);
    if (DATE_TIME_FIELDS.has(field)) return formatDateTimeRu(value);
    return value;
  }

  if (typeof value === 'number') return String(value);

  if (Array.isArray(value)) {
    if (value.length === 0) return '—';
    if (value.every((item) => typeof item !== 'object' || item === null)) {
      return value.map((item) => formatArrayItem(field, item)).join(', ');
    }
    return `${value.length} элем.`;
  }

  if (typeof value === 'object') {
    return `объект из ${Object.keys(value as Record<string, unknown>).length} пол.`;
  }

  return String(value);
}

/** Полное значение для code-блока: JSON с отступами для объектов/массивов. */
export function formatAuditCodeValue(value: unknown): string {
  if (value === null || value === undefined) return '—';
  if (typeof value === 'string') return value;
  if (typeof value === 'number' || typeof value === 'boolean') return String(value);
  try {
    return JSON.stringify(value, null, 2);
  } catch {
    return String(value);
  }
}

export function isComplexAuditValue(value: unknown): boolean {
  if (value === null || value === undefined) return false;
  if (typeof value === 'string') return value.length > 120 || value.includes('\n');
  if (Array.isArray(value)) return value.some((item) => typeof item === 'object' && item !== null);
  return typeof value === 'object';
}

/** Структурированный дифф `changes` без привязки к UI. */
export function buildAuditDiff(changes: Record<string, unknown>): AuditDiffEntry[] {
  return Object.entries(changes).map(([field, change]) => {
    const label = auditFieldLabel(field);

    if (isDiffChange(change)) {
      const oldValue = change.old;
      const newValue = change.new;
      const arrayChange = Array.isArray(oldValue) || Array.isArray(newValue) || field in ARRAY_LABELS;
      const oldList = toList(oldValue);
      const newList = toList(newValue);
      const oldKeys = new Set(oldList.map(stableValue));
      const newKeys = new Set(newList.map(stableValue));
      const added = arrayChange
        ? newList
            .filter((item) => !oldKeys.has(stableValue(item)))
            .map((item) => formatArrayItem(field, item))
        : [];
      const removed = arrayChange
        ? oldList
            .filter((item) => !newKeys.has(stableValue(item)))
            .map((item) => formatArrayItem(field, item))
        : [];

      return {
        field,
        label,
        kind: 'changed',
        oldValue,
        newValue,
        oldText: formatAuditValue(field, oldValue),
        newText: formatAuditValue(field, newValue),
        added,
        removed,
        isComplex: isComplexAuditValue(oldValue) || isComplexAuditValue(newValue),
      };
    }

    return {
      field,
      label,
      kind: 'value',
      oldValue: undefined,
      newValue: change,
      oldText: '',
      newText: formatAuditValue(field, change),
      added: [],
      removed: [],
      isComplex: isComplexAuditValue(change),
    };
  });
}

/** Короткое резюме изменения для колонки таблицы/ленты. */
export function summarizeChanges(log: AuditLog): string {
  if (log.action !== 'update') {
    return summarizeAction(log);
  }

  const systemEvent = summarizeSystemEvent(log);
  if (systemEvent !== null) {
    return systemEvent;
  }

  const diffs = buildAuditDiff(log.changes);
  if (diffs.length === 0) return '—';

  const meaningful = diffs.filter((entry) => !SUMMARY_IGNORED_FIELDS.has(entry.field));
  const entries = meaningful.length > 0 ? meaningful : diffs;

  if (entries.length === 1) {
    return summarizeDiffEntry(entries[0]);
  }

  if (entries.length === 2) {
    return `Изменены поля: ${entries.map((entry) => `«${entry.label}»`).join(', ')}`;
  }

  return `Изменено полей: ${entries.length} — ${entries
    .slice(0, 3)
    .map((entry) => entry.label)
    .join(', ')}${entries.length > 3 ? '…' : ''}`;
}

function summarizeAction(log: AuditLog): string {
  const descriptor = auditEntityDescriptor(log.entityType);
  const action = log.action;
  if (action === 'update') {
    return `${descriptor.label}: изменение`;
  }

  const verbs = (ACTION_VERBS as Partial<Record<string, Record<AuditEntityGender, string>>>)[
    action
  ];
  const verb = verbs?.[descriptor.gender] ?? auditActionLabel(action).toLowerCase();
  let summary = `${descriptor.label}: ${verb}`;

  if ((action === 'approve' || action === 'reject') && typeof log.changes.comment === 'string') {
    const comment = log.changes.comment.trim();
    if (comment !== '') {
      summary += ` · Комментарий: ${truncate(comment, 48)}`;
    }
  }

  return summary;
}

/** Служебные события без обычного диффа: платёжные ссылки, задачи, партии. */
function summarizeSystemEvent(log: AuditLog): string | null {
  const rawEvent =
    typeof log.changes.event === 'string'
      ? log.changes.event
      : typeof log.changes.action === 'string'
        ? log.changes.action
        : null;

  if (rawEvent === null || rawEvent === '') return null;

  const entity = auditEntityDescriptor(log.entityType).label;
  const label = SYSTEM_EVENT_LABELS[rawEvent];
  return label === undefined ? `${entity}: изменение` : `${entity}: ${label}`;
}

function summarizeDiffEntry(entry: AuditDiffEntry): string {
  if (entry.added.length > 0 || entry.removed.length > 0) {
    const labels = ARRAY_LABELS[entry.field];
    if (labels) {
      if (entry.added.length > 0 && entry.removed.length > 0) {
        return `${entry.label}: добавлено ${entry.added.length}, удалено ${entry.removed.length}`;
      }
      if (entry.added.length > 0) {
        return `${labels.added}: ${summarizeList(entry.added)}`;
      }
      return `${labels.removed}: ${summarizeList(entry.removed)}`;
    }

    if (entry.added.length > 0 && entry.removed.length === 0) {
      return `${entry.label}: добавлено ${summarizeList(entry.added)}`;
    }
    if (entry.removed.length > 0 && entry.added.length === 0) {
      return `${entry.label}: удалено ${summarizeList(entry.removed)}`;
    }
    return `${entry.label}: добавлено ${entry.added.length}, удалено ${entry.removed.length}`;
  }

  const fieldPhrase = isNonFieldLabel(entry.field)
    ? entry.label
    : `Поле «${entry.label}»`;

  if (entry.kind === 'value') {
    return `${fieldPhrase}: ${truncate(entry.newText, 56)}`;
  }

  if (entry.isComplex) {
    return `${fieldPhrase} изменено`;
  }

  return `${fieldPhrase}: ${truncate(entry.oldText, 40)} → ${truncate(entry.newText, 40)}`;
}

function summarizeList(values: string[]): string {
  const head = values.slice(0, 3).join(', ');
  return values.length > 3 ? `${head} + ещё ${values.length - 3}` : head;
}

function isNonFieldLabel(field: string): boolean {
  return REFERENCE_FIELDS.has(field) || field in ARRAY_LABELS;
}

function toList(value: unknown): unknown[] {
  if (value === null || value === undefined || value === '') return [];
  return Array.isArray(value) ? value : [value];
}

function formatArrayItem(field: string, value: unknown): string {
  if (typeof value === 'object' && value !== null) return 'объект';
  if (REFERENCE_FIELDS.has(field) && (typeof value === 'number' || typeof value === 'string')) {
    return `#${String(value)}`;
  }
  return formatAuditValue(field, value);
}

function stableValue(value: unknown): string {
  if (typeof value === 'object' && value !== null) {
    try {
      return JSON.stringify(value);
    } catch {
      return String(value);
    }
  }
  return String(value);
}

function humanizeIdentifier(value: string): string {
  const words = value
    .replaceAll('_', ' ')
    .replace(/([a-z0-9])([A-Z])/g, '$1 $2')
    .replace(/\s+/g, ' ')
    .trim();

  if (words === '') return 'Неизвестно';

  return words.charAt(0).toLocaleUpperCase('ru') + words.slice(1);
}

function truncate(value: string, limit: number): string {
  if (value.length <= limit) return value;
  return `${value.slice(0, limit).trimEnd()}…`;
}

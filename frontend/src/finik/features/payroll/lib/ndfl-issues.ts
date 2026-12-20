/*
 * Finik — система управленческого финансового учёта
 * Copyright (C) 2026 zloizaya (Sergey Demin) <imperka24@yandex.ru>
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

import type { Ndfl2Item, Ndfl2Report, Ndfl6Report } from '../../../entities/payroll';

export type NdflIssueKind =
  | 'inn'
  | 'birth_date'
  | 'address'
  | 'status'
  | 'incomeCodes'
  | 'legacy'
  | 'unknown';

export type NdflIssueAction = 'profile' | 'accrual' | 'calendar' | 'none';

export interface NdflIssue {
  /** Нормализованный внутренний ключ (не показывается пользователю). */
  code: string;
  kind: NdflIssueKind;
  title: string;
  detail: string;
  action: NdflIssueAction;
  employeeId: number | null;
  sourceType?: string | null;
  sourceId?: number | null;
  legacy?: boolean;
}

export interface NdflEmployeeGroup {
  key: string;
  employeeId: number | null;
  employeeName: string;
  inn: string | null;
  birthDate: string | null;
  address: string | null;
  status: string | null;
  ready: boolean;
  issues: NdflIssue[];
  totalIncomeKopecks: number | null;
  totalTaxableBaseKopecks: number | null;
  totalTaxAssessedKopecks: number | null;
  totalTaxWithheldKopecks: number | null;
}

export interface NdflIssuesSummary {
  groups: NdflEmployeeGroup[];
  readyCount: number;
  attentionCount: number;
}

const MISSING_FIELD_ISSUES: Record<
  string,
  { kind: NdflIssueKind; title: string; detail: string; action: NdflIssueAction }
> = {
  inn: {
    kind: 'inn',
    title: 'Не заполнен ИНН',
    detail: 'Укажите ИНН сотрудника в документе вида «ИНН» в карточке сотрудника.',
    action: 'profile',
  },
  birthDate: {
    kind: 'birth_date',
    title: 'Не указана дата рождения',
    detail: 'Заполните дату рождения в карточке сотрудника.',
    action: 'profile',
  },
  address: {
    kind: 'address',
    title: 'Не заполнен адрес',
    detail: 'Заполните адрес регистрации в карточке сотрудника.',
    action: 'profile',
  },
  status: {
    kind: 'status',
    title: 'Не указан статус сотрудника',
    detail: 'Проверьте статус сотрудника в карточке — он должен быть активным, в отпуске или уволенным.',
    action: 'profile',
  },
  incomeCodes: {
    kind: 'incomeCodes',
    title: 'Не сформированы коды доходов',
    detail: 'Проверьте начисления сотрудника и настройки политики ФОТ: для доходов не найден код дохода.',
    action: 'accrual',
  },
};

function parseEmployeePrefix(raw: string): { employeeId: number | null; body: string } {
  const match = /^employee_(\d+):(.+)$/.exec(raw.trim());
  if (match) {
    return { employeeId: Number(match[1]), body: match[2] };
  }
  return { employeeId: null, body: raw.trim() };
}

function missingFieldIssue(
  field: string,
  employeeId: number | null,
): NdflIssue {
  const normalized = field.trim();
  const mapped = MISSING_FIELD_ISSUES[normalized];
  if (mapped) {
    return {
      code: `missing:${mapped.kind}`,
      kind: mapped.kind,
      title: mapped.title,
      detail: mapped.detail,
      action: mapped.action,
      employeeId,
    };
  }
  return {
    code: 'missing:unknown',
    kind: 'unknown',
    title: 'Не заполнены обязательные данные сотрудника',
    detail: 'Проверьте карточку сотрудника и профиль ФОТ: часть обязательных сведений отсутствует.',
    action: 'profile',
    employeeId,
  };
}

function legacyIssue(body: string, employeeId: number | null, fallbackSource?: string, fallbackSourceId?: number): NdflIssue {
  const match = /^legacy_payroll_payment_derived:([a-z_]+):(\d+)/.exec(body);
  const sourceType = match?.[1] ?? fallbackSource ?? 'payroll';
  const sourceId = match ? Number(match[2]) : fallbackSourceId ?? null;
  return {
    code: `legacy:${sourceType}:${sourceId ?? 'unknown'}`,
    kind: 'legacy',
    title: 'Устаревшие данные начисления — требуется перерасчёт',
    detail:
      'Начисление рассчитано по прежним правилам без снимка расчёта. Пересчитайте его, чтобы данные налогового регистра обновились. Если начисление уже выплачено, перерасчёт заблокирован — потребуется корректировка.',
    action: 'accrual',
    employeeId,
    sourceType,
    sourceId,
    legacy: true,
  };
}

/**
 * Преобразует технический код/строку предупреждения НДФЛ в человеческое описание.
 * Никакие сырые коды, ISO-даты или имена полей наружу не показываются.
 */
export function mapNdflIssue(raw: string, fallbackEmployeeId: number | null = null): NdflIssue {
  const trimmed = raw.trim();
  const { employeeId: prefixEmployeeId, body } = parseEmployeePrefix(trimmed);
  const employeeId = prefixEmployeeId ?? fallbackEmployeeId;

  if (body.startsWith('employee_required_data_missing:')) {
    const fields = body.slice('employee_required_data_missing:'.length).split(',');
    // Берём первое поле; остальные поля обрабатываются отдельным вызовом mapNdflIssues.
    return missingFieldIssue(fields[0] ?? '', employeeId);
  }
  if (body.includes('legacy_payroll_payment_derived') || body.startsWith('legacy')) {
    return legacyIssue(body, employeeId);
  }
  if (body.startsWith('manual_earnings_year_')) {
    return {
      code: 'manual_earnings',
      kind: 'unknown',
      title: 'В расчёте используются ручные суммы дохода',
      detail: 'Проверьте ручные суммы заработка за расчётные годы: они заменяют автоматические данные начислений.',
      action: 'accrual',
      employeeId,
    };
  }
  if (body.includes('missing') || body.includes('incomplete')) {
    return {
      code: 'incomplete:unknown',
      kind: 'unknown',
      title: 'Не хватает данных для отчёта',
      detail: 'Проверьте карточку сотрудника, профиль ФОТ и начисления за выбранный период.',
      action: 'profile',
      employeeId,
    };
  }
  return {
    code: 'unknown',
    kind: 'unknown',
    title: 'Требуется проверить данные отчёта',
    detail: 'Предпросмотр содержит замечание, которое требует проверки. Откройте начисления или карточку сотрудника.',
    action: 'accrual',
    employeeId,
  };
}

/** Разбирает список предупреждений в набор человекочитаемых проблем (с дедупликацией). */
export function mapNdflIssues(warnings: readonly string[], fallbackEmployeeId: number | null = null): NdflIssue[] {
  const result: NdflIssue[] = [];
  const seen = new Set<string>();
  const push = (issue: NdflIssue): void => {
    const key = `${issue.employeeId ?? 'none'}|${issue.code}`;
    if (seen.has(key)) return;
    seen.add(key);
    result.push(issue);
  };

  for (const warning of warnings) {
    const trimmed = warning.trim();
    if (trimmed === '') continue;
    const { employeeId: prefixEmployeeId, body } = parseEmployeePrefix(trimmed);
    const employeeId = prefixEmployeeId ?? fallbackEmployeeId;
    if (body.startsWith('employee_required_data_missing:')) {
      const fields = body.slice('employee_required_data_missing:'.length).split(',');
      for (const field of fields) {
        if (field.trim() === '') continue;
        push(missingFieldIssue(field, employeeId));
      }
      continue;
    }
    push(mapNdflIssue(trimmed, employeeId));
  }

  return result;
}

/** Карта отсутствующих полей 2-НДФЛ в проблемы сотрудника. */
export function missingFieldsToIssues(
  missingFields: readonly string[],
  employeeId: number | null,
): NdflIssue[] {
  const result = mapNdflIssues(
    missingFields.map((field) => `employee_required_data_missing:${field}`),
    employeeId,
  );
  return result;
}

function emptyGroup(
  employeeId: number | null,
  employeeName: string,
): NdflEmployeeGroup {
  return {
    key: employeeId === null ? `name:${employeeName}` : `employee:${employeeId}`,
    employeeId,
    employeeName,
    inn: null,
    birthDate: null,
    address: null,
    status: null,
    ready: true,
    issues: [],
    totalIncomeKopecks: null,
    totalTaxableBaseKopecks: null,
    totalTaxAssessedKopecks: null,
    totalTaxWithheldKopecks: null,
  };
}

function addIssues(group: NdflEmployeeGroup, issues: readonly NdflIssue[]): void {
  const seen = new Set(group.issues.map((issue) => `${issue.kind}:${issue.sourceId ?? ''}`));
  for (const issue of issues) {
    const key = `${issue.kind}:${issue.sourceId ?? ''}`;
    if (seen.has(key)) continue;
    seen.add(key);
    group.issues.push(issue);
  }
}

/**
 * Группирует замечания 2-НДФЛ и legacy-записи 6-НДФЛ по сотрудникам:
 * один сотрудник — одна раскрываемая карточка, дубли схлопываются.
 */
export function buildNdflIssuesSummary(
  report2: Ndfl2Report | undefined | null,
  report6?: Ndfl6Report | undefined | null,
): NdflIssuesSummary {
  const groups = new Map<string, NdflEmployeeGroup>();
  const ensureGroup = (employeeId: number | null, employeeName: string): NdflEmployeeGroup => {
    const key = employeeId === null ? `name:${employeeName}` : `employee:${employeeId}`;
    const existing = groups.get(key);
    if (existing) return existing;
    const created = emptyGroup(employeeId, employeeName);
    groups.set(key, created);
    return created;
  };

  for (const item of report2?.items ?? []) {
    const group = ensureGroup(item.employeeId, item.employeeName);
    hydrateFromItem(group, item);
    addIssues(group, missingFieldsToIssues(item.missingFields, item.employeeId));
    addIssues(group, mapNdflIssues(item.warnings, item.employeeId));
    if (!item.ready && group.issues.length === 0) {
      addIssues(group, [
        {
          code: 'missing:unknown',
          kind: 'unknown',
          title: 'Не хватает данных сотрудника',
          detail: 'Проверьте карточку сотрудника и профиль ФОТ.',
          action: 'profile',
          employeeId: item.employeeId,
        },
      ]);
    }
    group.ready = group.issues.length === 0;
  }

  for (const entry of report6?.entries ?? []) {
    if (entry.legacy) {
      const group = ensureGroup(entry.employeeId, entry.employeeName ?? `Сотрудник №${entry.employeeId}`);
      addIssues(group, [
        legacyIssue(
          `legacy_payroll_payment_derived:${entry.sourceType}:${entry.sourceId}`,
          entry.employeeId,
          entry.sourceType,
          entry.sourceId,
        ),
      ]);
      group.ready = false;
    }
  }

  for (const warning of report6?.warnings ?? []) {
    const { employeeId: prefixEmployeeId, body } = parseEmployeePrefix(warning);
    const issues = mapNdflIssues([warning], null);
    if (prefixEmployeeId !== null) {
      const group = ensureGroup(prefixEmployeeId, `Сотрудник №${prefixEmployeeId}`);
      addIssues(group, issues);
      group.ready = false;
    } else if (body.includes('legacy_payroll_payment_derived') || body.includes('employee_required_data_missing')) {
      const group = ensureGroup(null, 'Сведения отчёта');
      addIssues(group, issues);
      group.ready = false;
    }
  }

  const groupList = [...groups.values()].sort((left, right) => {
    const leftProblem = left.issues.length > 0 ? 0 : 1;
    const rightProblem = right.issues.length > 0 ? 0 : 1;
    if (leftProblem !== rightProblem) return leftProblem - rightProblem;
    return left.employeeName.localeCompare(right.employeeName, 'ru');
  });

  const readyCount = (report2?.items ?? []).filter((item) => {
    const group = groups.get(`employee:${item.employeeId}`);
    return item.ready && (group?.issues.length ?? 0) === 0;
  }).length;
  const attentionCount = groupList.filter((group) => group.issues.length > 0).length;

  return { groups: groupList, readyCount, attentionCount };
}

function hydrateFromItem(group: NdflEmployeeGroup, item: Ndfl2Item): void {
  group.inn = item.inn;
  group.birthDate = item.birthDate;
  group.address = item.address;
  group.status = item.status;
  group.totalIncomeKopecks = item.totalIncomeKopecks;
  group.totalTaxableBaseKopecks = item.totalTaxableBaseKopecks;
  group.totalTaxAssessedKopecks = item.totalTaxAssessedKopecks;
  group.totalTaxWithheldKopecks = item.totalTaxWithheldKopecks;
}

export function filterProblemGroups(
  summary: NdflIssuesSummary,
  onlyProblems: boolean,
): NdflEmployeeGroup[] {
  if (!onlyProblems) return summary.groups;
  return summary.groups.filter((group) => group.issues.length > 0);
}

/*
 * Finik — система управленческого финансового учёта
 * Copyright (C) 2026 zloizaya (Sergey Demin) <imperka24@yandex.ru>
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

export type PayrollWarningGroup = 'manual' | 'limits' | 'other';

export const PAYROLL_WARNING_GROUP_LABEL: Record<PayrollWarningGroup, string> = {
  manual: 'Ручные данные',
  limits: 'Лимиты и МРОТ',
  other: 'Прочее',
};

export interface HumanizedPayrollWarning {
  code: string;
  message: string;
  group: PayrollWarningGroup;
}

export interface PayrollWarningGrouped {
  group: PayrollWarningGroup;
  label: string;
  warnings: string[];
}

const GROUP_ORDER: PayrollWarningGroup[] = ['manual', 'limits', 'other'];

/** Группа предупреждения для аккуратной группировки в UI. */
export function payrollWarningGroup(code: string): PayrollWarningGroup {
  const normalized = code.trim();
  if (
    normalized.startsWith('manual_') ||
    normalized.includes('manual_experience') ||
    normalized.includes('manual_earnings')
  ) {
    return 'manual';
  }
  if (
    normalized.startsWith('reference_year_') ||
    normalized.includes('monthly_limit') ||
    normalized.includes('mrot') ||
    normalized.includes('limit')
  ) {
    return 'limits';
  }
  return 'other';
}

/**
 * Переводит технические коды предупреждений расчётов ФОТ в понятные фразы.
 * Неизвестные коды не показываются как есть — используется нейтральное замечание.
 */
export function humanizePayrollWarning(code: string): string {
  const normalized = code.trim();
  if (normalized === '') return 'Есть замечание к расчёту — проверьте исходные данные.';

  const manualYear = /^manual_earnings_year_(\d{4})_used$/.exec(normalized);
  if (manualYear) {
    return `Использован ручной доход за ${manualYear[1]} год`;
  }
  if (
    normalized === 'manual_experience_override_used' ||
    normalized === 'manual_experience_used' ||
    normalized.includes('insurance_experience')
  ) {
    return 'Использован ручной страховой стаж';
  }
  const limitYear = /^reference_year_(\d{4})_limit_applied$/.exec(normalized);
  if (limitYear) {
    return `Применён предельный лимит доходов за ${limitYear[1]} год`;
  }
  if (normalized === 'salary_below_mrot') {
    return 'Оклад (гросс) ниже МРОТ — проверьте оклад сотрудника и настройки МРОТ в политике ФОТ.';
  }
  if (normalized === 'mrot_daily_floor_applied' || normalized.includes('mrot')) {
    return 'Средний дневной заработок ниже МРОТ — применён МРОТ-минимум';
  }
  if (normalized.startsWith('sick_leave_monthly_limit_applied')) {
    return 'Применён месячный лимит пособия';
  }
  const recalcFailed = /^payroll_recalculation_failed:(\d+);\s*(.*)$/.exec(normalized);
  if (recalcFailed) {
    const detail = recalcFailed[2].trim();
    return 'Не удалось автоматически пересчитать начисление №' + recalcFailed[1]
      + (detail ? ' — ' + detail : '') + '. Проверьте данные и пересчитайте вручную.';
  }

  if (normalized === 'sick_leave_overlap_with_paid' || normalized.includes('overlap')) {
    return 'Больничный пересекается с уже выплаченным начислением — проверьте корректировки и пересечения периодов.';
  }
  if (normalized === 'enforcement_cap_applied') {
    return 'Применено ограничение удержаний по исполнительным документам.';
  }
  if (normalized === 'tariff_fallback_default' || normalized.startsWith('unknown_contribution_tariff_code')) {
    return 'Код тарифа из профиля не найден в политике — применён базовый тариф.';
  }
  if (normalized.includes('legacy_payroll_payment_derived') || normalized === 'legacy') {
    return 'Начисление рассчитано по прежним правилам — требуется перерасчёт.';
  }
  if (normalized.includes('manual_amount') || normalized.includes('manual_average') || normalized.includes('manual_earnings')) {
    return 'В расчёте использованы ручные суммы — проверьте исходные данные.';
  }
  if (normalized === 'deal_kpi_unavailable') {
    return 'Модуль сделок/CRM отключён или недоступен — KPI от сделок не начислен, оклад рассчитан без KPI.';
  }
  if (normalized === 'deal_kpi_no_user_link') {
    return 'Сотрудник не привязан к пользователю — KPI от сделок не начислен.';
  }
  if (normalized.startsWith('deal_kpi_missing_currency_rate')) {
    return 'Не найден курс валюты сделки на дату закрытия — сделка не учтена в KPI.';
  }
  if (normalized.includes('limit')) {
    return 'Применено ограничение предельной базой или лимитом.';
  }
  return 'Есть замечание к расчёту — проверьте исходные данные и настройки профиля.';
}

/** Человеческие предупреждения с дедупликацией и группой (первое вхождение побеждает). */
export function humanizePayrollWarningItems(
  codes: readonly string[] | null | undefined,
): HumanizedPayrollWarning[] {
  const seen = new Set<string>();
  const items: HumanizedPayrollWarning[] = [];
  for (const code of codes ?? []) {
    if (typeof code !== 'string') continue;
    const message = humanizePayrollWarning(code);
    if (seen.has(message)) continue;
    seen.add(message);
    items.push({ code, message, group: payrollWarningGroup(code) });
  }
  return items;
}

/** Плоский список человеческих предупреждений (дедуплицированный). */
export function humanizePayrollWarnings(codes: readonly string[] | null | undefined): string[] {
  return humanizePayrollWarningItems(codes).map((item) => item.message);
}

/** Группировка предупреждений для сворачиваемого блока в UI. */
export function groupHumanizedPayrollWarnings(
  codes: readonly string[] | null | undefined,
): PayrollWarningGrouped[] {
  const items = humanizePayrollWarningItems(codes);
  const groups: PayrollWarningGrouped[] = [];
  for (const group of GROUP_ORDER) {
    const warnings = items.filter((item) => item.group === group).map((item) => item.message);
    if (warnings.length > 0) {
      groups.push({ group, label: PAYROLL_WARNING_GROUP_LABEL[group], warnings });
    }
  }
  return groups;
}

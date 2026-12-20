/*
 * Finik — система управленческого финансового учёта
 * Copyright (C) 2026 zloizaya (Sergey Demin) <imperka24@yandex.ru>
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

/**
 * Переводит технические коды предупреждений расчётов ФОТ в понятные фразы.
 * Неизвестные коды не показываются как есть — используется нейтральное замечание.
 */
export function humanizePayrollWarning(code: string): string {
  const normalized = code.trim();
  if (normalized === '') return 'Есть замечание к расчёту — проверьте исходные данные.';

  const manualYear = /^manual_earnings_year_(\d{4})_used$/.exec(normalized);
  if (manualYear) {
    return `Использованы ручные данные дохода за ${manualYear[1]} год.`;
  }
  if (normalized === 'salary_below_mrot') {
    return 'Оклад ниже МРОТ — проверьте оклад сотрудника и настройки МРОТ в политике ФОТ.';
  }
  if (normalized === 'sick_leave_overlap_with_paid' || normalized.includes('overlap')) {
    return 'Больничный пересекается с уже выплаченным начислением — проверьте корректировки и пересечения периодов.';
  }
  if (normalized === 'enforcement_cap_applied') {
    return 'Применено ограничение удержаний по исполнительным документам.';
  }
  if (normalized === 'tariff_fallback_default') {
    return 'Код тарифа из профиля не найден в политике — применён базовый тариф.';
  }
  if (normalized.includes('legacy_payroll_payment_derived') || normalized === 'legacy') {
    return 'Начисление рассчитано по прежним правилам — требуется перерасчёт.';
  }
  if (normalized === 'manual_experience_used' || normalized.includes('insurance_experience')) {
    return 'Использован ручной страховой стаж.';
  }
  if (normalized.includes('manual_amount') || normalized.includes('manual_average') || normalized.includes('manual_earnings')) {
    return 'В расчёте использованы ручные суммы — проверьте исходные данные.';
  }
  if (normalized.includes('mrot')) {
    return 'При расчёте применён МРОТ — проверьте итоговую сумму пособия.';
  }
  if (normalized.includes('limit')) {
    return 'Применено ограничение предельной базой или лимитом.';
  }
  return 'Есть замечание к расчёту — проверьте исходные данные и настройки профиля.';
}

export function humanizePayrollWarnings(codes: readonly string[] | null | undefined): string[] {
  const result: string[] = [];
  for (const code of codes ?? []) {
    if (typeof code !== 'string') continue;
    const message = humanizePayrollWarning(code);
    if (!result.includes(message)) result.push(message);
  }
  return result;
}

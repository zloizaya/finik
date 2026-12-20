/*
 * Finik — система управленческого финансового учёта
 * Copyright (C) 2026 zloizaya (Sergey Demin) <imperka24@yandex.ru>
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

import {
  SICK_LEAVE_CAUSE_LABEL,
  type SickLeave,
  type SickLeaveCause,
  type SickLeavePayload,
} from '../../../entities/payroll';
import { today } from '../../../shared/lib/date';
import { minorUnitsToInput, parseRublesInput } from '../../../shared/lib/money';

export interface SickLeaveFormState {
  employeeId: string;
  certificateNumber: string;
  issueDate: string;
  startDate: string;
  endDate: string;
  cause: SickLeaveCause;
  manualYear1: string;
  manualYear2: string;
  experienceOverride: string;
}

export type SickLeaveField = keyof SickLeaveFormState;

export interface SickLeaveValidationIssue {
  field: SickLeaveField;
  message: string;
}

export interface SickLeaveValidationResult {
  valid: boolean;
  errors: Partial<Record<SickLeaveField, string>>;
  summary: SickLeaveValidationIssue[];
  payload: SickLeavePayload | null;
  referenceYears: { year1: number; year2: number };
}

export const MAX_MANUAL_EARNINGS_KOPECKS = 100_000_000_000_000;
export const MAX_EXPERIENCE_MONTHS = 1200;

const CAUSE_VALUES = Object.keys(SICK_LEAVE_CAUSE_LABEL) as SickLeaveCause[];

export function initialSickLeaveForm(
  sickLeave?: SickLeave | null,
  defaultEmployeeId?: number | null,
): SickLeaveFormState {
  const employeeId =
    sickLeave?.employeeId !== undefined && sickLeave?.employeeId !== null
      ? String(sickLeave.employeeId)
      : defaultEmployeeId !== undefined && defaultEmployeeId !== null && defaultEmployeeId > 0
        ? String(defaultEmployeeId)
        : '';
  return {
    employeeId,
    certificateNumber: sickLeave?.certificateNumber ?? '',
    issueDate: sickLeave?.issueDate ?? today(),
    startDate: sickLeave?.startDate ?? today(),
    endDate: sickLeave?.endDate ?? today(),
    cause: sickLeave?.cause ?? 'general_illness',
    manualYear1:
      sickLeave?.manualEarningsYear1Kopecks !== null &&
      sickLeave?.manualEarningsYear1Kopecks !== undefined
        ? minorUnitsToInput(sickLeave.manualEarningsYear1Kopecks, 2)
        : '',
    manualYear2:
      sickLeave?.manualEarningsYear2Kopecks !== null &&
      sickLeave?.manualEarningsYear2Kopecks !== undefined
        ? minorUnitsToInput(sickLeave.manualEarningsYear2Kopecks, 2)
        : '',
    experienceOverride:
      sickLeave?.insuranceExperienceMonthsOverride !== null &&
      sickLeave?.insuranceExperienceMonthsOverride !== undefined
        ? String(sickLeave.insuranceExperienceMonthsOverride)
        : '',
  };
}

export function formHasManualData(form: SickLeaveFormState): boolean {
  return (
    form.manualYear1.trim() !== '' ||
    form.manualYear2.trim() !== '' ||
    form.experienceOverride.trim() !== ''
  );
}

/** Расчётные годы: два календарных года перед годом начала больничного. */
export function sickLeaveReferenceYears(startDate: string): { year1: number; year2: number } {
  const match = /^(\d{4})-\d{2}-\d{2}$/.exec(startDate);
  const fallbackYear = Number(today().slice(0, 4));
  const startYear = match ? Number(match[1]) : fallbackYear;
  const year = Number.isInteger(startYear) && startYear > 0 ? startYear : fallbackYear;
  return { year1: year - 2, year2: year - 1 };
}

/** Маска номера больничного: заглавные буквы, цифры и дефис. */
export function maskCertificateNumber(value: string): string {
  return value
    .toUpperCase()
    .replace(/[^А-ЯЁA-Z0-9-]/g, '')
    .slice(0, 64);
}

export function isValidSickLeaveCertificate(value: string): boolean {
  const trimmed = value.trim();
  if (trimmed.length < 3 || trimmed.length > 64) return false;
  return /^[А-ЯЁA-Z0-9-]+$/.test(trimmed);
}

export function isValidApiDate(value: string): boolean {
  const match = /^(\d{4})-(\d{2})-(\d{2})$/.exec(value);
  if (!match) return false;
  const year = Number(match[1]);
  const month = Number(match[2]);
  const day = Number(match[3]);
  if (month < 1 || month > 12 || day < 1 || day > 31) return false;
  const date = new Date(Date.UTC(year, month - 1, day));
  return (
    date.getUTCFullYear() === year &&
    date.getUTCMonth() === month - 1 &&
    date.getUTCDate() === day
  );
}

function pluralYears(value: number): string {
  const mod100 = Math.abs(value) % 100;
  const mod10 = mod100 % 10;
  if (mod100 >= 11 && mod100 <= 14) return 'лет';
  if (mod10 === 1) return 'год';
  if (mod10 >= 2 && mod10 <= 4) return 'года';
  return 'лет';
}

/** Человеческая расшифровка стажа в месяцах: 96 -> «8 лет». */
export function formatExperienceMonths(months: number): string {
  const safe = Math.max(0, Math.trunc(months));
  const years = Math.floor(safe / 12);
  const rest = safe % 12;
  if (years === 0) return rest === 0 ? '0 лет' : `${rest} мес.`;
  const yearsLabel = `${years} ${pluralYears(years)}`;
  return rest > 0 ? `${yearsLabel} ${rest} мес.` : yearsLabel;
}

export const EXPERIENCE_RATE_EFFECT =
  'Процент пособия зависит от стажа: до 5 лет — 60 %, от 5 до 8 лет — 80 %, от 8 лет — 100 % (если политика не задаёт ставку по причине).';

/** Подсказка под полем ручного стажа: пример 96 мес. = 8 лет и влияние на процент. */
export function experienceMonthsHint(value: string): string {
  const trimmed = value.trim();
  if (/^\d+$/.test(trimmed)) {
    const months = Number(trimmed);
    if (Number.isSafeInteger(months) && months >= 0 && months <= MAX_EXPERIENCE_MONTHS) {
      return `${months} мес. = ${formatExperienceMonths(months)}. ${EXPERIENCE_RATE_EFFECT}`;
    }
  }
  return `Введите целое число месяцев (например, 96 мес. = 8 лет). ${EXPERIENCE_RATE_EFFECT}`;
}

function validateOptionalMoney(
  value: string,
  field: SickLeaveField,
  errors: Partial<Record<SickLeaveField, string>>,
): number | null {
  const trimmed = value.trim();
  if (trimmed === '') return null;
  if (/^-/.test(trimmed)) {
    errors[field] = 'Сумма должна быть неотрицательной';
    return null;
  }
  const parsed = parseRublesInput(trimmed);
  if (parsed === null) {
    errors[field] = 'Введите сумму в рублях, например 50000 или 50000,50';
    return null;
  }
  if (parsed > MAX_MANUAL_EARNINGS_KOPECKS) {
    errors[field] = 'Слишком большая сумма — проверьте значение';
    return null;
  }
  return parsed;
}

function validateOptionalExperience(
  value: string,
  errors: Partial<Record<SickLeaveField, string>>,
): number | null {
  const trimmed = value.trim();
  if (trimmed === '') return null;
  if (!/^\d+$/.test(trimmed)) {
    errors.experienceOverride = 'Стаж в месяцах должен быть целым неотрицательным числом';
    return null;
  }
  const parsed = Number(trimmed);
  if (!Number.isSafeInteger(parsed) || parsed < 0) {
    errors.experienceOverride = 'Стаж в месяцах должен быть целым неотрицательным числом';
    return null;
  }
  if (parsed > MAX_EXPERIENCE_MONTHS) {
    errors.experienceOverride = 'Укажите стаж не больше 1200 месяцев (100 лет)';
    return null;
  }
  return parsed;
}

export function validateSickLeaveForm(form: SickLeaveFormState): SickLeaveValidationResult {
  const errors: Partial<Record<SickLeaveField, string>> = {};
  const referenceYears = sickLeaveReferenceYears(form.startDate);

  const employeeId = Number(form.employeeId);
  if (form.employeeId.trim() === '' || !Number.isInteger(employeeId) || employeeId < 1) {
    errors.employeeId = 'Выберите сотрудника';
  }

  const certificateNumber = form.certificateNumber.trim();
  if (certificateNumber === '') {
    errors.certificateNumber = 'Укажите номер больничного';
  } else if (!isValidSickLeaveCertificate(certificateNumber)) {
    errors.certificateNumber =
      'Проверьте номер: 3–64 символа, буквы, цифры и дефис (например, ЭЛН-000123)';
  }

  if (!CAUSE_VALUES.includes(form.cause)) {
    errors.cause = 'Выберите причину нетрудоспособности';
  }

  if (form.issueDate.trim() === '') {
    errors.issueDate = 'Укажите дату выдачи';
  } else if (!isValidApiDate(form.issueDate)) {
    errors.issueDate = 'Укажите корректную дату выдачи';
  }

  if (form.startDate.trim() === '') {
    errors.startDate = 'Укажите дату начала больничного';
  } else if (!isValidApiDate(form.startDate)) {
    errors.startDate = 'Укажите корректную дату начала';
  }

  if (form.endDate.trim() === '') {
    errors.endDate = 'Укажите дату окончания';
  } else if (!isValidApiDate(form.endDate)) {
    errors.endDate = 'Укажите корректную дату окончания';
  }

  if (!errors.startDate && !errors.endDate && form.endDate < form.startDate) {
    errors.endDate = 'Дата окончания не может быть раньше даты начала';
  }
  if (!errors.issueDate && !errors.startDate && form.issueDate > form.startDate) {
    errors.issueDate = 'Дата выдачи не может быть позже даты начала больничного';
  }

  const manualYear1 = validateOptionalMoney(form.manualYear1, 'manualYear1', errors);
  const manualYear2 = validateOptionalMoney(form.manualYear2, 'manualYear2', errors);
  const experience = validateOptionalExperience(form.experienceOverride, errors);

  const fieldOrder: SickLeaveField[] = [
    'employeeId',
    'certificateNumber',
    'cause',
    'issueDate',
    'startDate',
    'endDate',
    'manualYear1',
    'manualYear2',
    'experienceOverride',
  ];
  const summary: SickLeaveValidationIssue[] = [];
  for (const field of fieldOrder) {
    const message = errors[field];
    if (message) summary.push({ field, message });
  }

  const valid = summary.length === 0;
  const payload: SickLeavePayload | null = valid
    ? {
        employeeId,
        certificateNumber,
        issueDate: form.issueDate,
        startDate: form.startDate,
        endDate: form.endDate,
        cause: form.cause,
        manualEarningsYear1Kopecks: manualYear1,
        manualEarningsYear2Kopecks: manualYear2,
        insuranceExperienceMonthsOverride: experience,
      }
    : null;

  return {
    valid,
    errors,
    summary,
    payload,
    referenceYears,
  };
}

/** Стабильная строка-снимок payload для сравнения «форма изменилась после расчёта». */
export function snapshotSickLeavePayload(payload: SickLeavePayload | null): string {
  if (!payload) return 'invalid';
  return JSON.stringify({
    employeeId: payload.employeeId ?? null,
    certificateNumber: payload.certificateNumber ?? null,
    issueDate: payload.issueDate ?? null,
    startDate: payload.startDate ?? null,
    endDate: payload.endDate ?? null,
    cause: payload.cause ?? null,
    manualEarningsYear1Kopecks: payload.manualEarningsYear1Kopecks ?? null,
    manualEarningsYear2Kopecks: payload.manualEarningsYear2Kopecks ?? null,
    insuranceExperienceMonthsOverride: payload.insuranceExperienceMonthsOverride ?? null,
  });
}

export function sickLeaveCauseOptions(): Array<{ value: SickLeaveCause; content: string }> {
  return CAUSE_VALUES.map((cause) => ({ value: cause, content: SICK_LEAVE_CAUSE_LABEL[cause] }));
}

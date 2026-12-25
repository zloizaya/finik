/*
 * Finik — система управленческого финансового учёта
 * Copyright (C) 2026 zloizaya (Sergey Demin) <imperka24@yandex.ru>
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

import { z } from 'zod';
import { today } from '../../../shared/lib/date';
import { parseRublesInput } from '../../../shared/lib/money';
import { parseRateValue } from './staffing-view-model';

export const POSITION_CODE_PATTERN = /^[A-Za-z0-9][A-Za-z0-9._-]{0,63}$/;
export const POSITION_CODE_HINT =
  'Латиница, цифры, точка, дефис или подчёркивание; до 64 символов';

const DATE_RE = /^\d{4}-\d{2}-\d{2}$/;

export interface PositionFormValues {
  name: string;
  code: string;
  departmentId: string;
  rate: string;
  salary: string;
  salaryFrom: string;
  salaryTo: string;
}

export interface PositionFormSchemaOptions {
  salaryMode: 'single' | 'range';
}

const rateField = z
  .string()
  .trim()
  .min(1, 'Укажите ставку')
  .refine((value) => parseRateValue(value) !== null, 'Ставка от 0,01 до 99,99, не более 2 знаков');

function requiredSalary(value: string): boolean {
  return parseRublesInput(value) !== null && value.trim() !== '';
}

/** Zod-схема формы должности: одиночный оклад или диапазон «от/до». */
export function buildPositionFormSchema({ salaryMode }: PositionFormSchemaOptions) {
  return z
    .object({
      name: z
        .string()
        .trim()
        .min(1, 'Введите название должности')
        .max(255, 'Не больше 255 символов'),
      code: z
        .string()
        .trim()
        .min(1, 'Введите код должности')
        .max(64, 'Не больше 64 символов')
        .regex(POSITION_CODE_PATTERN, POSITION_CODE_HINT),
      departmentId: z.string(),
      rate: rateField,
      salary: z.string(),
      salaryFrom: z.string(),
      salaryTo: z.string(),
    })
    .superRefine((values, ctx) => {
      if (salaryMode === 'single') {
        if (!requiredSalary(values.salary)) {
          ctx.addIssue({
            code: 'custom',
            path: ['salary'],
            message: 'Укажите оклад в рублях, например 150 000',
          });
        }
        return;
      }

      const fromValid = requiredSalary(values.salaryFrom);
      const toValid = requiredSalary(values.salaryTo);
      if (!fromValid) {
        ctx.addIssue({
          code: 'custom',
          path: ['salaryFrom'],
          message: 'Укажите оклад «от» в рублях',
        });
      }
      if (!toValid) {
        ctx.addIssue({
          code: 'custom',
          path: ['salaryTo'],
          message: 'Укажите оклад «до» в рублях',
        });
      }
      if (fromValid && toValid) {
        const from = parseRublesInput(values.salaryFrom);
        const to = parseRublesInput(values.salaryTo);
        if (from !== null && to !== null && to < from) {
          ctx.addIssue({
            code: 'custom',
            path: ['salaryTo'],
            message: 'Оклад «до» не может быть меньше оклада «от»',
          });
        }
      }
    });
}

export interface UnitFormValues {
  positionId: string;
  employeeId: string;
  startDate: string;
  rate: string;
  salary: string;
}

export interface UnitFormSchemaOptions {
  isEdit: boolean;
  todayDate?: string;
}

/** Zod-схема формы штатной единицы. */
export function buildUnitFormSchema({ isEdit, todayDate = today() }: UnitFormSchemaOptions) {
  return z.object({
    positionId: z
      .string()
      .trim()
      .refine((value) => /^\d+$/.test(value) && Number(value) > 0, 'Выберите должность'),
    employeeId: z
      .string()
      .trim()
      .refine(
        (value) => value === 'vacancy' || (/^\d+$/.test(value) && Number(value) > 0),
        'Выберите сотрудника или вакансию',
      ),
    startDate: z
      .string()
      .trim()
      .min(1, 'Укажите дату начала')
      .refine((value) => DATE_RE.test(value), 'Некорректная дата начала')
      .refine(
        (value) => isEdit || value >= todayDate,
        'Дата начала не может быть раньше сегодняшней',
      ),
    rate: rateField,
    salary: z
      .string()
      .trim()
      .refine(
        (value) => value !== '' && parseRublesInput(value) !== null,
        'Укажите оклад в рублях, например 80 000',
      ),
  });
}

export interface ReleaseFormValues {
  endDate: string;
}

/** Проверка даты освобождения: необязательна, но не раньше даты начала единицы. */
export function validateReleaseDate(value: string, startDate: string): string | null {
  const trimmed = value.trim();
  if (trimmed === '') return null;
  if (!DATE_RE.test(trimmed)) return 'Некорректная дата освобождения';
  if (trimmed < startDate) {
    return 'Дата освобождения не может быть раньше даты начала';
  }
  return null;
}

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

import { asKopecks, type Kopecks } from '../shared/lib/money';

export type ProjectStatus = 'active' | 'paused' | 'completed' | 'archived';

export const PROJECT_STATUS_LABELS: Record<ProjectStatus, string> = {
  active: 'Активный',
  paused: 'Приостановлен',
  completed: 'Завершён',
  archived: 'В архиве',
};

export const PROJECT_STATUS_THEMES: Record<
  ProjectStatus,
  'normal' | 'info' | 'warning' | 'danger' | 'success' | 'utility'
> = {
  active: 'success',
  paused: 'warning',
  completed: 'info',
  archived: 'utility',
};

export const PROJECT_STATUSES: ProjectStatus[] = ['active', 'paused', 'completed', 'archived'];

export type ProjectMemberRole = 'manager' | 'member' | 'viewer';

export const PROJECT_MEMBER_ROLE_LABELS: Record<ProjectMemberRole, string> = {
  manager: 'Руководитель',
  member: 'Участник',
  viewer: 'Наблюдатель',
};

export const PROJECT_MEMBER_ROLES: ProjectMemberRole[] = ['manager', 'member', 'viewer'];

/** Проект (GET/POST /projects). */
export interface Project {
  id: number;
  name: string;
  code: string | null;
  status: ProjectStatus;
  statusLabel: string;
  /** Y-m-d */
  startsAt: string | null;
  /** Y-m-d */
  endsAt: string | null;
  budgetAmount: Kopecks | null;
  currency: string;
  customerId: number | null;
  customerName: string | null;
  responsibleUserId: number | null;
  responsibleUserName: string | null;
  description: string | null;
  createdAt: string | null;
  updatedAt: string | null;
  deletedAt: string | null;
}

export interface ProjectListFilters {
  search?: string;
  status?: ProjectStatus | null;
  page?: number;
  perPage?: number;
}

export interface CreateProjectPayload {
  name: string;
  code?: string | null;
  status?: ProjectStatus;
  startsAt?: string | null;
  endsAt?: string | null;
  budgetAmount?: Kopecks | null;
  currency?: string;
  customerId?: number | null;
  responsibleUserId?: number | null;
  description?: string | null;
}

export type UpdateProjectPayload = Partial<CreateProjectPayload>;

export interface ProjectMember {
  userId: string;
  email: string | null;
  firstName: string | null;
  lastName: string | null;
  middleName: string | null;
  role: ProjectMemberRole;
  roleLabel: string;
}

/** Строка план-факта по категории (GET /projects/{id}/plan-vs-fact). */
export interface ProjectPlanCategoryRow {
  categoryId: number | null;
  categoryName: string;
  type: string;
  plan: Kopecks;
  actual: Kopecks;
  variance: Kopecks;
}

/** Расход проекта вне плана за период. */
export interface ProjectOutOfPlanRow {
  id: number;
  date: string;
  amount: Kopecks;
  categoryId: number | null;
  categoryName: string | null;
  description: string | null;
}

/** План-факт проекта за период (суммы в копейках). */
export interface ProjectPlanVsFact {
  from: string;
  to: string;
  plan: Kopecks;
  income: Kopecks;
  expense: Kopecks;
  margin: Kopecks;
  marginPercent: number | null;
  variance: Kopecks;
  outOfPlanAmount: Kopecks;
  outOfPlanCount: number;
  byCategory: ProjectPlanCategoryRow[];
  outOfPlan: ProjectOutOfPlanRow[];
}

interface ProjectApiResponse {
  id: number;
  name: string;
  code: string | null;
  status: ProjectStatus;
  statusLabel: string;
  startsAt: string | null;
  endsAt: string | null;
  budgetAmount: number | null;
  currency: string;
  customerId: number | null;
  customerName: string | null;
  responsibleUserId: number | null;
  responsibleUserName: string | null;
  description: string | null;
  createdAt: string | null;
  updatedAt: string | null;
  deletedAt: string | null;
}

export function projectFromApi(raw: ProjectApiResponse): Project {
  return {
    id: raw.id,
    name: raw.name,
    code: raw.code,
    status: raw.status,
    statusLabel: raw.statusLabel,
    startsAt: raw.startsAt,
    endsAt: raw.endsAt,
    budgetAmount: raw.budgetAmount === null ? null : asKopecks(raw.budgetAmount),
    currency: raw.currency,
    customerId: raw.customerId,
    customerName: raw.customerName,
    responsibleUserId: raw.responsibleUserId,
    responsibleUserName: raw.responsibleUserName,
    description: raw.description,
    createdAt: raw.createdAt,
    updatedAt: raw.updatedAt,
    deletedAt: raw.deletedAt,
  };
}

export function projectPlanVsFactFromApi(raw: {
  from: string;
  to: string;
  plan: number;
  income: number;
  expense: number;
  margin: number;
  marginPercent: number | null;
  variance: number;
  outOfPlanAmount: number;
  outOfPlanCount: number;
  byCategory: Array<{
    categoryId: number | null;
    categoryName: string;
    type: string;
    plan: number;
    actual: number;
    variance: number;
  }>;
  outOfPlan: Array<{
    id: number;
    date: string;
    amount: number;
    categoryId: number | null;
    categoryName: string | null;
    description: string | null;
  }>;
}): ProjectPlanVsFact {
  return {
    from: raw.from,
    to: raw.to,
    plan: asKopecks(raw.plan),
    income: asKopecks(raw.income),
    expense: asKopecks(raw.expense),
    margin: asKopecks(raw.margin),
    marginPercent: raw.marginPercent,
    variance: asKopecks(raw.variance),
    outOfPlanAmount: asKopecks(raw.outOfPlanAmount),
    outOfPlanCount: raw.outOfPlanCount,
    byCategory: raw.byCategory.map((row) => ({
      categoryId: row.categoryId,
      categoryName: row.categoryName,
      type: row.type,
      plan: asKopecks(row.plan),
      actual: asKopecks(row.actual),
      variance: asKopecks(row.variance),
    })),
    outOfPlan: raw.outOfPlan.map((row) => ({
      id: row.id,
      date: row.date,
      amount: asKopecks(row.amount),
      categoryId: row.categoryId,
      categoryName: row.categoryName,
      description: row.description,
    })),
  };
}

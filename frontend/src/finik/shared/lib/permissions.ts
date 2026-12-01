/*
 * Finik — система управленческого финансового учёта
 * Copyright (C) 2026 zloizaya (Sergey Demin) <imperka24@yandex.ru>
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

import { useAuthStore } from '../../features/auth/model/auth-store';

/**
 * Реестр прав, которые использует SPA.
 *
 * Имена совпадают с permissions из `GET /auth/me` и с RBAC-правами на бэкенде.
 * `task/view-all` — служебное право без отдельного маршрута: оно позволяет
 * видеть все задачи проекта, а не только назначенные на пользователя/созданные им.
 * Права закупок — это имена API-маршрутов; серверный 403 остаётся источником
 * истины, UI лишь прячет недоступные действия.
 */
export const PERMISSIONS = {
  taskViewAll: 'task/view-all',
  productCreate: 'product/create',
  purchaseRequestCreate: 'purchase-request/create',
  purchaseRequestUpdate: 'purchase-request/update',
  purchaseRequestDelete: 'purchase-request/delete',
  purchaseRequestApprove: 'purchase-request/approve',
  purchaseRequestReject: 'purchase-request/reject',
  purchaseRequestCancel: 'purchase-request/cancel',
  purchaseBatchCreate: 'purchase-batch/create',
  purchaseBatchPdf: 'purchase-batch/pdf',
  purchaseBatchEmail: 'purchase-batch/email',
  purchaseBatchMarkSent: 'purchase-batch/mark-sent',
  crmAutomationRuleCreate: 'crm-automation/rule-create',
  crmAutomationRuleUpdate: 'crm-automation/rule-update',
  crmAutomationRuleDelete: 'crm-automation/rule-delete',
  crmAutomationRuleActivate: 'crm-automation/rule-activate',
  crmAutomationRuleTest: 'crm-automation/rule-test',
  crmAutomationRuleRun: 'crm-automation/rule-run',
  crmAutomationRuleReorder: 'crm-automation/rule-reorder',
  crmAutomationRuleDuplicate: 'crm-automation/rule-duplicate',
} as const;

export type PermissionName = (typeof PERMISSIONS)[keyof typeof PERMISSIONS];

export interface PermissionSubject {
  roles?: readonly string[];
  /** Аддитивное поле `/auth/me`; старые ответы могут его не содержать. */
  permissions?: readonly string[];
}

export interface TaskOwnership {
  authorId: number | null;
  assigneeId: number | null;
}

/** Администратор имеет полный доступ ко всем ресурсам (как и на бэкенде). */
export function hasRole(subject: PermissionSubject | null | undefined, role: string): boolean {
  return subject?.roles?.includes(role) === true;
}

export function hasPermission(
  subject: PermissionSubject | null | undefined,
  permission: PermissionName,
): boolean {
  if (hasRole(subject, 'admin')) return true;
  return subject?.permissions?.includes(permission) === true;
}

/** Reactive-проверка права для кнопок и обработчиков. */
export function usePermission(permission: PermissionName): boolean {
  const roles = useAuthStore((state) => state.roles);
  const permissions = useAuthStore((state) => state.permissions);

  return hasPermission({ roles, permissions }, permission);
}

/**
 * Может ли пользователь переключаться между «Мои задачи» и «Все задачи».
 * Fallback по ролям нужен для старых ответов `/auth/me` без `permissions`.
 */
export function canViewAllTasks(subject: PermissionSubject | null | undefined): boolean {
  return (
    hasPermission(subject, PERMISSIONS.taskViewAll) ||
    hasRole(subject, 'manager')
  );
}

/**
 * Может ли пользователь менять задачу: автор/исполнитель, admin или manager.
 * Право `task/view-all` даёт обзор всех задач, но не право редактировать чужие.
 */
export function canManageTask(
  subject: PermissionSubject | null | undefined,
  task: TaskOwnership,
  userId: number | null,
): boolean {
  if (hasRole(subject, 'admin') || hasRole(subject, 'manager')) return true;
  if (userId === null) return false;
  return task.authorId === userId || task.assigneeId === userId;
}

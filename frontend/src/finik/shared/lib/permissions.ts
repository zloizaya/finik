/*
 * Finik — система управленческого финансового учёта
 * Copyright (C) 2026 zloizaya (Sergey Demin) <imperka24@yandex.ru>
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

/**
 * Реестр прав, которые использует SPA.
 *
 * Имена совпадают с permissions из `GET /auth/me` и с RBAC-правами на бэкенде.
 * `task/view-all` — служебное право без отдельного маршрута: оно позволяет
 * видеть все задачи проекта, а не только назначенные на пользователя/созданные им.
 */
export const PERMISSIONS = {
  taskViewAll: 'task/view-all',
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

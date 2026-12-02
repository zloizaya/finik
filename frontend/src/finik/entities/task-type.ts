/*
 * Finik — система управленческого финансового учёта
 * Copyright (C) 2026 zloizaya (Sergey Demin) <imperka24@yandex.ru>
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

/** Справочник типов задач (`GET /task-types`). */
export interface TaskType {
  id: number;
  name: string;
  color: string | null;
  sortOrder: number;
  isActive: boolean;
  usageCount: number;
  createdAt?: string;
  updatedAt?: string | null;
}

/** Краткий тип внутри задачи (`taskType` из API). */
export interface TaskTypeRef {
  id: number | null;
  name: string;
  color: string | null;
  isActive: boolean;
}

/** Цвет по умолчанию для типов без явно заданного цвета. */
export const TASK_TYPE_DEFAULT_COLOR = '#6B7280';

/** Приводит тип задачи из API к доменному виду (аддитивно к старым ответам). */
export function taskTypeFromApi(raw: TaskType): TaskType {
  return {
    ...raw,
    color: raw.color ?? null,
    sortOrder: raw.sortOrder ?? 0,
    isActive: raw.isActive ?? true,
    usageCount: raw.usageCount ?? 0,
  };
}

/**
 * Краткий тип из вложенного объекта `taskType`/`taskTypeId`.
 * Возвращает `null`, если API не прислал объект (старый ответ или задача без
 * типа), поэтому вызывающий код может показать legacy-подпись из описания.
 */
export function taskTypeRefFromApi(raw: unknown): TaskTypeRef | null {
  if (raw === null || typeof raw !== 'object' || Array.isArray(raw)) {
    return null;
  }

  const data = raw as Record<string, unknown>;
  const id = typeof data.id === 'number' ? data.id : Number(data.id);
  if (!Number.isInteger(id) || id <= 0) {
    return null;
  }

  return {
    id,
    name: typeof data.name === 'string' ? data.name : '',
    color: typeof data.color === 'string' && data.color !== '' ? data.color : null,
    isActive: data.isActive !== false,
  };
}

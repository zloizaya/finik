/*
 * Finik — система управленческого финансового учёта
 * Copyright (C) 2026 zloizaya (Sergey Demin) <imperka24@yandex.ru>
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

import { customFieldValuesFromApi } from './custom-field';

export type ContactStatus = 'active' | 'archived';

/** Контакт — физлицо, с которым работает компания. */
export interface Contact {
  id: number;
  fullName: string;
  position: string | null;
  phone: string | null;
  email: string | null;
  counterpartyId: number | null;
  counterpartyName: string | null;
  responsibleId: number | null;
  /** ФИО ответственного, как отдаёт GET /contacts/{id}. */
  responsibleName: string | null;
  /** true — карточка доступна всем пользователям. */
  isAvailableForAll: boolean;
  status: ContactStatus;
  statusLabel: string;
  tags: string[];
  notes: string | null;
  /** Значения пользовательских полей `{code: value}`; приходят только из GET /contacts/{id}. */
  customFields?: Record<string, unknown>;
  createdAt: string;
  updatedAt: string | null;
  deletedAt: string | null;
}

/** Комментарий ленты контакта. */
export interface ContactComment {
  id: number;
  contactId: number;
  content: string;
  authorId: number | null;
  createdAt: string;
}

/** Лента контакта: комментарии и счётчики связанных сущностей. */
export interface ContactFeed {
  comments: ContactComment[];
  counts: {
    tasks: number;
    deals: number;
    documents: number;
    comments: number;
  };
}

export interface ContactListFilters {
  search?: string;
  counterpartyId?: number | null;
  status?: ContactStatus | null;
  standalone?: boolean;
  page?: number;
  perPage?: number;
}

export interface CreateContactPayload {
  fullName: string;
  position?: string | null;
  phone?: string | null;
  email?: string | null;
  counterpartyId?: number | null;
  responsibleId?: number | null;
  /** true — карточка доступна всем пользователям (по умолчанию на бэкенде true). */
  isAvailableForAll?: boolean;
  tags?: string[];
  notes?: string | null;
  /** Значения пользовательских полей `{code: value}`. */
  customFields?: Record<string, unknown>;
}

export type UpdateContactPayload = Partial<
  Pick<
    CreateContactPayload,
    | 'fullName'
    | 'position'
    | 'phone'
    | 'email'
    | 'counterpartyId'
    | 'responsibleId'
    | 'isAvailableForAll'
    | 'tags'
    | 'notes'
    | 'customFields'
  >
> & { status?: ContactStatus };

export const CONTACT_STATUS_LABELS: Record<ContactStatus, string> = {
  active: 'Активный',
  archived: 'В архиве',
};

export const CONTACT_STATUS_THEMES: Record<ContactStatus, 'success' | 'unknown'> = {
  active: 'success',
  archived: 'unknown',
};

/** Контакт из API: нормализует значения пользовательских полей. */
export function contactFromApi(raw: Record<string, unknown>): Contact {
  return {
    ...(raw as unknown as Contact),
    customFields: customFieldValuesFromApi(raw.customFields),
  };
}

/** Инициалы для аватара: «Иванов Иван» → «ИИ». */
export function contactInitials(fullName: string): string {
  const parts = fullName.trim().split(/\s+/).filter(Boolean);
  const first = parts[0];
  if (first === undefined) return '?';
  const second = parts[1];
  if (second === undefined) return first.slice(0, 2).toUpperCase();
  return `${first[0] ?? ''}${second[0] ?? ''}`.toUpperCase();
}

/** Человекочитаемый телефон: +79991234567 → +7 (999) 123-45-67. */
export function formatPhone(phone: string | null): string | null {
  if (!phone) return null;
  const digits = phone.replace(/\D+/g, '');
  if (digits.length !== 11 || digits[0] !== '7') return phone;
  return `+7 (${digits.slice(1, 4)}) ${digits.slice(4, 7)}-${digits.slice(7, 9)}-${digits.slice(9, 11)}`;
}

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

export type ContractStatus = 'draft' | 'active' | 'expired' | 'terminated';

export const CONTRACT_STATUS_LABELS: Record<ContractStatus, string> = {
  draft: 'Черновик',
  active: 'Действует',
  expired: 'Истёк',
  terminated: 'Расторгнут',
};

export const CONTRACT_STATUS_THEMES: Record<
  ContractStatus,
  'normal' | 'info' | 'warning' | 'danger' | 'success' | 'utility'
> = {
  draft: 'normal',
  active: 'success',
  expired: 'utility',
  terminated: 'danger',
};

/** Договор (GET/POST /contracts). */
export interface Contract {
  id: number;
  number: string;
  counterpartyId: number | null;
  counterpartyName: string | null;
  contactId: number | null;
  contactName: string | null;
  signedAt: string;
  validFrom: string;
  validTo: string | null;
  amount: Kopecks | null;
  currency: string;
  subject: string;
  status: ContractStatus;
  description: string | null;
  projectId: number | null;
  /** Юрлицо группы компаний (N4). */
  legalEntityId: number | null;
  /** Выбранные банковские реквизиты юрлица; null — по умолчанию. */
  legalEntityRequisiteId: number | null;
  /** Выбранные банковские реквизиты контрагента; null — по умолчанию. */
  counterpartyRequisiteId?: number | null;
  createdAt: string;
  updatedAt: string | null;
  departmentId?: number | null;
}

export interface ContractListFilters {
  counterpartyId?: number | null;
  status?: ContractStatus | null;
  expiringDays?: number | null;
  page?: number;
  perPage?: number;
}

export interface CreateContractPayload {
  number: string;
  counterpartyId?: number | null;
  contactId?: number | null;
  signedAt: string;
  validFrom: string;
  validTo?: string | null;
  amount?: Kopecks | null;
  currency?: string;
  subject: string;
  description?: string | null;
  projectId?: number | null;
  legalEntityId?: number | null;
  legalEntityRequisiteId?: number | null;
  counterpartyRequisiteId?: number | null;
  departmentId?: number | null;
}

export type UpdateContractPayload = Partial<CreateContractPayload>;

export function contractFromApi(raw: {
  id: number;
  number: string;
  counterpartyId: number | null;
  counterpartyName: string | null;
  contactId?: number | null;
  contactName?: string | null;
  signedAt: string;
  validFrom: string;
  validTo: string | null;
  amount: number | null;
  currency: string;
  subject: string;
  status: ContractStatus;
  description: string | null;
  projectId: number | null;
  legalEntityId: number | null;
  legalEntityRequisiteId?: number | null;
  counterpartyRequisiteId?: number | null;
  createdAt: string;
  updatedAt: string | null;
}): Contract {
  return {
    id: raw.id,
    number: raw.number,
    counterpartyId: raw.counterpartyId,
    counterpartyName: raw.counterpartyName,
    contactId: raw.contactId ?? null,
    contactName: raw.contactName ?? null,
    signedAt: raw.signedAt,
    validFrom: raw.validFrom,
    validTo: raw.validTo,
    amount: raw.amount === null ? null : asKopecks(raw.amount),
    currency: raw.currency,
    subject: raw.subject,
    status: raw.status,
    description: raw.description,
    projectId: raw.projectId,
    legalEntityId: raw.legalEntityId,
    legalEntityRequisiteId: raw.legalEntityRequisiteId ?? null,
    counterpartyRequisiteId: raw.counterpartyRequisiteId ?? null,
    createdAt: raw.createdAt,
    updatedAt: raw.updatedAt,
  };
}
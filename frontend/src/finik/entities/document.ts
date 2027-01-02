/*
 * Finik — система управленческого финансового учёта
 * Copyright (C) 2026 zloizaya (Sergey Demin) <imperka24@yandex.ru>
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

export type DocumentKind = 'upd' | 'torg12' | 'ttn' | 'act' | 'invoice' | 'contract' | 'other';
export type DocumentStatus = 'draft' | 'ready' | 'signed' | 'archived';

export interface Document {
  id: number;
  number: string;
  kind: DocumentKind;
  kindLabel: string;
  status: DocumentStatus;
  statusLabel: string;
  issuedAt: string;
  counterpartyId: number | null;
  counterpartyName: string | null;
  contractId: number | null;
  invoiceId: number | null;
  projectId: number | null;
  legalEntityId: number | null;
  legalEntityRequisiteId: number | null;
  counterpartyRequisiteId: number | null;
  amount: number | null;
  currency: string;
  title: string | null;
  description: string | null;
  extra: Record<string, unknown> | null;
  signatures: Array<{ name: string; position: string; signedAt: string }> | null;
  sourceEntityType: string | null;
  sourceEntityId: number | null;
  createdAt: string;
  updatedAt: string | null;
  deletedAt: string | null;
  archivedAt: string | null;
  archiveReason: string | null;
}

export interface CreateDocumentPayload {
  kind: DocumentKind;
  number?: string;
  issued_at?: string;
  counterparty_id?: number | null;
  legal_entity_id?: number | null;
  legal_entity_requisite_id?: number | null;
  counterparty_requisite_id?: number | null;
  amount?: number | null;
  currency?: string;
  title?: string | null;
  description?: string | null;
}

export interface DocumentCompleteness {
  complete: boolean;
  missing: string[];
}

export const DOCUMENT_KIND_LABELS: Record<DocumentKind, string> = {
  upd: 'УПД',
  torg12: 'ТОРГ-12',
  ttn: 'ТТН',
  act: 'Акт',
  invoice: 'Счёт',
  contract: 'Договор',
  other: 'Другой',
};

export const DOCUMENT_STATUS_LABELS: Record<DocumentStatus, string> = {
  draft: 'Черновик',
  ready: 'Готов',
  signed: 'Подписан',
  archived: 'В архиве',
};
